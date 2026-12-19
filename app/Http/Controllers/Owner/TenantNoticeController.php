<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\TenantNoticeService;
use App\Traits\ResponseTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Tenants → Notices: issue signed letters of demand, breach, cancellation and lease-end notices. */
class TenantNoticeController extends Controller
{
    use ResponseTrait;

    public function __construct(private TenantNoticeService $notices)
    {
    }

    public function index(Request $request)
    {
        $ownerId = (int) getOwnerUserId();
        $type = array_key_exists((string) $request->type, TenantNoticeService::types()) ? $request->type : null;

        return view('owner.tenants.notices', [
            'pageTitle' => __('Tenant notices'),
            'rows' => $this->notices->rows($ownerId, null, $type),
            'tenants' => $this->notices->tenants($ownerId),
            'types' => TenantNoticeService::types(),
            'type' => $type,
            'focusTenant' => (int) $request->tenant,
            'navTenantMMShowClass' => 'mm-show',
        ]);
    }

    /** Defaults for the issue form: amount owed, dates, earlier notices. */
    public function defaults(Request $request, $tenantId)
    {
        $tenant = $this->tenant($tenantId);
        $type = array_key_exists((string) $request->type, TenantNoticeService::types()) ? $request->type : TenantNoticeService::ARREARS;
        $date = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();
        return $this->success($this->notices->defaults($tenant, $type, $date));
    }

    public function store(Request $request, $tenantId)
    {
        $tenant = $this->tenant($tenantId);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(TenantNoticeService::types()))],
            'notice_date' => 'required|date',
            'remedy_by' => 'nullable|date',
            'vacate_by' => 'nullable|date',
            'amount_owed' => 'nullable|numeric|min:0|max:99999999',
            'details' => 'nullable|string|max:' . TenantNoticeService::MAX_DETAILS,
            'previous_notice_id' => 'nullable|integer',
        ]);

        $notice = $this->notices->issue($tenant, $data, auth()->id());
        return $this->success([
            'url' => route('owner.notices.print', $notice->id),
        ], __('Notice :ref issued. The tenant has been told and can read it under Documents.', ['ref' => $notice->reference]));
    }

    public function withdraw($id)
    {
        $notice = DB::table('tenant_notices')->whereNull('deleted_at')
            ->where('owner_user_id', getOwnerUserId())->where('id', $id)->first();
        abort_if(!$notice, 404);
        $this->notices->withdraw($notice);
        return $this->success([], __('Notice :ref withdrawn. The tenant no longer sees it.', ['ref' => $notice->reference]));
    }

    private function tenant($id): Tenant
    {
        return Tenant::with('user')->where('owner_user_id', getOwnerUserId())
            ->where('status', TENANT_STATUS_ACTIVE)->findOrFail($id);
    }
}
