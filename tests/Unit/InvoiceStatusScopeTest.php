<?php

namespace Tests\Unit;

use App\Models\Invoice;
use Tests\TestCase;

class InvoiceStatusScopeTest extends TestCase
{
    public function test_invoice_status_scopes_use_the_invoices_table()
    {
        $pending = Invoice::query()->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')->pending()->toSql();
        $paid = Invoice::query()->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')->paid()->toSql();
        $overdue = Invoice::query()->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')->overDue()->toSql();

        foreach ([$pending, $paid, $overdue] as $sql) {
            $normalized = str_replace(['"', '`'], '', $sql);
            $this->assertStringContainsString('invoices.status', $normalized);
        }
        $normalizedOverdue = str_replace(['"', '`'], '', $overdue);
        $this->assertStringNotContainsString('where status', strtolower($normalizedOverdue));
    }
}
