<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'mode') && ! Schema::hasTable('chat_sessions')) {
            Schema::rename('sessions', 'chat_sessions');
        }

        if (Schema::hasTable('http_sessions') && ! Schema::hasTable('sessions')) {
            Schema::rename('http_sessions', 'sessions');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'payload') && ! Schema::hasTable('http_sessions')) {
            Schema::rename('sessions', 'http_sessions');
        }

        if (Schema::hasTable('chat_sessions') && Schema::hasColumn('chat_sessions', 'mode') && ! Schema::hasTable('sessions')) {
            Schema::rename('chat_sessions', 'sessions');
        }
    }
};
