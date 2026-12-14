<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tickets and maintenance requests become one "Maintenance" module, stored in the tickets table.
 *
 *  - created_by: who raised it (tenant, owner, team member or maintainer)
 *  - user_id: the tenant it concerns, or NULL (vacant unit, common area, raised without a tenant)
 *  - cost / cost_note: optional, filled in when a quote or invoice is ready
 *  - legacy_maintenance_id: the maintenance_requests row it was copied from
 *
 * Maintenance issue types are copied into ticket topics (the one category list) and every
 * maintenance request is copied into a ticket. The maintenance_requests table is left as it was.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('user_id');
            }
            if (!Schema::hasColumn('tickets', 'cost')) {
                $table->decimal('cost', 12, 2)->nullable()->after('resolved_at');
            }
            if (!Schema::hasColumn('tickets', 'cost_note')) {
                $table->string('cost_note', 191)->nullable()->after('cost');
            }
            if (!Schema::hasColumn('tickets', 'legacy_maintenance_id')) {
                $table->unsignedBigInteger('legacy_maintenance_id')->nullable()->after('cost_note');
            }
        });
        DB::statement('ALTER TABLE tickets MODIFY user_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE tickets MODIFY property_id BIGINT UNSIGNED NULL');
        DB::table('tickets')->whereNull('created_by')->update(['created_by' => DB::raw('user_id')]);

        if (!Schema::hasTable('maintenance_requests')) {
            return;
        }

        // 1. Issue types -> categories (matched by name per owner)
        $topicFor = [];
        if (Schema::hasTable('maintenance_issues')) {
            foreach (DB::table('maintenance_issues')->whereNull('deleted_at')->get() as $issue) {
                $name = trim((string) $issue->name);
                if ($name === '' || !$issue->owner_user_id) {
                    continue;
                }
                $topic = DB::table('ticket_topics')->where('owner_user_id', $issue->owner_user_id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->whereNull('deleted_at')->first();
                $topicId = $topic->id ?? DB::table('ticket_topics')->insertGetId([
                    'name' => $name,
                    'owner_user_id' => $issue->owner_user_id,
                    'status' => $issue->status ?? 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $topicFor[$issue->id] = [$topicId, $topic->name ?? $name];
            }
        }

        // 2. Requests -> tickets
        $done = DB::table('tickets')->whereNotNull('legacy_maintenance_id')->pluck('legacy_maintenance_id')->flip();
        $requests = DB::table('maintenance_requests')->whereNull('deleted_at')->orderBy('id')->get();
        foreach ($requests as $m) {
            if (isset($done[$m->id]) || !$m->owner_user_id) {
                continue;
            }
            $creator = $m->created_by ? DB::table('users')->where('id', $m->created_by)->first(['id', 'role']) : null;
            // The tenant it concerns: the one who reported it, else whoever lives in the unit now.
            $tenantUser = null;
            if ($creator && (int) $creator->role === 2) {
                $tenantUser = $creator->id;
            } elseif ($m->unit_id) {
                $tenantUser = DB::table('tenants')->where('unit_id', $m->unit_id)->where('status', 1)
                    ->whereNull('deleted_at')->orderByDesc('id')->value('user_id');
            }

            [$topicId, $issueName] = $topicFor[$m->issue_id] ?? [null, null];
            $status = match ((int) $m->status) {
                1 => 5, // completed -> resolved
                2 => 2, // in progress
                default => 1, // pending -> open
            };
            $created = $m->created_date ? $m->created_date . ' 08:00:00' : ($m->created_at ?? now());
            $resolvedAt = $status === 5 ? ($m->resolved_date ? $m->resolved_date . ' 17:00:00' : ($m->updated_at ?? now())) : null;
            $title = $issueName ?: 'Maintenance request';
            $details = trim((string) $m->details) !== '' ? $m->details : $title;

            $id = DB::table('tickets')->insertGetId([
                'ticket_no' => 'tmp-m' . $m->id . '-' . uniqid(),
                'owner_user_id' => $m->owner_user_id,
                'user_id' => $tenantUser,
                'created_by' => $m->created_by ?: $m->owner_user_id,
                'property_id' => $m->property_id,
                'unit_id' => $m->unit_id,
                'topic_id' => $topicId,
                'title' => mb_substr($title, 0, 150),
                'details' => $details,
                'status' => $status,
                'priority' => 2,
                'reply_count' => 0,
                'last_activity_at' => $m->updated_at ?? $created,
                'resolved_at' => $resolvedAt,
                'cost' => (float) $m->amount > 0 ? $m->amount : null,
                'legacy_maintenance_id' => $m->id,
                'created_at' => $created,
                'updated_at' => $m->updated_at ?? $created,
            ]);
            DB::table('tickets')->where('id', $id)->update(['ticket_no' => sprintf("%'.08d", $id)]);

            // Photo -> first-post attachment; invoice -> cost document
            if ($m->attach_id) {
                DB::table('file_managers')->where('id', $m->attach_id)
                    ->update(['origin_type' => 'App\Models\Ticket', 'origin_id' => $id]);
            }
            if ($m->invoice_id) {
                DB::table('file_managers')->where('id', $m->invoice_id)
                    ->update(['origin_type' => 'App\Models\TicketCost', 'origin_id' => $id]);
            }
        }

        $this->addIndex('tickets', 'tickets_property_index', '(property_id)');
        $this->addIndex('tickets', 'tickets_legacy_maintenance_index', '(legacy_maintenance_id)');
    }

    public function down()
    {
        $copied = DB::table('tickets')->whereNotNull('legacy_maintenance_id')->get(['id', 'legacy_maintenance_id']);
        foreach ($copied as $t) {
            $m = DB::table('maintenance_requests')->where('id', $t->legacy_maintenance_id)->first(['attach_id', 'invoice_id']);
            foreach (array_filter([$m->attach_id ?? null, $m->invoice_id ?? null]) as $fileId) {
                DB::table('file_managers')->where('id', $fileId)
                    ->update(['origin_type' => 'App\Models\MaintenanceRequest', 'origin_id' => $t->legacy_maintenance_id]);
            }
            DB::table('ticket_replies')->where('ticket_id', $t->id)->delete();
            DB::table('tickets')->where('id', $t->id)->delete();
        }
        Schema::table('tickets', function (Blueprint $table) {
            foreach (['created_by', 'cost', 'cost_note', 'legacy_maintenance_id'] as $column) {
                if (Schema::hasColumn('tickets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function addIndex(string $table, string $name, string $columns): void
    {
        $exists = DB::select('SHOW INDEX FROM ' . $table . ' WHERE Key_name = ?', [$name]);
        if (!$exists) {
            DB::statement('ALTER TABLE ' . $table . ' ADD INDEX ' . $name . ' ' . $columns);
        }
    }
};
