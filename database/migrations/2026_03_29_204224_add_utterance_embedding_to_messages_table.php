<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql' || ! $this->pgvectorIsAvailable()) {
            return;
        }

        Schema::ensureVectorExtensionExists();

        $dimensions = (int) config('training.utterance_embeddings.dimensions', 768);

        Schema::table('messages', function (Blueprint $table) use ($dimensions) {
            $table->vector('utterance_embedding', dimensions: $dimensions)
                ->nullable()
                ->after('voice_profile_id');
        });

        DB::statement(sprintf(
            'CREATE INDEX messages_utterance_embedding_ivfflat ON messages USING ivfflat (utterance_embedding vector_cosine_ops) WITH (lists = %d)',
            max(1, (int) config('training.utterance_embeddings.index_lists', 50)),
        ));
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql' || ! Schema::hasColumn('messages', 'utterance_embedding')) {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS messages_utterance_embedding_ivfflat');

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('utterance_embedding');
        });
    }

    private function pgvectorIsAvailable(): bool
    {
        return DB::table('pg_available_extensions')
            ->where('name', 'vector')
            ->exists();
    }
};
