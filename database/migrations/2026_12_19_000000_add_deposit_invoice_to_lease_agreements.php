<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A lease's deposit is optional. When the owner ticks it, the tenant is
 * invoiced for it once; the invoice is kept here so re-saving the lease
 * updates that invoice instead of charging again.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('lease_agreements', 'deposit_invoice_id')) {
            return;
        }
        Schema::table('lease_agreements', function (Blueprint $table) {
            $table->unsignedBigInteger('deposit_invoice_id')->nullable()->after('deposit');
        });
    }

    public function down()
    {
        Schema::table('lease_agreements', function (Blueprint $table) {
            $table->dropColumn('deposit_invoice_id');
        });
    }
};
