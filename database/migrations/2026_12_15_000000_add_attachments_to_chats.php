<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat attachments: photos, documents and shared locations, plus the
 * indexes the conversation and unread queries need. Additive only.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('chats', function (Blueprint $table) {
            if (!Schema::hasColumn('chats', 'type')) {
                $table->string('type', 20)->default('text')->after('message');
            }
            if (!Schema::hasColumn('chats', 'file_path')) {
                $table->string('file_path')->nullable()->after('type');
                $table->string('file_name')->nullable()->after('file_path');
                $table->string('file_mime', 120)->nullable()->after('file_name');
                $table->unsignedInteger('file_size')->nullable()->after('file_mime');
                $table->unsignedSmallInteger('file_width')->nullable()->after('file_size');
                $table->unsignedSmallInteger('file_height')->nullable()->after('file_width');
            }
            if (!Schema::hasColumn('chats', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('file_height');
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                $table->string('location_label')->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('chats', 'duration')) {
                $table->unsignedSmallInteger('duration')->nullable()->after('location_label');
            }
        });

        if (!$this->hasIndex('chats', 'chats_sender_receiver_index')) {
            Schema::table('chats', function (Blueprint $table) {
                $table->index(['sender_id', 'receiver_id'], 'chats_sender_receiver_index');
                $table->index(['receiver_id', 'is_seen'], 'chats_receiver_seen_index');
            });
        }
    }

    public function down()
    {
        Schema::table('chats', function (Blueprint $table) {
            if ($this->hasIndex('chats', 'chats_sender_receiver_index')) {
                $table->dropIndex('chats_sender_receiver_index');
                $table->dropIndex('chats_receiver_seen_index');
            }
            foreach (['type', 'file_path', 'file_name', 'file_mime', 'file_size', 'file_width', 'file_height', 'latitude', 'longitude', 'location_label', 'duration'] as $column) {
                if (Schema::hasColumn('chats', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(DB::select('SHOW INDEX FROM ' . $table))->contains(fn ($row) => $row->Key_name === $name);
    }
};
