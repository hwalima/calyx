<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formal notices an owner issues to a tenant: letters of demand for arrears,
 * notices of breach, cancellation and notice to vacate, and notice that a
 * lease will not be renewed. Each row keeps the figures and dates as issued,
 * so the letter does not change if the tenant's account changes later.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('tenant_notices')) {
            return;
        }
        Schema::create('tenant_notices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_user_id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('type', 20);
            $table->string('reference', 40);
            $table->date('notice_date');
            $table->date('remedy_by')->nullable();
            $table->date('vacate_by')->nullable();
            $table->decimal('amount_owed', 12, 2)->nullable();
            $table->json('lines')->nullable();
            $table->text('details')->nullable();
            $table->unsignedBigInteger('previous_notice_id')->nullable();
            $table->unsignedBigInteger('lease_agreement_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['owner_user_id', 'tenant_id'], 'tenant_notices_owner_tenant_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tenant_notices');
    }
};
