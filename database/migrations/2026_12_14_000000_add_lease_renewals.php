<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lease renewals: a planned move-out date, a rent change that starts on a
 * given month, and a history of every renewal. Additive only.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (!Schema::hasColumn('tenants', 'move_out_date')) {
                $table->date('move_out_date')->nullable()->after('lease_end_date');
            }
            if (!Schema::hasColumn('tenants', 'next_rent')) {
                $table->decimal('next_rent', 12, 2)->nullable()->after('general_rent');
            }
            if (!Schema::hasColumn('tenants', 'next_rent_from')) {
                $table->date('next_rent_from')->nullable()->after('next_rent');
            }
        });

        if (!Schema::hasTable('lease_renewals')) {
            Schema::create('lease_renewals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('owner_user_id')->index();
                $table->date('old_end_date')->nullable();
                $table->date('new_end_date');
                $table->decimal('old_rent', 12, 2)->default(0);
                $table->decimal('new_rent', 12, 2)->default(0);
                $table->date('new_rent_from')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('lease_renewals');
        Schema::table('tenants', function (Blueprint $table) {
            foreach (['move_out_date', 'next_rent', 'next_rent_from'] as $col) {
                if (Schema::hasColumn('tenants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
