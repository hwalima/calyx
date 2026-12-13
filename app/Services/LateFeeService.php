<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;

/**
 * Late fees: an unpaid invoice past its due date carries the tenant's late fee
 * (a fixed amount, or a percentage of the invoice). Paid invoices are never touched.
 */
class LateFeeService
{
    public function feeFor(Invoice $invoice, ?Tenant $tenant = null): float
    {
        $tenant = $tenant ?: Tenant::withTrashed()->find($invoice->tenant_id);
        if (!$tenant || (float) $tenant->late_fee <= 0) {
            return 0.0;
        }
        return round($tenant->late_fee_type == TYPE_PERCENTAGE
            ? (float) $invoice->amount * (float) $tenant->late_fee * 0.01
            : (float) $tenant->late_fee, 2);
    }

    /** Bring one invoice's late fee up to date. Returns true if it changed. */
    public function apply(Invoice $invoice, ?Tenant $tenant = null): bool
    {
        if ((int) $invoice->status === INVOICE_STATUS_PAID || !$invoice->due_date || $invoice->due_date >= now()->toDateString()) {
            return false;
        }
        $fee = $this->feeFor($invoice, $tenant);
        if (round((float) $invoice->late_fee, 2) === $fee) {
            return false;
        }
        $invoice->late_fee = $fee;
        $invoice->save();
        return true;
    }

    /** Nightly: every unpaid overdue invoice. Returns how many changed. */
    public function applyAll(?int $ownerId = null): int
    {
        $changed = 0;
        $tenants = Tenant::withTrashed()
            ->when($ownerId, fn ($q) => $q->where('owner_user_id', $ownerId))
            ->get()->keyBy('id');
        Invoice::query()
            ->when($ownerId, fn ($q) => $q->where('owner_user_id', $ownerId))
            ->where('status', '!=', INVOICE_STATUS_PAID)
            ->whereDate('due_date', '<', now()->toDateString())
            ->chunkById(500, function ($invoices) use ($tenants, &$changed) {
                foreach ($invoices as $invoice) {
                    if ($this->apply($invoice, $tenants->get($invoice->tenant_id))) {
                        $changed++;
                    }
                }
            });
        return $changed;
    }
}
