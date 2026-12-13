<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\BillingLedgerService;
use App\Traits\ResponseTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Lets an owner record an offline payment (cash / EFT) against an invoice,
 * or undo a payment that was recorded by mistake.
 */
class InvoicePaymentController extends Controller
{
    use ResponseTrait;

    /** Gateways an owner can record by hand. */
    private const MANUAL_SLUGS = ['cash', 'bank'];

    private function invoice($id): Invoice
    {
        return Invoice::where('owner_user_id', getOwnerUserId())->findOrFail($id);
    }

    public function record(Request $request, $id)
    {
        $invoice = $this->invoice($id);
        if ((int) $invoice->status === INVOICE_STATUS_PAID) {
            return $this->error([], __('This invoice is already paid.'));
        }

        $data = $request->validate([
            'paid_at' => 'required|date|before_or_equal:today',
            'gateway_id' => 'required|integer',
            'reference' => 'nullable|string|max:120',
        ], [
            'paid_at.before_or_equal' => __('The payment date cannot be in the future.'),
        ]);

        $gateway = Gateway::where('owner_user_id', getOwnerUserId())
            ->whereIn('slug', self::MANUAL_SLUGS)
            ->findOrFail($data['gateway_id']);

        $tenantUserId = optional($invoice->tenant)->user_id;
        if (!$tenantUserId) {
            return $this->error([], __('This invoice has no tenant, so a payment cannot be recorded.'));
        }

        $amount = round((float) $invoice->amount, 2);
        $tax = round((float) $invoice->tax_amount, 2);
        $total = round($amount + $tax + (float) $invoice->late_fee, 2);
        $currency = Currency::where('current_currency', ACTIVE)->value('currency_code') ?? 'ZAR';
        // Keep the time of day so two payments on the same date still sort in the order they were made.
        $paidAt = Carbon::parse($data['paid_at'])->setTimeFrom(now());

        DB::beginTransaction();
        try {
            // An unpaid invoice can carry an unfinished order (e.g. a bank slip that was never approved). Reuse it.
            $order = $invoice->order_id ? Order::find($invoice->order_id) : null;
            $order = $order ?: new Order();
            $order->user_id = $tenantUserId;
            $order->invoice_id = $invoice->id;
            $order->amount = $amount;
            $order->tax_amount = $tax;
            $order->system_currency = $currency;
            $order->gateway_id = $gateway->id;
            $order->gateway_currency = $currency;
            $order->conversion_rate = 1;
            $order->subtotal = $total;
            $order->total = $total;
            $order->transaction_amount = $total;
            $order->payment_status = INVOICE_STATUS_PAID;
            $order->payment_id = $data['reference'] ?? null;
            $order->transaction_id = $data['reference'] ?: 'MAN' . strtoupper(substr(md5(uniqid('', true)), 0, 12));
            $order->timestamps = false;
            $order->created_at = $paidAt;
            $order->updated_at = now();
            $order->save();

            $invoice->order_id = $order->id;
            $invoice->status = INVOICE_STATUS_PAID;
            $invoice->save();
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error([], getErrorMessage($e, $e->getMessage()));
        }

        return $this->success([
            'receipt_url' => route('owner.invoice.receipt', $invoice->id),
            'receipt_no' => (new BillingLedgerService())->receiptNo($order->id),
        ], __('Payment recorded.'));
    }

    public function undo($id)
    {
        $invoice = $this->invoice($id);
        if ((int) $invoice->status !== INVOICE_STATUS_PAID) {
            return $this->error([], __('This invoice is not marked as paid.'));
        }

        DB::beginTransaction();
        try {
            if ($invoice->order_id && ($order = Order::find($invoice->order_id))) {
                $order->delete(); // soft delete keeps an audit trail
            }
            $invoice->order_id = null;
            $invoice->status = INVOICE_STATUS_PENDING;
            $invoice->save();
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error([], getErrorMessage($e, $e->getMessage()));
        }

        return $this->success([], __('Payment removed. The invoice is unpaid again and can now be edited or deleted.'));
    }
}
