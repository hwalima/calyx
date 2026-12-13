<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Maintainer;
use App\Models\Notification;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use App\Services\OwnerService;
use App\Services\PropertyService;
use App\Services\TicketService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{
    public $propertyService;
    public $ticketService;

    public function __construct()
    {
        $this->propertyService = new PropertyService;
        $this->ticketService = new TicketService;
    }

    public function dashboard()
    {
        $data['pageTitle'] = __('Dashboard');
        $data['totalProperties'] = Property::where('owner_user_id', getOwnerUserId())->count();
        $data['totalUnits'] = PropertyUnit::query()->join('properties', 'property_units.property_id', '=', 'properties.id')->where('properties.owner_user_id', getOwnerUserId())->count();
        $data['totalTenants'] = Tenant::where('owner_user_id', getOwnerUserId())->where('status', TENANT_STATUS_ACTIVE)->count();
        $data['properties'] = $this->propertyService->getAllCount()->take(3);
        $data['tickets'] = $this->ticketService->getAll();
        $data['totalMaintainers'] = Maintainer::where('owner_user_id', getOwnerUserId())->count();

        // Money charts and insights
        $ledger = new \App\Services\BillingLedgerService();
        $data['canMoney'] = $this->canSeeMoney();
        if ($data['canMoney']) {
            $data['dash'] = $ledger->dashboard((int) getOwnerUserId(), 12);
            $data['quickInsights'] = $ledger->quickInsights($data['dash'], getCurrencySymbol());
            $data['propertyOptions'] = Property::where('owner_user_id', getOwnerUserId())->orderBy('name')->pluck('name', 'id');
            $data['aiReady'] = \App\Services\AiService::isReady();
            $data['aiReport'] = (new \App\Services\AiInsightService())->cached('owner', (int) getOwnerUserId());
        }
        $data['leaseAlert'] = null;
        if (auth()->user()->can('Manage Tenant')) {
            $soon = (new \App\Services\LeaseService())->leases((int) getOwnerUserId(), 30);
            $data['leaseAlert'] = [
                'expired' => $soon->where('state', 'expired')->count(),
                'soon' => $soon->where('state', 'soon')->count(),
            ];
        }
        return view('owner.dashboard')->with($data);
    }

    /** JSON for the dashboard filters (period and property). */
    public function data(Request $request)
    {
        abort_unless($this->canSeeMoney(), 403);
        $months = in_array((int) $request->months, [3, 6, 12, 24, 36]) ? (int) $request->months : 12;
        $propertyId = $request->filled('property')
            ? Property::where('owner_user_id', getOwnerUserId())->whereKey($request->property)->value('id')
            : null;
        $ledger = new \App\Services\BillingLedgerService();
        $dash = $ledger->dashboard((int) getOwnerUserId(), $months, $propertyId);
        return response()->json([
            'dash' => $dash,
            'insights' => $ledger->quickInsights($dash, getCurrencySymbol()),
        ]);
    }

    private function canSeeMoney(): bool
    {
        $user = auth()->user();
        return $user->role == USER_ROLE_OWNER || $user->can('Manage Billing') || $user->can('Manage Report');
    }

    public function notification()
    {
        $data['pageTitle'] = __('Notification');
        Notification::query()
            ->where(function ($q) {
                $q->where('notifications.user_id', getOwnerUserId())
                    ->orWhere('notifications.user_id', null);
            })
            ->update(['is_seen' => ACTIVE]);
        return view('owner.notification')->with($data);
    }

    public function topSearch(Request $request)
    {
        $data['status'] = false;
        if ($request->keyword) {
            $ownerService = new OwnerService;
            $searchContent = $ownerService->topSearch($request);
            $data['data'] = view('owner.top-search-append', $searchContent)->render();
            $data['status'] = $searchContent['status'];
        }
        return response()->json($data);
    }
}
