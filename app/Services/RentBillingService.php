<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceType;
use App\Models\EmailTemplate;
use App\Models\Tenant;
use App\Services\SmsMail\MailService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monthly rent run: one rent invoice per active tenant for a given month.
 *
 * Safe to run any number of times: a tenant who already has an invoice for
 * that month (from any source: this run, a manual invoice, the rent roll
 * import or a recurring setting) is skipped. No tax is charged.
 */
class RentBillingService
{
    /** How far back and forward an owner may bill from the screen. */
    public const MONTHS_BACK = 3;
    public const MONTHS_AHEAD = 1;

    /** Months an owner can pick, newest first, as ['2026-12' => 'December 2026']. */
    public static function monthOptions(): array
    {
        $out = [];
        for ($i = self::MONTHS_AHEAD; $i >= -self::MONTHS_BACK; $i--) {
            $m = now()->startOfMonth()->addMonthsNoOverflow($i);
            $out[$m->format('Y-m')] = $m->translatedFormat('F Y');
        }
        return $out;
    }

    public static function parseMonth(?string $ym): Carbon
    {
        $ym = $ym ?: now()->format('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
            abort(422, __('Pick a month to bill.'));
        }
        return Carbon::createFromFormat('Y-m-d', $ym . '-01')->startOfDay();
    }

    /**
     * Work out who would be billed. Returns ['month', 'bill' => [...], 'skip' => [...], 'total'].
     * Each row: tenant_id, tenant, property, unit, amount, due_date, note.
     */
    public function preview(int $ownerId, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $monthName = $start->format('F');

        $tenants = Tenant::query()
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->where('tenants.owner_user_id', $ownerId)
            ->where('tenants.status', TENANT_STATUS_ACTIVE)
            ->whereNull('users.deleted_at')
            ->orderBy('properties.name')->orderBy('property_units.unit_name')
            ->get([
                'tenants.*', 'users.first_name', 'users.last_name',
                'properties.name as property_name', 'property_units.unit_name',
            ]);

        $alreadyBilled = Invoice::where('owner_user_id', $ownerId)
            ->where('month', $monthName)
            ->whereYear('created_at', $start->year)
            ->pluck('tenant_id')->flip();

        $bill = [];
        $skip = [];
        foreach ($tenants as $t) {
            $row = [
                'tenant_id' => $t->id,
                'tenant' => trim($t->first_name . ' ' . $t->last_name),
                'property' => $t->property_name,
                'unit' => $t->unit_name,
                'amount' => LeaseService::rentFor($t, $start),
                'due_date' => $this->dueDate($start, (int) $t->due_date)->toDateString(),
                'note' => null,
            ];

            if (isset($alreadyBilled[$t->id])) {
                $skip[] = $row + ['reason' => __('Already billed for :month', ['month' => $start->translatedFormat('F Y')])];
                continue;
            }
            if (!$t->property_id || !$t->unit_id) {
                $skip[] = $row + ['reason' => __('No unit assigned')];
                continue;
            }
            if ((int) $t->rent_type !== RENT_TYPE_MONTHLY) {
                $skip[] = $row + ['reason' => __('Not on monthly rent. Bill this tenant by hand.')];
                continue;
            }
            if ($row['amount'] <= 0) {
                $skip[] = $row + ['reason' => __('No rent amount set on the tenant')];
                continue;
            }
            if ($t->move_out_date && Carbon::parse($t->move_out_date)->lt($start)) {
                $skip[] = $row + ['reason' => __('Moved out :date', ['date' => Carbon::parse($t->move_out_date)->format('d M Y')])];
                continue;
            }
            if ($t->lease_start_date && Carbon::parse($t->lease_start_date)->gt($end)) {
                $skip[] = $row + ['reason' => __('Lease starts :date', ['date' => Carbon::parse($t->lease_start_date)->format('d M Y')])];
                continue;
            }
            if ($t->move_out_date && Carbon::parse($t->move_out_date)->between($start, $end)) {
                $row['note'] = __('Last month: moving out :date', ['date' => Carbon::parse($t->move_out_date)->format('d M Y')]);
            } elseif ($t->lease_end_date && Carbon::parse($t->lease_end_date)->lt($start)) {
                // Still marked active, so still billed, but the owner should know the lease has run out.
                $row['note'] = __('Lease ended :date', ['date' => Carbon::parse($t->lease_end_date)->format('d M Y')]);
            }
            $bill[] = $row;
        }

        return [
            'month' => $start->format('Y-m'),
            'label' => $start->translatedFormat('F Y'),
            'bill' => $bill,
            'skip' => $skip,
            'total' => round(array_sum(array_column($bill, 'amount')), 2),
        ];
    }

    /** Create the invoices. Returns the preview plus 'created' (count). */
    public function run(int $ownerId, Carbon $month, ?int $senderId = null): array
    {
        $plan = $this->preview($ownerId, $month);
        $start = $month->copy()->startOfMonth();
        $monthName = $start->format('F');
        $typeId = $this->rentTypeId($ownerId);
        $created = 0;
        $createdFor = [];
        $createdInvoices = [];

        foreach ($plan['bill'] as $row) {
            DB::transaction(function () use ($row, $ownerId, $start, $monthName, $typeId, &$created, &$createdFor, &$createdInvoices) {
                // Re-check inside the transaction so two runs at once cannot double-bill.
                $exists = Invoice::where('owner_user_id', $ownerId)->where('tenant_id', $row['tenant_id'])
                    ->where('month', $monthName)->whereYear('created_at', $start->year)->lockForUpdate()->exists();
                if ($exists) {
                    return;
                }
                $tenant = Tenant::find($row['tenant_id']);

                $invoice = new Invoice();
                $invoice->name = 'INV';
                $invoice->tenant_id = $tenant->id;
                $invoice->owner_user_id = $ownerId;
                $invoice->property_id = $tenant->property_id;
                $invoice->property_unit_id = $tenant->unit_id;
                $invoice->month = $monthName;
                $invoice->due_date = $row['due_date'];
                $invoice->amount = $row['amount'];
                $invoice->tax_amount = 0;
                $invoice->late_fee = 0;
                $invoice->status = INVOICE_STATUS_PENDING;
                // Dated the 1st so it counts in the month it is for, like the imported invoices.
                $invoice->created_at = $start;
                $invoice->updated_at = now();
                $invoice->save();

                $item = new InvoiceItem();
                $item->invoice_id = $invoice->id;
                $item->invoice_type_id = $typeId;
                $item->amount = $row['amount'];
                $item->tax_amount = 0;
                $item->description = __('Rent :month', ['month' => $start->translatedFormat('F Y')]);
                $item->save();
                LeaseService::promoteRent($tenant, $start);
                $created++;
                $createdFor[] = $tenant->user_id;
                $createdInvoices[] = $invoice->id;
            });
        }

        if ($created > 0) {
            foreach ($createdFor as $userId) {
                addNotification(
                    __('Your rent invoice for :month is ready', ['month' => $plan['label']]),
                    __('Open Invoices to view or pay it.'),
                    null, null, $userId, $senderId ?? $ownerId
                );
            }
        }

        // Emails go out after every invoice is saved, so a mail failure can never undo a bill.
        $emailed = 0;
        if ($createdInvoices && self::emailEnabled()) {
            foreach (Invoice::with('tenant.user')->whereIn('id', $createdInvoices)->get() as $invoice) {
                if ($this->emailInvoice($invoice, $ownerId, $plan['label'])) {
                    $emailed++;
                }
            }
        }

        return $plan + ['created' => $created, 'emailed' => $emailed];
    }

    /** Same switches the rest of the app uses: the admin's "send email" setting and working SMTP. */
    public static function emailEnabled(): bool
    {
        return getOption('send_email_status', 0) == ACTIVE && env('MAIL_STATUS', 0) == 1 && env('MAIL_USERNAME');
    }

    /** Send the tenant their new invoice: the owner's own invoice email template if they set one, else the standard one. */
    private function emailInvoice(Invoice $invoice, int $ownerId, string $monthLabel): bool
    {
        $email = optional(optional($invoice->tenant)->user)->email;
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $due = Carbon::parse($invoice->due_date)->format('d M Y');
        try {
            $template = EmailTemplate::where('owner_user_id', $ownerId)->where('category', EMAIL_TEMPLATE_INVOICE)->where('status', ACTIVE)->first();
            if ($template) {
                $content = getEmailTemplate($template->body, [
                    '{{amount}}' => cxMoney($invoice->amount),
                    '{{due_date}}' => $due,
                    '{{month}}' => $monthLabel,
                    '{{invoice_no}}' => $invoice->invoice_no,
                    '{{app_name}}' => getOption('app_name'),
                ]);
                $pdf = app(\App\Http\Controllers\BillingDocumentController::class)->generateInvoicePdf($invoice);
                MailService::sendCustomizeMail([$email], $template->subject, $content, $pdf['data'], $pdf['filename']);
            } else {
                $link = route('tenant.invoice.print', $invoice->id);
                $message = e(__('Your rent invoice for :month is ready. Please pay by :due.', ['month' => $monthLabel, 'due' => $due]))
                    . '<br><br><a href="' . e($link) . '" style="color:#1f2a5c;font-weight:bold;">' . e(__('View your invoice')) . '</a>';
                $pdf = app(\App\Http\Controllers\BillingDocumentController::class)->generateInvoicePdf($invoice);
                MailService::sendInvoiceMail(
                    [$email],
                    __('Rent invoice :no for :month', ['no' => $invoice->invoice_no, 'month' => $monthLabel]),
                    $message, $ownerId, __('Your rent invoice for :month', ['month' => $monthLabel]),
                    $invoice->amount, $due, $monthLabel, $invoice->invoice_no, __('Pending'),
                    $pdf['data'],
                    $pdf['filename']
                );
            }
            return true;
        } catch (\Throwable $e) {
            \Log::warning('Rent run email failed for invoice ' . $invoice->id . ': ' . $e->getMessage());
            return false;
        }
    }

    private function dueDate(Carbon $start, int $day): Carbon
    {
        $day = max(1, min($day ?: 1, $start->daysInMonth));
        return $start->copy()->day($day);
    }

    private function rentTypeId(int $ownerId): int
    {
        $type = InvoiceType::where('owner_user_id', $ownerId)->where('name', 'Rent')->first();
        if (!$type) {
            $type = new InvoiceType();
            $type->owner_user_id = $ownerId;
            $type->name = 'Rent';
            $type->tax = 0;
            $type->status = ACTIVE;
            $type->save();
        }
        return $type->id;
    }
}
