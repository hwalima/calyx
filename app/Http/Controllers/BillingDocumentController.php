<?php

namespace App\Http\Controllers;

use App\Services\BillingLedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Printable documents: invoice, receipt, tenant statement and lease agreement.
 * Shared by owners/team members (scoped to their portfolio) and tenants
 * (scoped to their own tenancy only).
 */
class BillingDocumentController extends Controller
{
    public function __construct(private BillingLedgerService $ledger)
    {
    }

    public function invoice($id)
    {
        $invoice = $this->scopedInvoice($id);
        return view('common.documents.invoice', $this->invoiceData($invoice) + ['doc' => 'invoice']);
    }

    public function receipt($id)
    {
        $invoice = $this->scopedInvoice($id);
        abort_unless((int) $invoice->status === INVOICE_STATUS_PAID, 404);
        return view('common.documents.receipt', $this->invoiceData($invoice) + ['doc' => 'receipt']);
    }

    public function statement(Request $request, $tenantId = null)
    {
        $tenant = $this->scopedTenant($tenantId);
        $invoices = $this->ledger->invoiceRows([
            'invoices.tenant_id' => $tenant->id,
            'invoices.owner_user_id' => $tenant->owner_user_id,
        ]);

        $first = $invoices->min('created_at');
        $defaultFrom = $first ? Carbon::parse($first)->startOfMonth() : Carbon::today()->startOfYear();
        try {
            $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : $defaultFrom;
            $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : Carbon::today()->endOfDay();
        } catch (\Exception $e) {
            $from = $defaultFrom;
            $to = Carbon::today()->endOfDay();
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return view('common.documents.statement', [
            'doc' => 'statement',
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($tenant->owner_user_id),
            'from' => $from,
            'to' => $to,
            'statement' => $this->ledger->statement($invoices, $from, $to),
            'presets' => [
                __('This year') => [Carbon::today()->startOfYear(), Carbon::today()],
                __('Last 12 months') => [Carbon::today()->subMonths(11)->startOfMonth(), Carbon::today()],
                __('Last year') => [Carbon::today()->subYear()->startOfYear(), Carbon::today()->subYear()->endOfYear()],
                __('Whole tenancy') => [$defaultFrom, Carbon::today()],
            ],
            'backUrl' => $this->isTenant() ? route('tenant.invoice.index') : route('owner.tenant.details', [$tenant->id, 'tab' => 'payment']),
        ]);
    }

    public function lease($id)
    {
        $q = DB::table('lease_agreements')->whereNull('deleted_at')->where('id', $id);
        if ($this->isTenant()) {
            $q->whereIn('tenant_id', DB::table('tenants')->where('user_id', auth()->id())->pluck('id'));
        } else {
            $q->where('owner_user_id', getOwnerUserId());
        }
        $agreement = $q->first();
        abort_if(!$agreement, 404);

        return view('common.documents.lease', [
            'doc' => 'lease',
            'agreement' => $agreement,
            'tenant' => $this->tenantRow($agreement->tenant_id),
            'owner' => $this->ownerInfo($agreement->owner_user_id),
            'backUrl' => $this->isTenant() ? route('tenant.document.index') : route('owner.lease-agreement.index', ['tenant' => $agreement->tenant_id]),
        ]);
    }

    public function notice($id)
    {
        $q = DB::table('tenant_notices')->whereNull('deleted_at')->where('id', $id);
        if ($this->isTenant()) {
            $q->whereIn('tenant_id', DB::table('tenants')->where('user_id', auth()->id())->pluck('id'));
        } else {
            $q->where('owner_user_id', getOwnerUserId());
        }
        $notice = $q->first();
        abort_if(!$notice, 404);

        return view('common.documents.notice', [
            'doc' => 'notice',
            'notice' => $notice,
            'previous' => $notice->previous_notice_id ? DB::table('tenant_notices')->find($notice->previous_notice_id) : null,
            'lease' => $notice->lease_agreement_id ? DB::table('lease_agreements')->find($notice->lease_agreement_id) : null,
            'tenant' => $this->tenantRow($notice->tenant_id),
            'owner' => $this->ownerInfo($notice->owner_user_id),
            'backUrl' => $this->isTenant() ? route('tenant.document.index') : route('owner.notices.index'),
        ]);
    }

    private function invoiceData($invoice): array
    {
        $tenant = $this->tenantRow($invoice->tenant_id);
        $items = DB::table('invoice_items')
            ->leftJoin('invoice_types', 'invoice_types.id', '=', 'invoice_items.invoice_type_id')
            ->where('invoice_items.invoice_id', $invoice->id)->whereNull('invoice_items.deleted_at')
            ->select('invoice_items.*', 'invoice_types.name as type_name')->get();
        $order = $invoice->order_id ? DB::table('orders')
            ->leftJoin('gateways', 'gateways.id', '=', 'orders.gateway_id')
            ->where('orders.id', $invoice->order_id)
            ->select('orders.*', 'gateways.title as gateway_title')->first() : null;

        // No tax is charged: the invoice amount is the full charge.
        $subtotal = (float) $invoice->amount;
        $late = (float) $invoice->late_fee;
        $total = round($subtotal + $late, 2);

        // What else is still owed on this tenancy, so the document shows the full picture.
        $otherUnpaid = DB::table('invoices')->where('tenant_id', $invoice->tenant_id)->where('id', '!=', $invoice->id)
            ->whereNull('deleted_at')->where('status', '!=', INVOICE_STATUS_PAID)
            ->selectRaw('COUNT(*) n, COALESCE(SUM(' . BillingLedgerService::INVOICE_TOTAL . '),0) total')->first();

        $paid = (int) $invoice->status === INVOICE_STATUS_PAID;
        $paidAt = $paid ? Carbon::parse($order->created_at ?? $invoice->updated_at) : null;
        $overdueDays = !$paid && $invoice->due_date && Carbon::parse($invoice->due_date)->lt(Carbon::today())
            ? Carbon::parse($invoice->due_date)->diffInDays(Carbon::today()) : 0;

        return [
            'invoice' => $invoice,
            'issued' => Carbon::parse($invoice->getRawOriginal('created_at')),
            'items' => $items,
            'order' => $order,
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($invoice->owner_user_id),
            'subtotal' => $subtotal,
            'late' => $late,
            'total' => $total,
            'paid' => $paid,
            'paidAt' => $paidAt,
            'paidAmount' => $paid ? (float) ($order->total ?? $total) : 0,
            'receiptNo' => $paid ? $this->ledger->receiptNo($order->id ?? $invoice->id) : null,
            'overdueDays' => $overdueDays,
            'otherUnpaid' => $otherUnpaid,
            'statementUrl' => $this->isTenant() ? route('tenant.statement') : route('owner.tenant.statement', $invoice->tenant_id),
            'backUrl' => $this->isTenant() ? route('tenant.invoice.index') : route('owner.invoice.index'),
            'receiptUrl' => $paid ? ($this->isTenant() ? route('tenant.invoice.receipt', $invoice->id) : route('owner.invoice.receipt', $invoice->id)) : null,
            'invoiceUrl' => $this->isTenant() ? route('tenant.invoice.print', $invoice->id) : route('owner.invoice.print', $invoice->id),
            'payUrl' => (!$paid && $this->isTenant()) ? route('tenant.invoice.pay', $invoice->id) : null,
        ];
    }

    private function isTenant(): bool
    {
        return (int) auth()->user()->role === USER_ROLE_TENANT;
    }

    private function myTenantId(): int
    {
        return (int) DB::table('tenants')->where('user_id', auth()->id())->whereNull('deleted_at')
            ->orderByDesc('status')->orderByDesc('id')->value('id');
    }

    private function scopedInvoice($id)
    {
        $q = \App\Models\Invoice::query()->whereKey($id);
        if ($this->isTenant()) {
            $q->whereIn('tenant_id', DB::table('tenants')->where('user_id', auth()->id())->pluck('id'));
        } else {
            $q->where('owner_user_id', getOwnerUserId());
        }
        return $q->firstOrFail();
    }

    private function scopedTenant($tenantId)
    {
        if ($this->isTenant()) {
            $tenantId = $this->myTenantId();
        }
        $tenant = $this->tenantRow($tenantId);
        abort_if(!$tenant, 404);
        if (!$this->isTenant()) {
            abort_unless((int) $tenant->owner_user_id === (int) getOwnerUserId(), 404);
        }
        return $tenant;
    }

    private function tenantRow($tenantId)
    {
        return DB::table('tenants')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('tenant_details', 'tenant_details.tenant_id', '=', 'tenants.id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_details', 'property_details.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->where('tenants.id', $tenantId)
            ->select([
                'tenants.*', 'users.first_name', 'users.last_name', 'users.email', 'users.contact_number',
                'tenant_details.permanent_address', 'properties.name as property_name',
                'property_details.address as property_address', 'property_units.unit_name',
            ])->first();
    }

    private function ownerInfo($ownerUserId): object
    {
        return \App\Support\DocumentOwner::info((int) $ownerUserId);
    }
}
