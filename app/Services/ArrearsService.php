<?php

namespace App\Services;

use App\Models\Tenant;
use App\Services\SmsMail\MailService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who owes what, and how late it is. Feeds the Arrears screen, the
 * "Email statement" button and the optional weekly arrears email.
 * An invoice is in arrears once it is unpaid and past its due date.
 */
class ArrearsService
{
    /** Owner setting key for the weekly arrears email (off unless the owner turns it on). */
    public const WEEKLY_OPTION = 'arrears_weekly_email';

    public function __construct(private BillingLedgerService $ledger)
    {
    }

    public static function weeklyOn(int $ownerId): bool
    {
        return getOption(self::WEEKLY_OPTION . '_' . $ownerId, 0) == 1;
    }

    public static function setWeekly(int $ownerId, bool $on): void
    {
        \App\Models\Setting::updateOrCreate(
            ['option_key' => self::WEEKLY_OPTION . '_' . $ownerId],
            ['option_value' => $on ? 1 : 0]
        );
        config(['settings.' . self::WEEKLY_OPTION . '_' . $ownerId => $on ? 1 : 0]);
    }

    /**
     * One row per tenant with overdue invoices, biggest debt first, plus totals.
     */
    public function summary(int $ownerId, ?int $propertyId = null): array
    {
        $rows = DB::table('invoices')
            ->join('tenants', 'tenants.id', '=', 'invoices.tenant_id')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            ->whereNull('invoices.deleted_at')
            ->where('invoices.owner_user_id', $ownerId)
            ->where('invoices.status', '!=', INVOICE_STATUS_PAID)
            ->whereDate('invoices.due_date', '<', Carbon::today())
            ->when($propertyId, fn ($q) => $q->where('invoices.property_id', $propertyId))
            ->select([
                'invoices.id', 'invoices.tenant_id', 'invoices.due_date', 'invoices.order_id',
                DB::raw(BillingLedgerService::INVOICE_TOTAL . ' as total'),
                'users.first_name', 'users.last_name', 'users.email', 'users.contact_number',
                'tenants.status as tenant_status', 'tenants.property_id as tenant_property_id',
                'properties.name as property_name', 'property_units.unit_name', 'property_units.id as unit_id',
            ])->get();

        $pendingProof = DB::table('orders')->whereIn('id', $rows->pluck('order_id')->filter())
            ->whereNull('deleted_at')->where('payment_status', INVOICE_STATUS_PENDING)->pluck('id')->flip();

        $buckets = ['d30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90plus' => 0.0];
        $tenants = [];
        foreach ($rows as $r) {
            $days = Carbon::parse($r->due_date)->diffInDays(Carbon::today());
            $key = $days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'd90plus'));
            $total = round((float) $r->total, 2);
            $buckets[$key] += $total;

            $t = $tenants[$r->tenant_id] ?? [
                'tenant_id' => $r->tenant_id,
                'name' => trim($r->first_name . ' ' . $r->last_name),
                'email' => $r->email,
                'phone' => $r->contact_number,
                'active' => (int) $r->tenant_status === TENANT_STATUS_ACTIVE,
                'property' => $r->property_name,
                'unit' => $r->unit_name,
                'unit_id' => $r->unit_id,
                'count' => 0, 'total' => 0.0, 'oldest_days' => 0, 'awaiting' => 0,
                'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90plus' => 0.0,
            ];
            $t['count']++;
            $t['total'] += $total;
            $t[$key] += $total;
            $t['oldest_days'] = max($t['oldest_days'], $days);
            if ($r->order_id && isset($pendingProof[$r->order_id])) {
                $t['awaiting']++; // tenant says they paid; waiting for the owner to confirm
            }
            $tenants[$r->tenant_id] = $t;
        }

        $tenants = collect($tenants)->map(function ($t) {
            foreach (['total', 'd30', 'd60', 'd90', 'd90plus'] as $k) {
                $t[$k] = round($t[$k], 2);
            }
            return $t;
        })->sortByDesc('total')->values();

        return [
            'tenants' => $tenants,
            'total' => round(array_sum($buckets), 2),
            'buckets' => array_map(fn ($v) => round($v, 2), $buckets),
            'tenant_count' => $tenants->count(),
            'invoice_count' => $rows->count(),
        ];
    }

    /**
     * Email one tenant their arrears: each overdue invoice, the total, and a link to their statement.
     * Returns null when sent, otherwise the reason it was not.
     */
    public function emailTenant(int $ownerId, int $tenantId): ?string
    {
        if (!RentBillingService::emailEnabled()) {
            return __('Email is switched off or not set up, so nothing was sent.');
        }
        $tenant = Tenant::with('user')->where('owner_user_id', $ownerId)->find($tenantId);
        $email = optional(optional($tenant)->user)->email;
        if (!$tenant || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return __('This tenant has no valid email address.');
        }

        $invoices = $this->ledger->invoiceRows(['invoices.tenant_id' => $tenant->id, 'invoices.owner_user_id' => $ownerId])
            ->filter(fn ($i) => !$i->is_paid && $i->days_overdue > 0)->values();
        if ($invoices->isEmpty()) {
            return __('This tenant has nothing overdue.');
        }

        $total = round($invoices->sum('total'), 2);
        $subject = __('Overdue rent: :amount outstanding', ['amount' => cxMoney($total)]);
        $html = view('mail.arrears', [
            'name' => $tenant->user->first_name,
            'invoices' => $invoices,
            'total' => $total,
            'statementUrl' => route('tenant.statement'),
            'appName' => getOption('app_name'),
        ])->render();

        MailService::sendCustomizeMail([$email], $subject, $html);
        MailService::historyStore($ownerId, $email, $subject, __('Arrears statement'), SMS_STATUS_DELIVERED);
        addNotification($subject, __('Please pay your overdue rent or contact us if you think this is wrong.'), route('tenant.statement'), null, $tenant->user_id, $ownerId);
        return null;
    }

    /** Weekly run: email every tenant in arrears, for owners who switched it on. Returns emails sent. */
    public function weeklyRun(): int
    {
        if (!RentBillingService::emailEnabled()) {
            return 0;
        }
        $sent = 0;
        $owners = \App\Models\User::where('role', USER_ROLE_OWNER)->pluck('id');
        foreach ($owners as $ownerId) {
            if (!self::weeklyOn($ownerId)) {
                continue;
            }
            foreach ($this->summary($ownerId)['tenants'] as $t) {
                if (!$t['active']) {
                    continue; // former tenants are chased by hand, not by an automatic email
                }
                try {
                    if ($this->emailTenant($ownerId, $t['tenant_id']) === null) {
                        $sent++;
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Arrears email failed for tenant ' . $t['tenant_id'] . ': ' . $e->getMessage());
                }
            }
        }
        return $sent;
    }
}
