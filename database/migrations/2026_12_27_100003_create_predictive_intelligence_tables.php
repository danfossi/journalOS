<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intelligence_prediction_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('prediction_uuid', 36)->unique();
            $table->string('category', 48);
            $table->string('subject_metric', 80);
            $table->text('statement');
            $table->timestamp('predicted_at');
            $table->date('window_from')->nullable();
            $table->date('window_to')->nullable();
            $table->string('horizon_type', 16)->default('medium');
            $table->unsignedInteger('horizon_days')->default(30);
            $table->date('target_date');
            $table->decimal('predicted_value', 12, 4)->nullable();
            $table->string('predicted_outcome', 160)->nullable();
            $table->decimal('calibrated_probability', 5, 4)->nullable();
            $table->decimal('uncertainty_low', 12, 4)->nullable();
            $table->decimal('uncertainty_high', 12, 4)->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('generation_method', 32)->default('statistical_forecast');
            $table->string('model_identifier', 120)->default('ewma-trend-v1');
            $table->string('model_version', 32)->default('1.0.0');
            $table->boolean('is_sufficient_evidence')->default(false);
            $table->unsignedInteger('sample_size')->default(0);
            $table->json('supporting_evidence')->nullable();
            $table->json('relevant_pattern_ids')->nullable();
            $table->text('limitations')->nullable();
            $table->string('validation_status', 32)->default('pending');
            $table->decimal('actual_value', 12, 4)->nullable();
            $table->string('actual_outcome', 160)->nullable();
            $table->decimal('absolute_error', 12, 4)->nullable();
            $table->decimal('brier_score', 6, 4)->nullable();
            $table->string('outcome_classification', 32)->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'category', 'horizon_type'], 'ipr_journal_cat_hor_idx');
            $table->index(['journal_id', 'validation_status', 'target_date'], 'ipr_journal_val_target_idx');
            $table->index(['journal_id', 'predicted_at'], 'ipr_journal_pred_idx');
        });

        Schema::create('intelligence_model_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('domain_category', 48);
            $table->string('horizon_type', 16);
            $table->string('model_identifier', 120);
            $table->string('model_version', 32);
            $table->unsignedInteger('evaluated_count')->default(0);
            $table->decimal('accuracy_rate', 5, 4)->nullable();
            $table->decimal('mean_absolute_error', 12, 4)->nullable();
            $table->decimal('mean_brier_score', 6, 4)->nullable();
            $table->unsignedInteger('false_positives')->default(0);
            $table->unsignedInteger('false_negatives')->default(0);
            $table->boolean('drift_detected')->default(false);
            $table->decimal('drift_score', 6, 4)->nullable();
            $table->json('calibration_buckets')->nullable();
            $table->timestamp('evaluated_at');
            $table->timestamps();

            $table->unique(['journal_id', 'domain_category', 'horizon_type', 'model_identifier'], 'ime_journal_dom_hor_mod_uniq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_model_evaluations');
        Schema::dropIfExists('intelligence_prediction_records');
    }
};
