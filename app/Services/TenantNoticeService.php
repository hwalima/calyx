<?php

namespace App\Services;

use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Formal notices to tenants, signed with the owner's signature: letters of
 * demand for arrears, notices of breach, cancellation and notice to vacate,
 * and notice that a lease will end. Each keeps its figures as issued.
 *
 * The periods follow South African law: a tenant gets 20 business days to put
 * a breach right before the lease can be cancelled (Consumer Protection Act
 * s14), and a tenant can only be evicted with a court order (PIE Act).
 */
class TenantNoticeService
{
    public const ARREARS = 'arrears';
    public const BREACH = 'breach';
    public const CANCELLATION = 'cancellation';
    public const NON_RENEWAL = 'non_renewal';

    public const REMEDY_BUSINESS_DAYS = 20;
    public const MAX_DETAILS = 3000;

    /** Notice types and their titles, in the order a dispute usually runs. */
    public static function types(): array
    {
        return [
            self::ARREARS => __('Letter of demand: rent arrears'),
            self::BREACH => __('Notice of breach'),
            self::CANCELLATION => __('Notice of cancellation and to vacate'),
            self::NON_RENEWAL => __('Notice that the lease will end'),
        ];
    }

    public static function title(string $type): string
    {
        return self::types()[$type] ?? __('Notice');
    }

    /** Issued notices, newest first, optionally for one tenant or one type. */
    public function rows(int $ownerId, ?int $tenantId = null, ?string $type = null): Collection
    {
        return DB::table('tenant_notices as n')
            ->join('tenants', 'tenants.id', '=', 'n.tenant_id')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->whereNull('n.deleted_at')
            ->where('n.owner_user_id', $ownerId)
            ->when($tenantId, fn ($q) => $q->where('n.tenant_id', $tenantId))
            ->when($type, fn ($q) => $q->where('n.type', $type))
            ->orderByDesc('n.notice_date')->orderByDesc('n.id')
            ->get([
                'n.*', 'tenants.status as tenant_status', 'users.first_name', 'users.last_name',
                'properties.name as property_name', 'property_units.unit_name',
            ])
            ->map(function ($r) {
                $r->name = trim($r->first_name . ' ' . $r->last_name);
                $r->title = self::title($r->type);
                return $r;
            });
    }

    /** Active tenants the owner can issue a notice to. */
    public function tenants(int $ownerId): Collection
    {
        return DB::table('tenants')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->whereNull('tenants.deleted_at')
            ->where('tenants.owner_user_id', $ownerId)
            ->where('tenants.status', TENANT_STATUS_ACTIVE)
            ->get(['tenants.id', 'users.first_name', 'users.last_name', 'properties.name as property_name', 'property_units.unit_name'])
            ->map(function ($r) {
                $r->name = trim($r->first_name . ' ' . $r->last_name);
                return $r;
            })
            ->sort(fn ($a, $b) => strcasecmp((string) $a->property_name, (string) $b->property_name)
                ?: strnatcasecmp((string) $a->unit_name, (string) $b->unit_name)
                ?: strcasecmp($a->name, $b->name))
            ->values();
    }

    /** What the issue form starts from for this tenant, type and date. */
    public function defaults(Tenant $tenant, string $type, Carbon $date): array
    {
        $owed = $this->outstanding($tenant, $date);
        $lease = $this->currentLease($tenant, $date);
        $leaseEnd = $lease ? Carbon::parse($lease->end_date) : ($tenant->lease_end_date ? Carbon::parse($tenant->lease_end_date) : null);

        return [
            'notice_date' => $date->toDateString(),
            'remedy_by' => self::addBusinessDays($date, self::REMEDY_BUSINESS_DAYS)->toDateString(),
            'vacate_by' => match ($type) {
                self::NON_RENEWAL => ($leaseEnd && $leaseEnd->gt($date) ? $leaseEnd : $date->copy()->addMonthNoOverflow()->endOfMonth())->toDateString(),
                default => $date->copy()->addMonthNoOverflow()->endOfMonth()->toDateString(),
            },
            'amount_owed' => $owed['total'] > 0 ? $owed['total'] : null,
            'lines' => $owed['lines'],
            'lease_end' => $leaseEnd?->toDateString(),
            'previous' => $this->previousOptions($tenant),
        ];
    }

    /**
     * Rent and charges that were due by $asAt and are still unpaid. No tax is
     * charged, so an invoice's total is its amount plus any late fee.
     */
    public function outstanding(Tenant $tenant, Carbon $asAt): array
    {
        $lines = DB::table('invoices')
            ->whereNull('deleted_at')
            ->where('tenant_id', $tenant->id)
            ->where('status', '!=', INVOICE_STATUS_PAID)
            ->whereDate('due_date', '<=', $asAt->toDateString())
            ->orderBy('due_date')->orderBy('id')
            ->get(['invoice_no', 'month', 'due_date', DB::raw(BillingLedgerService::INVOICE_TOTAL . ' as total')])
            ->map(fn ($i) => [
                'invoice_no' => $i->invoice_no,
                // Rent invoices store only the month name; add the year so the letter is unambiguous.
                'period' => in_array($i->month, ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'], true)
                    ? $i->month . ' ' . Carbon::parse($i->due_date)->year : (string) $i->month,
                'due_date' => Carbon::parse($i->due_date)->toDateString(),
                'amount' => round((float) $i->total, 2),
            ])
            ->values()->all();

        return ['lines' => $lines, 'total' => round(array_sum(array_column($lines, 'amount')), 2)];
    }

    public function issue(Tenant $tenant, array $data, int $userId): object
    {
        $type = $data['type'];
        $date = Carbon::parse($data['notice_date'])->startOfDay();
        $remedyBy = !empty($data['remedy_by']) ? Carbon::parse($data['remedy_by']) : null;
        $vacateBy = !empty($data['vacate_by']) ? Carbon::parse($data['vacate_by']) : null;

        $row = [
            'owner_user_id' => $tenant->owner_user_id,
            'tenant_id' => $tenant->id,
            'type' => $type,
            'notice_date' => $date->toDateString(),
            'remedy_by' => null,
            'vacate_by' => null,
            'amount_owed' => null,
            'lines' => null,
            'details' => $this->clean($data['details'] ?? null),
            'previous_notice_id' => null,
            'lease_agreement_id' => $this->currentLease($tenant, $date)?->id,
            'created_by' => $userId,
        ];

        if (in_array($type, [self::ARREARS, self::BREACH], true)) {
            abort_if(!$remedyBy || $remedyBy->lte($date), 422, __('The date to put it right by must be after the notice date.'));
            $row['remedy_by'] = $remedyBy->toDateString();
        }
        if ($type === self::ARREARS) {
            $owed = $this->outstanding($tenant, $date);
            $amount = round((float) ($data['amount_owed'] ?? 0), 2);
            abort_if($amount <= 0, 422, __('Enter the amount the tenant owes.'));
            $row['amount_owed'] = $amount;
            // The invoices are listed only when they add up to the amount demanded.
            $row['lines'] = abs($owed['total'] - $amount) < 0.01 && $owed['lines'] ? json_encode($owed['lines']) : null;
        }
        if ($type === self::BREACH) {
            abort_if(!$row['details'], 422, __('Describe what the tenant must put right.'));
        }
        if (in_array($type, [self::CANCELLATION, self::NON_RENEWAL], true)) {
            abort_if(!$vacateBy || $vacateBy->lte($date), 422, __('The date to move out by must be after the notice date.'));
            $row['vacate_by'] = $vacateBy->toDateString();
        }
        if ($type === self::CANCELLATION) {
            $prev = !empty($data['previous_notice_id']) ? DB::table('tenant_notices')->whereNull('deleted_at')
                ->where('tenant_id', $tenant->id)->whereIn('type', [self::ARREARS, self::BREACH])
                ->where('id', $data['previous_notice_id'])->first() : null;
            if ($prev) {
                $row['previous_notice_id'] = $prev->id;
                $row['amount_owed'] = $prev->type === self::ARREARS
                    ? ($this->outstanding($tenant, $date)['total'] ?: null) : null;
            }
            abort_if(!$prev && !$row['details'], 422, __('Choose the earlier notice that was not complied with, or give the reason for cancelling.'));
        }

        return DB::transaction(function () use ($row, $tenant, $date, $userId, $type) {
            $id = DB::table('tenant_notices')->insertGetId($row + [
                'reference' => 'TMP-' . uniqid(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $reference = sprintf('NTC-%d-%06d', $date->year, $id);
            DB::table('tenant_notices')->where('id', $id)->update(['reference' => $reference]);

            addNotification(
                self::title($type),
                __('You have been sent a notice (:ref). Please read it under Documents.', ['ref' => $reference]),
                route('tenant.document.index'),
                null,
                $tenant->user_id,
                $userId
            );

            return DB::table('tenant_notices')->find($id);
        });
    }

    public function withdraw(object $notice): void
    {
        DB::table('tenant_notices')->where('id', $notice->id)->update(['deleted_at' => now()]);
    }

    /** Earlier arrears and breach notices a cancellation can refer back to. */
    private function previousOptions(Tenant $tenant): array
    {
        return DB::table('tenant_notices')->whereNull('deleted_at')
            ->where('tenant_id', $tenant->id)->whereIn('type', [self::ARREARS, self::BREACH])
            ->orderByDesc('notice_date')->orderByDesc('id')
            ->get(['id', 'reference', 'type', 'notice_date', 'remedy_by'])
            ->map(fn ($n) => [
                'id' => $n->id,
                'label' => $n->reference . ' · ' . self::title($n->type) . ' · ' . Carbon::parse($n->notice_date)->format('d M Y'),
                'remedy_by' => $n->remedy_by,
            ])->all();
    }

    private function currentLease(Tenant $tenant, Carbon $date): ?object
    {
        return DB::table('lease_agreements')->whereNull('deleted_at')->where('tenant_id', $tenant->id)
            ->whereDate('start_date', '<=', $date->toDateString())->whereDate('end_date', '>=', $date->toDateString())
            ->orderByDesc('start_date')->first()
            ?? DB::table('lease_agreements')->whereNull('deleted_at')->where('tenant_id', $tenant->id)
                ->orderByDesc('start_date')->first();
    }

    /** Monday to Friday. Public holidays are not known here; the owner can move the date. */
    public static function addBusinessDays(Carbon $from, int $days): Carbon
    {
        $d = $from->copy();
        while ($days > 0) {
            $d->addDay();
            if (!$d->isWeekend()) {
                $days--;
            }
        }
        return $d;
    }

    private function clean($value): ?string
    {
        $value = trim(str_replace("\r\n", "\n", (string) $value));
        return $value === '' ? null : mb_substr($value, 0, self::MAX_DETAILS);
    }
}
