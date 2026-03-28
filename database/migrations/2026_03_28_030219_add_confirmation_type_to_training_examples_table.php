<?php

use App\TrainingExampleConfirmationType;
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
        Schema::table('training_examples', function (Blueprint $table) {
            $table->string('confirmation_type')
                ->default(TrainingExampleConfirmationType::Pending->value)
                ->after('metadata');
        });

        DB::table('training_examples')->update([
            'confirmation_type' => TrainingExampleConfirmationType::Corrected->value,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('training_examples', function (Blueprint $table) {
            $table->dropColumn('confirmation_type');
        });
    }
};
