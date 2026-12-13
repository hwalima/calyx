<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\LeaseService;
use App\Traits\ResponseTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Tenants → Leases: leases ending soon, renew, plan a move-out. */
class LeaseController extends Controller
{
    use ResponseTrait;

    public function __construct(private LeaseService $leases)
    {
    }

    public function index(Request $request)
    {
        $range = in_array($request->range, ['30', '90', 'all'], true) ? $request->range : '90';
        $ownerId = getOwnerUserId();
        $rows = $this->leases->leases($ownerId, $range === 'all' ? null : (int) $range);

        return view('owner.tenants.leases', [
            'pageTitle' => __('Leases'),
            'rows' => $rows,
            'range' => $range,
            'counts' => [
                'expired' => $rows->where('state', 'expired')->count(),
                'soon' => $rows->where('state', 'soon')->count(),
                'moving' => $rows->where('state', 'moving_out')->count(),
            ],
            'history' => DB::table('lease_renewals')
                ->join('tenants', 'tenants.id', '=', 'lease_renewals.tenant_id')
                ->join('users', 'users.id', '=', 'tenants.user_id')
                ->where('lease_renewals.owner_user_id', $ownerId)
                ->orderByDesc('lease_renewals.id')->limit(8)
                ->get(['lease_renewals.*', 'users.first_name', 'users.last_name']),
            'navTenantMMShowClass' => 'mm-show',
        ]);
    }

    private function tenant($id): Tenant
    {
        return Tenant::where('owner_user_id', getOwnerUserId())->where('status', TENANT_STATUS_ACTIVE)->findOrFail($id);
    }

    public function renew(Request $request, $id)
    {
        $tenant = $this->tenant($id);
        $request->validate([
            'new_end_date' => 'required|date|after:today',
            'new_rent' => 'nullable|numeric|min:0.01|max:99999999',
        ], [
            'new_end_date.after' => __('The new end date must be in the future.'),
        ]);
        $result = $this->leases->renew(
            $tenant,
            Carbon::parse($request->new_end_date),
            $request->filled('new_rent') ? (float) $request->new_rent : null,
            auth()->id()
        );
        $msg = __('Lease renewed until :end.', ['end' => $result['new_end']->format('d M Y')]);
        if ($result['rent_from']) {
            $msg .= ' ' . __('New rent :rent from :month.', ['rent' => cxMoney($result['new_rent']), 'month' => $result['rent_from']->translatedFormat('F Y')]);
        }
        return $this->success([], $msg);
    }

    public function moveOut(Request $request, $id)
    {
        $tenant = $this->tenant($id);
        if ($request->boolean('cancel')) {
            $this->leases->setMoveOut($tenant, null);
            return $this->success([], __('Move-out cancelled. Rent will keep being billed.'));
        }
        $request->validate(['move_out_date' => 'required|date|after_or_equal:' . now()->subMonths(3)->toDateString()]);
        $date = Carbon::parse($request->move_out_date);
        $this->leases->setMoveOut($tenant, $date);
        return $this->success([], __('Move-out set for :date. Rent is billed up to :month, then stops.', [
            'date' => $date->format('d M Y'), 'month' => $date->translatedFormat('F Y'),
        ]));
    }
}
