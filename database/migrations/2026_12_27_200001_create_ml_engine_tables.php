<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('journals', 'ml_enabled')) {
            Schema::table('journals', function (Blueprint $table): void {
                $table->boolean('ml_enabled')->default(true)->after('allow_finance_in_external_ai');
                $table->json('ml_settings')->nullable()->after('ml_enabled');
            });
        }

        Schema::create('ml_models', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('model_key', 80);
            $table->string('name', 160);
            $table->string('domain', 64);
            $table->string('task_type', 40);
            $table->string('algorithm', 64);
            $table->string('framework', 40)->default('native_php');
            $table->string('status', 24)->default('experimental');
            $table->unsignedBigInteger('active_version_id')->nullable();
            $table->json('config')->nullable();
            $table->json('feature_schema')->nullable();
            $table->unsignedInteger('min_samples_required')->default(30);
            $table->timestamp('last_trained_at')->nullable();
            $table->timestamp('last_evaluated_at')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'model_key'], 'ml_models_journal_key_uniq');
            $table->index(['journal_id', 'domain', 'status'], 'ml_models_journal_domain_status_idx');
        });

        Schema::create('ml_model_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ml_model_id')->constrained('ml_models')->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 24)->default('candidate');
            $table->string('artifact_path', 255)->nullable();
            $table->string('artifact_sha256', 64)->nullable();
            $table->string('artifact_hmac', 64)->nullable();
            $table->unsignedInteger('artifact_bytes')->default(0);
            $table->string('feature_schema_version', 32)->default('1.0.0');
            $table->json('hyperparameters')->nullable();
            $table->json('training_summary')->nullable();
            $table->json('evaluation_metrics')->nullable();
            $table->json('baseline_metrics')->nullable();
            $table->boolean('beats_baseline')->default(false);
            $table->timestamp('promoted_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();

            $table->unique(['ml_model_id', 'version'], 'ml_model_versions_model_ver_uniq');
            $table->index(['journal_id', 'status'], 'ml_model_versions_journal_status_idx');
        });

        Schema::create('ml_training_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ml_model_id')->constrained('ml_models')->cascadeOnDelete();
            $table->unsignedBigInteger('ml_model_version_id')->nullable();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('run_uuid', 64)->unique();
            $table->string('status', 24)->default('queued');
            $table->string('trigger_source', 32)->default('manual');
            $table->unsignedInteger('sample_count')->default(0);
            $table->unsignedInteger('train_count')->default(0);
            $table->unsignedInteger('validation_count')->default(0);
            $table->string('split_strategy', 32)->default('temporal_holdout');
            $table->date('window_from')->nullable();
            $table->date('window_to')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->decimal('memory_peak_mb', 8, 2)->nullable();
            $table->json('logs')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'status'], 'ml_training_runs_journal_status_idx');
            $table->index(['ml_model_id', 'created_at'], 'ml_training_runs_model_created_idx');
        });

        Schema::create('ml_feature_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('feature_key', 80)->unique();
            $table->string('name', 160);
            $table->string('domain', 64);
            $table->text('description');
            $table->string('data_type', 24);
            $table->json('source_fields');
            $table->json('transformation_spec')->nullable();
            $table->string('version', 32)->default('1.0.0');
            $table->string('missing_policy', 32)->default('preserve_null');
            $table->string('sensitivity', 24)->default('standard');
            $table->string('temporal_semantics', 32)->default('daily_observation');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ml_feature_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('snapshot_uuid', 64)->unique();
            $table->string('feature_schema_version', 32)->default('1.0.0');
            $table->date('window_from')->nullable();
            $table->date('window_to')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('feature_keys');
            $table->json('coverage_stats');
            $table->string('content_sha256', 64);
            $table->timestamp('computed_at');
            $table->timestamps();

            $table->index(['journal_id', 'computed_at'], 'ml_feature_snapshots_journal_computed_idx');
        });

        Schema::create('ml_predictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ml_model_id')->constrained('ml_models')->cascadeOnDelete();
            $table->unsignedBigInteger('ml_model_version_id')->nullable();
            $table->unsignedBigInteger('ml_training_run_id')->nullable();
            $table->string('prediction_uuid', 64)->unique();
            $table->string('prediction_type', 32);
            $table->string('domain', 64);
            $table->string('target_metric', 80)->nullable();
            $table->date('target_date')->nullable();
            $table->string('subject_type', 48)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->decimal('predicted_value', 12, 4)->nullable();
            $table->string('predicted_label', 120)->nullable();
            $table->decimal('calibrated_probability', 5, 4)->nullable();
            $table->decimal('uncertainty_low', 12, 4)->nullable();
            $table->decimal('uncertainty_high', 12, 4)->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->json('feature_importances')->nullable();
            $table->text('explanation_text')->nullable();
            $table->json('evidence_references')->nullable();
            $table->text('limitations')->nullable();
            $table->string('validation_status', 24)->default('unverified');
            $table->decimal('actual_value', 12, 4)->nullable();
            $table->string('actual_label', 120)->nullable();
            $table->decimal('absolute_error', 12, 4)->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamp('predicted_at');
            $table->timestamps();

            $table->index(['journal_id', 'prediction_type', 'predicted_at'], 'ml_predictions_j_type_at_idx');
            $table->index(['journal_id', 'domain', 'target_date'], 'ml_predictions_j_dom_date_idx');
        });

        Schema::create('ml_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('ml_prediction_id')->nullable();
            $table->unsignedBigInteger('ml_model_id')->nullable();
            $table->string('feedback_type', 32);
            $table->string('corrected_label', 120)->nullable();
            $table->decimal('corrected_value', 12, 4)->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_eligible_for_training')->default(false);
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'ml_model_id'], 'ml_feedback_journal_model_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_feedback');
        Schema::dropIfExists('ml_predictions');
        Schema::dropIfExists('ml_feature_snapshots');
        Schema::dropIfExists('ml_feature_definitions');
        Schema::dropIfExists('ml_training_runs');
        Schema::dropIfExists('ml_model_versions');
        Schema::dropIfExists('ml_models');

        if (Schema::hasColumn('journals', 'ml_enabled')) {
            Schema::table('journals', function (Blueprint $table): void {
                $table->dropColumn(['ml_enabled', 'ml_settings']);
            });
        }
    }
};
