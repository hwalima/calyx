<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\RentRollService;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** The rent roll: see and correct what each tenant was charged and paid, month by month. */
class RentRollController extends Controller
{
    use ResponseTrait;

    public function __construct(private RentRollService $rentRoll)
    {
    }

    public function index(Request $request)
    {
        $properties = $this->rentRoll->properties();
        $propertyId = (int) $request->get('property', $properties->first()?->id);
        if ($propertyId && !$properties->contains('id', $propertyId)) {
            abort(404);
        }
        $years = $propertyId ? $this->rentRoll->years($propertyId) : [(int) now()->year];
        $year = (int) $request->get('year', $years[0]);
        if ($year < 2000 || $year > (int) now()->year + 1) {
            $year = (int) now()->year;
        }

        return view('owner.invoice.rent-roll', [
            'pageTitle' => __('Rent roll'),
            'navBillingCenterMMShowClass' => 'mm-show',
            'subNavRentRollMMActiveClass' => 'mm-active',
            'properties' => $properties,
            'propertyId' => $propertyId,
            'years' => $years,
            'year' => $year,
            'grid' => $propertyId ? $this->rentRoll->grid($propertyId, $year) : null,
            'types' => $this->rentRoll->types(),
            'gateways' => $this->rentRoll->gateways(),
        ]);
    }

    public function cell(Request $request)
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer',
            'year' => 'required|integer|min:2000|max:2100',
            'month' => 'required|integer|min:1|max:12',
        ]);
        try {
            return $this->success($this->rentRoll->cell($data['tenant_id'], $data['year'], $data['month']));
        } catch (Exception $e) {
            return $this->error([], $this->message($e));
        }
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer',
            'year' => 'required|integer|min:2000|max:2100',
            'month' => 'required|integer|min:1|max:12',
            'note' => 'nullable|string|max:250',
            'lines' => 'present|array|max:20',
            'lines.*.invoice_id' => 'nullable|integer',
            'lines.*.type_id' => 'nullable|integer',
            'lines.*.description' => 'nullable|string|max:180',
            'lines.*.charge' => 'nullable|numeric|min:0|max:999999',
            'lines.*.paid' => 'nullable|numeric|min:0|max:999999',
            'lines.*.paid_at' => 'nullable|date',
            'lines.*.gateway_id' => 'nullable|integer',
            'lines.*.remove' => 'nullable|boolean',
        ], [
            'lines.*.charge.numeric' => __('Enter the charge as a number.'),
            'lines.*.paid.numeric' => __('Enter the amount paid as a number.'),
            'lines.*.paid_at.date' => __('Enter a valid payment date.'),
        ]);
        try {
            $result = $this->rentRoll->save($data['tenant_id'], $data['year'], $data['month'], $data['lines'], $data['note'] ?? null);
            $msg = $result['changed'] ? __('Saved. Balances and statements now use the new figures.') : __('Nothing changed.');
            return $this->success($result, $msg);
        } catch (Exception $e) {
            return $this->error([], $this->message($e));
        }
    }

    private function message(Exception $e): string
    {
        if ($e instanceof ModelNotFoundException) {
            return __('That tenant or invoice is not available.');
        }
        if (get_class($e) === Exception::class) {
            return $e->getMessage();
        }
        Log::error($e);
        return __(SOMETHING_WENT_WRONG);
    }
}
