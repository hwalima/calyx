<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\ArrearsService;
use App\Services\RentBillingService;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;

/** Billing Center → Arrears: who owes what, how late, and one-click follow-up. */
class ArrearsController extends Controller
{
    use ResponseTrait;

    public function __construct(private ArrearsService $arrears)
    {
    }

    public function index(Request $request)
    {
        $ownerId = getOwnerUserId();
        $properties = Property::where('owner_user_id', $ownerId)->orderBy('name')->get(['id', 'name']);
        $propertyId = $properties->firstWhere('id', (int) $request->property) ? (int) $request->property : null;

        return view('owner.invoice.arrears', [
            'pageTitle' => __('Arrears'),
            'summary' => $this->arrears->summary($ownerId, $propertyId),
            'properties' => $properties,
            'propertyId' => $propertyId,
            'weeklyOn' => ArrearsService::weeklyOn($ownerId),
            'emailOn' => RentBillingService::emailEnabled(),
            'navInvoiceMMShowClass' => 'mm-show',
        ]);
    }

    public function email($tenantId)
    {
        $problem = $this->arrears->emailTenant(getOwnerUserId(), (int) $tenantId);
        return $problem === null
            ? $this->success([], __('Statement of arrears emailed.'))
            : $this->error([], $problem);
    }

    public function weekly(Request $request)
    {
        $on = $request->boolean('on');
        ArrearsService::setWeekly(getOwnerUserId(), $on);
        return $this->success(['on' => $on], $on
            ? __('Weekly arrears emails are on. Tenants who are behind get one every Monday morning.')
            : __('Weekly arrears emails are off.'));
    }
}
