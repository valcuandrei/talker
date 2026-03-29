<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('language_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('language_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['user_id', 'language_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('default_language_id')->nullable()->after('email')->constrained('languages')->nullOnDelete();
        });

        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->foreignId('language_id')->nullable()->after('user_id')->constrained('languages')->nullOnDelete()->index();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('language_id')->nullable()->after('session_id')->constrained('languages')->nullOnDelete()->index();
        });

        Schema::table('training_examples', function (Blueprint $table) {
            $table->foreignId('language_id')->nullable()->after('message_id')->constrained('languages')->nullOnDelete()->index();
        });
    }

    public function down(): void
    {
        Schema::table('training_examples', function (Blueprint $table) {
            $table->dropConstrainedForeignId('language_id');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('language_id');
        });

        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('language_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_language_id');
        });

        Schema::dropIfExists('language_user');
    }
};
