<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\LeaseAgreementService;
use App\Traits\ResponseTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Tenants → Lease agreements: issue each tenant's lease and print it. */
class LeaseAgreementController extends Controller
{
    use ResponseTrait;

    public function __construct(private LeaseAgreementService $agreements)
    {
    }

    public function index(Request $request)
    {
        $ownerId = (int) getOwnerUserId();
        $default = $this->defaultStart();
        $years = $this->agreements->years($ownerId, $default->year);
        $year = in_array((int) $request->year, $years, true) ? (int) $request->year : $default->year;
        // Issuing on this page uses the year being looked at: 1 Jan to 31 Dec.
        $start = $year === $default->year ? $default : Carbon::create($year, 1, 1)->startOfDay();
        $rows = $this->agreements->rows($ownerId, $year);

        return view('owner.tenants.lease-agreements', [
            'pageTitle' => __('Lease agreements'),
            'rows' => $rows,
            'year' => $year,
            'years' => $years,
            'start' => $start,
            'end' => $start->copy()->addYear()->subDay(),
            'activeCount' => $rows->where('is_active', true)->count(),
            'issuedForStart' => $rows->filter(fn ($r) => $r->start_date === $start->toDateString())->count(),
            'focus' => (int) $request->tenant,
            'navTenantMMShowClass' => 'mm-show',
        ]);
    }

    /** Defaults for the issue form of one tenant. */
    public function terms(Request $request, $tenantId)
    {
        $tenant = $this->tenant($tenantId);
        $start = $request->filled('start') ? Carbon::parse($request->start) : $this->defaultStart();
        return $this->success($this->agreements->defaults($tenant, $start, $start->copy()->addYear()->subDay()));
    }

    public function store(Request $request, $tenantId)
    {
        $tenant = $this->tenant($tenantId);
        $data = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'rent' => 'required|numeric|min:0.01|max:99999999',
            'charge_deposit' => 'nullable|boolean',
            'deposit' => 'nullable|required_if:charge_deposit,1|numeric|min:0|max:99999999',
            'due_day' => 'required|integer|min:1|max:28',
            'late_fee' => 'nullable|numeric|min:0|max:99999999',
            'late_fee_type' => 'nullable|in:' . TYPE_FIXED . ',' . TYPE_PERCENTAGE,
            'occupants' => 'nullable|string|max:255',
            'utilities' => 'nullable|string|max:255',
            'extra_terms' => 'nullable|string|max:' . LeaseAgreementService::MAX_EXTRA,
        ], [
            'end_date.after' => __('The lease must end after it starts.'),
            'deposit.required_if' => __('Enter the deposit amount, or untick "Charge a deposit".'),
        ]);
        if ((int) ($data['late_fee_type'] ?? TYPE_FIXED) === TYPE_PERCENTAGE && (float) ($data['late_fee'] ?? 0) > 100) {
            return $this->error([], __('A late fee percentage cannot be more than 100.'));
        }

        $agreement = $this->agreements->issue($tenant, $data, auth()->id());
        return $this->success([
            'url' => route('owner.lease-agreement.print', $agreement->id),
        ], __('Lease :ref saved. The tenant can view and download it under Documents.', ['ref' => $agreement->reference]));
    }

    public function issueAll(Request $request)
    {
        $data = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
        ], [
            'end_date.after' => __('The lease must end after it starts.'),
        ]);
        $result = $this->agreements->issueAll((int) getOwnerUserId(), Carbon::parse($data['start_date']), Carbon::parse($data['end_date']), auth()->id());

        if (!$result['issued']) {
            return $this->success($result, __('No new leases were needed: every tenant already has a lease starting on this date, or moves out before it starts.'));
        }
        $msg = trans_choice('{1} 1 lease issued.|[2,*] :count leases issued.', $result['issued'], ['count' => $result['issued']]);
        if ($result['skipped']) {
            $msg .= ' ' . trans_choice('{1} 1 tenant was skipped (already has this lease, moves out before it starts, or has no rent).|[2,*] :count tenants were skipped (already have this lease, move out before it starts, or have no rent).', $result['skipped'], ['count' => $result['skipped']]);
        }
        return $this->success($result, $msg);
    }

    public function withdraw($id)
    {
        $agreement = DB::table('lease_agreements')->whereNull('deleted_at')
            ->where('owner_user_id', getOwnerUserId())->where('id', $id)->first();
        abort_if(!$agreement, 404);
        $this->agreements->withdraw($agreement);
        return $this->success([], __('Lease :ref withdrawn. The tenant no longer sees it.', ['ref' => $agreement->reference]));
    }

    private function tenant($id): Tenant
    {
        return Tenant::with('user')->where('owner_user_id', getOwnerUserId())
            ->where('status', TENANT_STATUS_ACTIVE)->findOrFail($id);
    }

    /** Next 1 January, unless we are still in January (then this year's). */
    private function defaultStart(): Carbon
    {
        $today = Carbon::today();
        return $today->month === 1 ? $today->copy()->startOfYear() : $today->copy()->addYear()->startOfYear();
    }
}
