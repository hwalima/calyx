<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rent roll editing: a part-payment splits a month's charge into the paid part
 * and an unpaid "balance" invoice linked back to it, and every correction made
 * on the rent roll is written to billing_adjustments so it can be traced.
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('invoices', 'parent_invoice_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_invoice_id')->nullable()->after('order_id');
                $table->index('parent_invoice_id', 'invoices_parent_invoice_index');
            });
        }

        if (!Schema::hasTable('billing_adjustments')) {
            Schema::create('billing_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('owner_user_id');
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('invoice_id')->nullable();
                $table->unsignedBigInteger('user_id');
                $table->string('period', 7); // Y-m of the charge
                $table->string('action', 20); // added, changed, removed
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['owner_user_id', 'tenant_id'], 'billing_adjustments_tenant_index');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('billing_adjustments');
        if (Schema::hasColumn('invoices', 'parent_invoice_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropIndex('invoices_parent_invoice_index');
                $table->dropColumn('parent_invoice_id');
            });
        }
    }
};
