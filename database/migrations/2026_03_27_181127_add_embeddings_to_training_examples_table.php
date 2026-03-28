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
        $dimensions = (int) config('training.embeddings.dimensions', 1536);
        $supportsPgvector = $driver === 'pgsql' && $this->pgvectorIsAvailable();

        if ($supportsPgvector) {
            Schema::ensureVectorExtensionExists();
        }

        Schema::table('training_examples', function (Blueprint $table) use ($supportsPgvector, $dimensions) {
            $table->text('embedding_input')->nullable()->after('metadata');

            if ($supportsPgvector) {
                $table->vector('embedding', dimensions: $dimensions)->nullable()->after('embedding_input')->index();

                return;
            }

            $table->json('embedding')->nullable()->after('embedding_input');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('training_examples', function (Blueprint $table) {
            $table->dropColumn(['embedding_input', 'embedding']);
        });
    }

    private function pgvectorIsAvailable(): bool
    {
        return DB::table('pg_available_extensions')
            ->where('name', 'vector')
            ->exists();
    }
};
