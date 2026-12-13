<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Leases: which ones are ending, renewing them (optionally with a rent change
 * that starts when the old lease ends), and planned move-outs.
 */
class LeaseService
{
    /**
     * Active tenants whose lease has ended or ends within $days (null = every lease).
     * Soonest first. Each row says what state the lease is in.
     */
    public function leases(int $ownerId, ?int $days = 90): Collection
    {
        $today = Carbon::today();
        return DB::table('tenants')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->whereNull('tenants.deleted_at')
            ->where('tenants.owner_user_id', $ownerId)
            ->where('tenants.status', TENANT_STATUS_ACTIVE)
            ->when($days !== null, fn ($q) => $q->where(function ($w) use ($today, $days) {
                $w->whereNull('tenants.lease_end_date')->orWhereDate('tenants.lease_end_date', '<=', $today->copy()->addDays($days));
            }))
            ->orderByRaw('tenants.lease_end_date IS NULL, tenants.lease_end_date')
            ->get([
                'tenants.id', 'tenants.lease_start_date', 'tenants.lease_end_date', 'tenants.move_out_date',
                'tenants.general_rent', 'tenants.next_rent', 'tenants.next_rent_from', 'tenants.unit_id',
                'users.first_name', 'users.last_name', 'users.email',
                'properties.name as property_name', 'property_units.unit_name',
            ])
            ->map(function ($t) use ($today) {
                $t->name = trim($t->first_name . ' ' . $t->last_name);
                $t->rent = round((float) $t->general_rent, 2);
                $t->days_left = $t->lease_end_date ? $today->diffInDays(Carbon::parse($t->lease_end_date), false) : null;
                $t->state = $t->move_out_date ? 'moving_out'
                    : ($t->lease_end_date === null ? 'no_end'
                    : ($t->days_left < 0 ? 'expired' : ($t->days_left <= 30 ? 'soon' : 'later')));
                return $t;
            });
    }

    /**
     * Renew a lease: extend it, optionally changing the rent. The new rent starts
     * the month after the old lease ends (never on a month already billed).
     */
    public function renew(Tenant $tenant, Carbon $newEnd, ?float $newRent, int $userId): array
    {
        $oldEnd = $tenant->lease_end_date ? Carbon::parse($tenant->lease_end_date) : null;
        $oldRent = round((float) $tenant->general_rent, 2);
        $newRent = $newRent !== null ? round($newRent, 2) : $oldRent;

        if ($oldEnd && $newEnd->lte($oldEnd)) {
            abort(422, __('The new end date must be after the current one (:date).', ['date' => $oldEnd->format('d M Y')]));
        }

        $from = null;
        if ($newRent !== $oldRent) {
            $from = $this->firstUnbilledMonth($tenant, $oldEnd ? $oldEnd->copy()->addDay()->startOfMonth() : Carbon::today()->startOfMonth());
        }

        DB::transaction(function () use ($tenant, $newEnd, $oldEnd, $oldRent, $newRent, $from, $userId) {
            DB::table('lease_renewals')->insert([
                'tenant_id' => $tenant->id, 'owner_user_id' => $tenant->owner_user_id,
                'old_end_date' => $oldEnd?->toDateString(), 'new_end_date' => $newEnd->toDateString(),
                'old_rent' => $oldRent, 'new_rent' => $newRent, 'new_rent_from' => $from?->toDateString(),
                'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $tenant->lease_end_date = $newEnd->toDateString();
            $tenant->move_out_date = null; // renewing cancels any planned move-out
            $tenant->next_rent = $from ? $newRent : null;
            $tenant->next_rent_from = $from?->toDateString();
            $tenant->save();
        });

        $message = $from
            ? __('Your lease has been renewed until :end. Your rent will be :rent from :month.', ['end' => $newEnd->format('d M Y'), 'rent' => cxMoney($newRent), 'month' => $from->translatedFormat('F Y')])
            : __('Your lease has been renewed until :end.', ['end' => $newEnd->format('d M Y')]);
        addNotification(__('Lease renewed'), $message, null, null, $tenant->user_id, $userId);

        return ['new_end' => $newEnd, 'new_rent' => $newRent, 'rent_from' => $from];
    }

    /** Plan a move-out. Rent is billed up to and including the month they leave. */
    public function setMoveOut(Tenant $tenant, ?Carbon $date): void
    {
        $tenant->move_out_date = $date?->toDateString();
        $tenant->save();
    }

    /** Rent for a month: the new rent once its start month arrives, otherwise the current rent. */
    public static function rentFor(object $tenant, Carbon $monthStart): float
    {
        if ($tenant->next_rent !== null && $tenant->next_rent_from && Carbon::parse($tenant->next_rent_from)->lte($monthStart)) {
            return round((float) $tenant->next_rent, 2);
        }
        return round((float) $tenant->general_rent, 2);
    }

    /** Once the new rent's month has been billed, it becomes the tenant's rent. */
    public static function promoteRent(Tenant $tenant, Carbon $monthStart): void
    {
        if ($tenant->next_rent !== null && $tenant->next_rent_from && Carbon::parse($tenant->next_rent_from)->lte($monthStart)) {
            $tenant->general_rent = $tenant->next_rent;
            $tenant->next_rent = null;
            $tenant->next_rent_from = null;
            $tenant->save();
        }
    }

    /** Leases ending in exactly these many days, for the reminder job. */
    public function endingInDays(array $days): Collection
    {
        $dates = array_map(fn ($d) => Carbon::today()->addDays($d)->toDateString(), $days);
        return Tenant::with('user')->where('status', TENANT_STATUS_ACTIVE)
            ->whereNull('move_out_date')->whereIn('lease_end_date', $dates)->get();
    }

    private function firstUnbilledMonth(Tenant $tenant, Carbon $month): Carbon
    {
        $month = $month->copy()->max(Carbon::today()->startOfMonth());
        while (Invoice::where('tenant_id', $tenant->id)->where('month', $month->format('F'))->whereYear('created_at', $month->year)->exists()) {
            $month->addMonthNoOverflow()->startOfMonth();
        }
        return $month;
    }
}
