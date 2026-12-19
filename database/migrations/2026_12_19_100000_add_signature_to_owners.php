<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's signature, set on My Profile. Every printable document the
 * owner issues (leases, invoices, receipts, statements, notices) is signed
 * with it automatically.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('owners', 'signature_id')) {
            return;
        }
        Schema::table('owners', function (Blueprint $table) {
            $table->unsignedBigInteger('signature_id')->nullable();
            $table->string('signatory_name', 120)->nullable();
            $table->string('signatory_title', 120)->nullable();
        });
    }

    public function down()
    {
        Schema::table('owners', function (Blueprint $table) {
            $table->dropColumn(['signature_id', 'signatory_name', 'signatory_title']);
        });
    }
};
