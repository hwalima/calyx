<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\RentBillingService;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;

/** "Bill rent" on the invoices page: preview a month's rent run, then create it. */
class RentRunController extends Controller
{
    use ResponseTrait;

    private function month(Request $request)
    {
        $request->validate(['month' => 'required|in:' . implode(',', array_keys(RentBillingService::monthOptions()))],
            ['month.in' => __('You can bill from :back months back up to next month.', ['back' => RentBillingService::MONTHS_BACK])]);
        return RentBillingService::parseMonth($request->month);
    }

    public function preview(Request $request, RentBillingService $billing)
    {
        $plan = $billing->preview(getOwnerUserId(), $this->month($request));
        $plan['total_text'] = cxMoney($plan['total']);
        $plan['email_on'] = RentBillingService::emailEnabled();
        foreach ($plan['bill'] as &$row) {
            $row['amount_text'] = cxMoney($row['amount']);
            $row['due_text'] = \Carbon\Carbon::parse($row['due_date'])->format('d M Y');
        }
        return $this->success($plan);
    }

    public function store(Request $request, RentBillingService $billing)
    {
        $result = $billing->run(getOwnerUserId(), $this->month($request), auth()->id());
        $message = $result['created'] > 0
            ? trans_choice(':n rent invoice created for :month.|:n rent invoices created for :month.', $result['created'], ['n' => $result['created'], 'month' => $result['label']])
            : __('Nothing to bill: everyone already has an invoice for :month.', ['month' => $result['label']]);
        if ($result['created'] > 0) {
            $message .= ' ' . ($result['emailed'] > 0
                ? trans_choice(':n tenant emailed.|:n tenants emailed.', $result['emailed'], ['n' => $result['emailed']])
                : __('No emails were sent (email is switched off or not set up).'));
        }
        return $this->success(['created' => $result['created'], 'emailed' => $result['emailed']], $message);
    }
}
