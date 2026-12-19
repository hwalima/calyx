<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceType;
use App\Models\Order;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lease agreements: issue a lease to each tenant with their details and rent,
 * keep the terms as issued, and keep the tenant's lease dates and rent in step
 * with the signed lease.
 */
class LeaseAgreementService
{
    public const MAX_EXTRA = 4000;

    /** Set while this service saves a tenant, so the tenant's own rent hook does not echo back. */
    private static bool $syncing = false;

    /**
     * Tenants with their lease starting in $year (if any): every active tenant,
     * plus tenants who have since left but had a lease that year.
     */
    public function rows(int $ownerId, int $year): Collection
    {
        $latest = DB::table('lease_agreements')->whereNull('deleted_at')->where('owner_user_id', $ownerId)
            ->whereYear('start_date', $year)
            ->selectRaw('tenant_id, MAX(id) id')->groupBy('tenant_id');

        return DB::table('tenants')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->leftJoinSub($latest, 'l', 'l.tenant_id', '=', 'tenants.id')
            ->leftJoin('lease_agreements as a', 'a.id', '=', 'l.id')
            ->whereNull('tenants.deleted_at')
            ->where('tenants.owner_user_id', $ownerId)
            ->where(fn ($w) => $w->where('tenants.status', TENANT_STATUS_ACTIVE)->orWhereNotNull('a.id'))
            ->get([
                'tenants.id', 'tenants.status', 'tenants.general_rent', 'tenants.next_rent', 'tenants.next_rent_from', 'tenants.move_out_date',
                'users.first_name', 'users.last_name', 'properties.name as property_name', 'property_units.unit_name',
                'a.id as agreement_id', 'a.reference', 'a.start_date', 'a.end_date', 'a.rent', 'a.deposit', 'a.deposit_invoice_id', 'a.due_day',
                'a.late_fee', 'a.late_fee_type', 'a.occupants', 'a.utilities', 'a.extra_terms', 'a.updated_at as agreement_updated',
            ])
            ->map(function ($r) {
                $r->name = trim($r->first_name . ' ' . $r->last_name);
                $r->is_active = (int) $r->status === TENANT_STATUS_ACTIVE;
                return $r;
            })
            ->sort(fn ($a, $b) => strcasecmp((string) $a->property_name, (string) $b->property_name)
                ?: strnatcasecmp((string) $a->unit_name, (string) $b->unit_name)
                ?: strcasecmp($a->name, $b->name))
            ->values();
    }

    /** Years that have leases, plus this year and $also, newest first. */
    public function years(int $ownerId, int $also): array
    {
        return DB::table('lease_agreements')->whereNull('deleted_at')->where('owner_user_id', $ownerId)
            ->pluck('start_date')
            ->map(fn ($d) => (int) substr((string) $d, 0, 4))
            ->push((int) date('Y'), $also)
            ->unique()->sortDesc()->values()->all();
    }

    /** The terms a new lease starts from: the tenant's own figures. */
    public function defaults(Tenant $tenant, Carbon $start, Carbon $end): array
    {
        $user = $tenant->user;
        $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        $others = (int) $tenant->family_member;

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'rent' => LeaseService::rentFor($tenant, $start->copy()->startOfMonth()),
            // A deposit is only charged when the owner ticks it on the lease.
            'charge_deposit' => false,
            'deposit' => round((float) $tenant->security_deposit, 2) ?: null,
            'due_day' => max(1, min(28, (int) $tenant->due_date ?: 1)),
            'late_fee' => round((float) $tenant->late_fee, 2),
            'late_fee_type' => (int) $tenant->late_fee_type === TYPE_PERCENTAGE ? TYPE_PERCENTAGE : TYPE_FIXED,
            'occupants' => $others > 0
                ? __(':name and :n other :people', ['name' => $name, 'n' => $others, 'people' => $others === 1 ? __('person') : __('people')])
                : $name,
            'utilities' => __('Electricity and water used in the unit (prepaid or as metered)'),
            'extra_terms' => null,
        ];
    }

    /**
     * Issue (or re-issue) a lease. A tenant has one lease per start date: issuing
     * again for the same start date updates it.
     */
    public function issue(Tenant $tenant, array $terms, int $userId): object
    {
        $start = Carbon::parse($terms['start_date'])->startOfDay();
        $end = Carbon::parse($terms['end_date'])->startOfDay();
        if ($end->lte($start)) {
            abort(422, __('The lease must end after it starts.'));
        }
        if ((float) $terms['rent'] <= 0) {
            abort(422, __('The rent must be more than zero.'));
        }
        $chargeDeposit = filter_var($terms['charge_deposit'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $deposit = $chargeDeposit ? round((float) ($terms['deposit'] ?? 0), 2) : 0.0;
        if ($chargeDeposit && $deposit <= 0) {
            abort(422, __('Enter the deposit amount, or untick "Charge a deposit".'));
        }

        return DB::transaction(function () use ($tenant, $terms, $start, $end, $userId, $deposit) {
            $row = [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'rent' => round((float) $terms['rent'], 2),
                'deposit' => $deposit,
                'due_day' => max(1, min(28, (int) ($terms['due_day'] ?? 1))),
                'late_fee' => round((float) ($terms['late_fee'] ?? 0), 2),
                'late_fee_type' => (int) ($terms['late_fee_type'] ?? TYPE_FIXED) === TYPE_PERCENTAGE ? TYPE_PERCENTAGE : TYPE_FIXED,
                'occupants' => $this->clean($terms['occupants'] ?? null, 255),
                'utilities' => $this->clean($terms['utilities'] ?? null, 255),
                'extra_terms' => $this->clean($terms['extra_terms'] ?? null, self::MAX_EXTRA),
                'updated_at' => now(),
            ];

            $existing = DB::table('lease_agreements')->whereNull('deleted_at')
                ->where('owner_user_id', $tenant->owner_user_id)->where('tenant_id', $tenant->id)
                ->whereDate('start_date', $start)->lockForUpdate()->first();

            if ($existing) {
                DB::table('lease_agreements')->where('id', $existing->id)->update($row);
                $id = $existing->id;
            } else {
                $id = DB::table('lease_agreements')->insertGetId($row + [
                    'owner_user_id' => $tenant->owner_user_id,
                    'tenant_id' => $tenant->id,
                    'reference' => 'TMP-' . uniqid(),
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
                DB::table('lease_agreements')->where('id', $id)
                    ->update(['reference' => sprintf('LSE-%d-%06d', $start->year, $id)]);
            }

            $depositInvoice = $this->chargeDeposit($tenant, $existing?->deposit_invoice_id, $deposit, $start, $userId);
            DB::table('lease_agreements')->where('id', $id)->update(['deposit_invoice_id' => $depositInvoice]);

            $this->syncTenant($tenant, $start, $end, $row['rent'], $row['deposit'], $row['due_day']);

            if (!$existing) {
                addNotification(
                    __('Your lease agreement is ready'),
                    __('Your lease from :start to :end is ready to view and download under Documents.', [
                        'start' => $start->format('d M Y'), 'end' => $end->format('d M Y'),
                    ]),
                    route('tenant.document.index'),
                    null,
                    $tenant->user_id,
                    $userId
                );
            }

            return DB::table('lease_agreements')->find($id);
        });
    }

    /** Issue a lease to every active tenant that has none starting on $start. */
    public function issueAll(int $ownerId, Carbon $start, Carbon $end, int $userId): array
    {
        $done = 0;
        $skipped = 0;
        $tenants = Tenant::with('user')->where('owner_user_id', $ownerId)->where('status', TENANT_STATUS_ACTIVE)->get();
        foreach ($tenants as $tenant) {
            $has = DB::table('lease_agreements')->whereNull('deleted_at')->where('tenant_id', $tenant->id)
                ->whereDate('start_date', $start)->exists();
            $leaving = $tenant->move_out_date && Carbon::parse($tenant->move_out_date)->lt($start);
            if ($has || $leaving || !$tenant->user || $this->defaults($tenant, $start, $end)['rent'] <= 0) {
                $skipped++;
                continue;
            }
            $this->issue($tenant, $this->defaults($tenant, $start, $end), $userId);
            $done++;
        }
        return ['issued' => $done, 'skipped' => $skipped];
    }

    /** Withdraw a lease. Its deposit invoice goes too, unless it has been paid. */
    public function withdraw(object $agreement): void
    {
        DB::transaction(function () use ($agreement) {
            if ($agreement->deposit_invoice_id) {
                $invoice = Invoice::find($agreement->deposit_invoice_id);
                if ($invoice && !$this->isPaid($invoice)) {
                    InvoiceItem::where('invoice_id', $invoice->id)->delete();
                    $invoice->delete();
                }
            }
            DB::table('lease_agreements')->where('id', $agreement->id)->update(['deleted_at' => now()]);
        });
    }

    /**
     * The tenant's rent was changed somewhere else (tenant edit, lease renewal,
     * rent billing): every lease that still has months to bill takes the rent
     * that will be billed next, so the lease document always shows it.
     */
    public function followRent(Tenant $tenant): void
    {
        if (self::$syncing) {
            return;
        }
        $leases = DB::table('lease_agreements')->whereNull('deleted_at')->where('tenant_id', $tenant->id)
            ->whereDate('end_date', '>=', Carbon::today())->get(['id', 'start_date', 'end_date', 'rent']);
        foreach ($leases as $lease) {
            $from = app(LeaseService::class)->firstUnbilledMonth($tenant, Carbon::parse($lease->start_date)->startOfMonth());
            if ($from->gt(Carbon::parse($lease->end_date))) {
                continue; // every month of this lease is billed already
            }
            $rent = LeaseService::rentFor($tenant, $from);
            if ($rent > 0 && round((float) $lease->rent, 2) !== $rent) {
                DB::table('lease_agreements')->where('id', $lease->id)->update(['rent' => $rent, 'updated_at' => now()]);
            }
        }
    }

    /**
     * Invoice the deposit once. Re-saving the lease updates that invoice, or
     * removes it when the deposit is unticked, unless it has been paid.
     * Returns the deposit invoice id, or null when there is no deposit.
     */
    private function chargeDeposit(Tenant $tenant, ?int $invoiceId, float $deposit, Carbon $start, int $userId): ?int
    {
        $invoice = $invoiceId ? Invoice::where('tenant_id', $tenant->id)->find($invoiceId) : null;
        $paid = $invoice && $this->isPaid($invoice);

        if ($deposit <= 0) {
            if ($invoice && $paid) {
                abort(422, __('The deposit invoice :no has been paid, so the deposit cannot be removed. Undo the payment first.', ['no' => $invoice->invoice_no]));
            }
            if ($invoice) {
                InvoiceItem::where('invoice_id', $invoice->id)->delete();
                $invoice->delete();
            }
            return null;
        }

        if ($invoice) {
            if (round((float) $invoice->amount, 2) !== $deposit) {
                if ($paid) {
                    abort(422, __('The deposit invoice :no has been paid, so the deposit amount cannot be changed. Undo the payment first.', ['no' => $invoice->invoice_no]));
                }
                $invoice->amount = $deposit;
                $invoice->save();
                InvoiceItem::where('invoice_id', $invoice->id)->update(['amount' => $deposit, 'updated_at' => now()]);
            }
            return $invoice->id;
        }

        $due = $start->copy()->max(Carbon::today());
        $invoice = new Invoice();
        $invoice->name = 'INV';
        $invoice->tenant_id = $tenant->id;
        $invoice->owner_user_id = $tenant->owner_user_id;
        $invoice->property_id = $tenant->property_id;
        $invoice->property_unit_id = $tenant->unit_id;
        // Not a month name, so rent billing never mistakes it for that month's rent.
        $invoice->month = 'Deposit';
        $invoice->due_date = $due->toDateString();
        $invoice->amount = $deposit;
        $invoice->tax_amount = 0;
        $invoice->late_fee = 0;
        $invoice->status = INVOICE_STATUS_PENDING;
        $invoice->save();

        $item = new InvoiceItem();
        $item->invoice_id = $invoice->id;
        $item->invoice_type_id = $this->depositTypeId((int) $tenant->owner_user_id);
        $item->amount = $deposit;
        $item->tax_amount = 0;
        $item->description = __('Deposit for the lease starting :date', ['date' => $start->format('d M Y')]);
        $item->save();

        addNotification(
            __('Your deposit invoice is ready'),
            __('Your deposit of :amount is due by :date. Open Invoices to view or pay it.', ['amount' => cxMoney($deposit), 'date' => $due->format('d M Y')]),
            null, null, $tenant->user_id, $userId
        );

        return $invoice->id;
    }

    private function isPaid(Invoice $invoice): bool
    {
        return (int) $invoice->status === INVOICE_STATUS_PAID
            || Order::where('invoice_id', $invoice->id)->where('payment_status', ORDER_PAYMENT_STATUS_PAID)->exists();
    }

    private function depositTypeId(int $ownerId): int
    {
        $type = InvoiceType::where('owner_user_id', $ownerId)->where('name', 'Deposit')->first();
        if (!$type) {
            $type = new InvoiceType();
            $type->owner_user_id = $ownerId;
            $type->name = 'Deposit';
            $type->tax = 0;
            $type->status = ACTIVE;
            $type->save();
        }
        return $type->id;
    }

    /**
     * Keep the tenant record in step with the lease: its dates, and the lease
     * rent from the first month that has not been billed yet.
     */
    private function syncTenant(Tenant $tenant, Carbon $start, Carbon $end, float $rent, float $deposit, int $dueDay): void
    {
        $tenant->lease_start_date = $start->toDateString();
        $tenant->lease_end_date = $end->toDateString();
        $tenant->security_deposit = $deposit;
        $tenant->security_deposit_type = TYPE_FIXED;
        $tenant->due_date = $dueDay;

        $from = app(LeaseService::class)->firstUnbilledMonth($tenant, $start->copy()->startOfMonth());
        if (round(LeaseService::rentFor($tenant, $from), 2) !== round($rent, 2)) {
            if ($from->lte(Carbon::today()->startOfMonth()) && !$tenant->next_rent_from) {
                $tenant->general_rent = $rent;
            } else {
                $tenant->next_rent = $rent;
                $tenant->next_rent_from = $from->toDateString();
            }
        }
        self::$syncing = true;
        try {
            $tenant->save();
        } finally {
            self::$syncing = false;
        }
    }

    private function clean($value, int $max): ?string
    {
        $value = trim(preg_replace('/[ \t]+/', ' ', str_replace("\r", '', (string) $value)));
        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
