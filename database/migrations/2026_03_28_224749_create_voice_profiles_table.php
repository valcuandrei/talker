<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $dimensions = (int) config('speaker_verification.embedding_dimensions', 192);
        $supportsPgvector = $driver === 'pgsql' && $this->pgvectorIsAvailable();

        if ($supportsPgvector) {
            Schema::ensureVectorExtensionExists();
        }

        Schema::create('voice_profiles', function (Blueprint $table) use ($supportsPgvector, $dimensions) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->text('embedding_input')->nullable();

            if ($supportsPgvector) {
                $table->vector('embedding', dimensions: $dimensions)->nullable()->index();
            } else {
                $table->json('embedding')->nullable();
            }

            $table->unsignedInteger('sample_count')->default(0);
            $table->jsonb('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voice_profiles');
    }

    private function pgvectorIsAvailable(): bool
    {
        return DB::table('pg_available_extensions')
            ->where('name', 'vector')
            ->exists();
    }
};
