<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intelligence_behavioral_loops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('loop_key', 120);
            $table->string('title', 255);
            $table->text('trigger_description');
            $table->text('context_description')->nullable();
            $table->text('behavior_description');
            $table->text('immediate_consequence')->nullable();
            $table->text('long_term_consequence')->nullable();
            $table->unsignedInteger('frequency_count')->default(0);
            $table->unsignedInteger('avg_duration_minutes')->nullable();
            $table->string('habit_status', 24)->default('watch');
            $table->json('environmental_conditions')->nullable();
            $table->json('associated_people')->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->json('supporting_evidence')->nullable();
            $table->text('limitations')->nullable();
            $table->date('first_seen_at')->nullable();
            $table->date('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'loop_key'], 'ibl_journal_key_uniq');
            $table->index(['journal_id', 'habit_status'], 'ibl_journal_habit_idx');
        });

        Schema::create('intelligence_behavioral_experiments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loop_id')->nullable()->constrained('intelligence_behavioral_loops')->nullOnDelete();
            $table->string('title', 255);
            $table->text('observed_problem');
            $table->json('supporting_evidence')->nullable();
            $table->text('proposed_intervention');
            $table->text('expected_outcome');
            $table->text('measurement_criteria');
            $table->unsignedInteger('evaluation_days')->default(14);
            $table->string('status', 24)->default('suggested');
            $table->date('started_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->text('actual_outcome')->nullable();
            $table->unsignedTinyInteger('outcome_rating')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'status'], 'ibe_journal_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_behavioral_experiments');
        Schema::dropIfExists('intelligence_behavioral_loops');
    }
};
