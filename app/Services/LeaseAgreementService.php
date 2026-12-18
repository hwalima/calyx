<?php

namespace App\Services;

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

    /** Active tenants with their latest lease agreement (if any). */
    public function rows(int $ownerId): Collection
    {
        $latest = DB::table('lease_agreements')->whereNull('deleted_at')->where('owner_user_id', $ownerId)
            ->selectRaw('tenant_id, MAX(id) id')->groupBy('tenant_id');

        return DB::table('tenants')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->leftJoinSub($latest, 'l', 'l.tenant_id', '=', 'tenants.id')
            ->leftJoin('lease_agreements as a', 'a.id', '=', 'l.id')
            ->whereNull('tenants.deleted_at')
            ->where('tenants.owner_user_id', $ownerId)
            ->where('tenants.status', TENANT_STATUS_ACTIVE)
            ->get([
                'tenants.id', 'tenants.general_rent', 'tenants.next_rent', 'tenants.next_rent_from', 'tenants.move_out_date',
                'users.first_name', 'users.last_name', 'properties.name as property_name', 'property_units.unit_name',
                'a.id as agreement_id', 'a.reference', 'a.start_date', 'a.end_date', 'a.rent', 'a.deposit', 'a.due_day',
                'a.late_fee', 'a.late_fee_type', 'a.occupants', 'a.utilities', 'a.extra_terms', 'a.updated_at as agreement_updated',
            ])
            ->map(function ($r) {
                $r->name = trim($r->first_name . ' ' . $r->last_name);
                return $r;
            })
            ->sort(fn ($a, $b) => strcasecmp((string) $a->property_name, (string) $b->property_name)
                ?: strnatcasecmp((string) $a->unit_name, (string) $b->unit_name)
                ?: strcasecmp($a->name, $b->name))
            ->values();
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
            'deposit' => round((float) $tenant->security_deposit, 2),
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

        return DB::transaction(function () use ($tenant, $terms, $start, $end, $userId) {
            $row = [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'rent' => round((float) $terms['rent'], 2),
                'deposit' => round((float) ($terms['deposit'] ?? 0), 2),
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

    public function withdraw(object $agreement): void
    {
        DB::table('lease_agreements')->where('id', $agreement->id)->update(['deleted_at' => now()]);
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
        $tenant->save();
    }

    private function clean($value, int $max): ?string
    {
        $value = trim(preg_replace('/[ \t]+/', ' ', str_replace("\r", '', (string) $value)));
        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
