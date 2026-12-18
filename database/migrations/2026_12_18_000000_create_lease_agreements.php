<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lease agreements issued to tenants. Each row keeps the terms as they were
 * when the lease was issued, so the document does not change if the tenant's
 * record is edited later.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('lease_agreements')) {
            return;
        }
        Schema::create('lease_agreements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_user_id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('reference', 40);
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('rent', 12, 2);
            $table->decimal('deposit', 12, 2)->default(0);
            $table->unsignedTinyInteger('due_day')->default(1);
            $table->decimal('late_fee', 12, 2)->default(0);
            $table->unsignedTinyInteger('late_fee_type')->default(0);
            $table->string('occupants', 255)->nullable();
            $table->string('utilities', 255)->nullable();
            $table->text('extra_terms')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['owner_user_id', 'tenant_id'], 'lease_agreements_owner_tenant_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('lease_agreements');
    }
};
