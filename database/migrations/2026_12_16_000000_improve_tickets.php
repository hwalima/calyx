<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'priority')) {
                $table->tinyInteger('priority')->default(2)->after('status')->comment('1=low,2=normal,3=high,4=urgent');
            }
            if (!Schema::hasColumn('tickets', 'last_activity_at')) {
                $table->timestamp('last_activity_at')->nullable()->after('priority');
            }
            if (!Schema::hasColumn('tickets', 'last_reply_user_id')) {
                $table->unsignedBigInteger('last_reply_user_id')->nullable()->after('last_activity_at');
            }
            if (!Schema::hasColumn('tickets', 'reply_count')) {
                $table->unsignedInteger('reply_count')->default(0)->after('last_reply_user_id');
            }
            if (!Schema::hasColumn('tickets', 'resolved_at')) {
                $table->timestamp('resolved_at')->nullable()->after('reply_count');
            }
        });

        // A topic is optional now: tenants can raise a "General" ticket when the owner has set up no topics.
        DB::statement('ALTER TABLE tickets MODIFY topic_id BIGINT UNSIGNED NULL');

        // Fill the new columns for existing tickets.
        DB::statement('UPDATE tickets t SET
            reply_count = (SELECT COUNT(*) FROM ticket_replies r WHERE r.ticket_id = t.id AND r.deleted_at IS NULL),
            last_reply_user_id = (SELECT r.user_id FROM ticket_replies r WHERE r.ticket_id = t.id AND r.deleted_at IS NULL ORDER BY r.id DESC LIMIT 1),
            last_activity_at = COALESCE((SELECT MAX(r.created_at) FROM ticket_replies r WHERE r.ticket_id = t.id AND r.deleted_at IS NULL), t.created_at)');

        $this->addIndex('tickets', 'tickets_owner_status_index', '(owner_user_id, status)');
        $this->addIndex('tickets', 'tickets_user_index', '(user_id)');
        $this->addIndex('ticket_replies', 'ticket_replies_ticket_index', '(ticket_id)');

        // Topic names only need to be unique per owner, not across every owner on the platform.
        if ($this->hasIndex('ticket_topics', 'ticket_topics_name_unique')) {
            DB::statement('ALTER TABLE ticket_topics DROP INDEX ticket_topics_name_unique');
        }
        $this->addIndex('ticket_topics', 'ticket_topics_owner_name_index', '(owner_user_id, name)');
    }

    public function down()
    {
        foreach (['tickets' => ['tickets_owner_status_index', 'tickets_user_index'], 'ticket_replies' => ['ticket_replies_ticket_index'], 'ticket_topics' => ['ticket_topics_owner_name_index']] as $table => $indexes) {
            foreach ($indexes as $index) {
                if ($this->hasIndex($table, $index)) {
                    DB::statement("ALTER TABLE {$table} DROP INDEX {$index}");
                }
            }
        }
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['priority', 'last_activity_at', 'last_reply_user_id', 'reply_count', 'resolved_at']);
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return count(DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$name])) > 0;
    }

    private function addIndex(string $table, string $name, string $columns): void
    {
        if (!$this->hasIndex($table, $name)) {
            DB::statement("ALTER TABLE {$table} ADD INDEX {$name} {$columns}");
        }
    }
};
