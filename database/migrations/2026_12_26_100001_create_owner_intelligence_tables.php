<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_intelligence_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('domain_key', 48);
            $table->string('label', 120);
            $table->unsignedInteger('item_count')->default(0);
            $table->unsignedInteger('observed_count')->default(0);
            $table->unsignedInteger('declared_count')->default(0);
            $table->unsignedInteger('inferred_count')->default(0);
            $table->unsignedInteger('calculated_count')->default(0);
            $table->unsignedInteger('validated_count')->default(0);
            $table->unsignedInteger('unknown_count')->default(0);
            $table->unsignedInteger('pending_review_count')->default(0);
            $table->decimal('data_coverage_pct', 5, 2)->default(0);
            $table->text('summary_text')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_analyzed_at')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'domain_key'], 'oi_domains_journal_key_uniq');
            $table->index(['user_id', 'domain_key'], 'oi_domains_user_key_idx');
        });

        Schema::create('owner_intelligence_model_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('run_type', 32)->default('incremental');
            $table->string('status', 24)->default('running');
            $table->string('model_identifier', 120)->default('deterministic-oi-v1');
            $table->string('model_version', 32)->default('1.0.0');
            $table->string('analysis_version', 32)->default('1.0.0');
            $table->string('input_signature', 64)->nullable();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->json('parameters')->nullable();
            $table->json('input_references')->nullable();
            $table->json('result_summary')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'created_at'], 'oi_runs_journal_created_idx');
            $table->index(['journal_id', 'input_signature'], 'oi_runs_journal_sig_idx');
        });

        Schema::create('owner_intelligence_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('domain_key', 48);
            $table->string('category', 80);
            $table->string('attribute_key', 120);
            $table->string('title', 255);
            $table->text('summary')->nullable();
            $table->json('structured_value')->nullable();
            $table->string('classification', 24)->default('inferred');
            $table->string('missing_state', 24)->default('true');
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('verification_status', 24)->default('unverified');
            $table->string('sensitivity', 24)->default('personal');
            $table->unsignedInteger('sample_size')->default(0);
            $table->boolean('is_current')->default(true);
            $table->boolean('is_hidden')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('superseded_by_item_id')->nullable()->constrained('owner_intelligence_items')->nullOnDelete();
            $table->text('change_reason')->nullable();
            $table->date('first_observed_at')->nullable();
            $table->date('last_observed_at')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('analytics_ref', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['journal_id', 'domain_key', 'is_current'], 'oi_items_journal_dom_cur_idx');
            $table->index(['journal_id', 'attribute_key', 'is_current'], 'oi_items_journal_attr_cur_idx');
            $table->index(['journal_id', 'classification'], 'oi_items_journal_cls_idx');
            $table->index(['journal_id', 'verification_status'], 'oi_items_journal_ver_idx');
        });

        Schema::create('owner_intelligence_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('owner_intelligence_items')->cascadeOnDelete();
            $table->string('stance', 24)->default('supporting');
            $table->string('reference_type', 48);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->date('reference_date')->nullable();
            $table->string('source_label', 120)->nullable();
            $table->text('excerpt')->nullable();
            $table->string('reference_url', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'stance'], 'oi_ev_item_stance_idx');
            $table->index(['journal_id', 'reference_type', 'reference_id'], 'oi_ev_ref_idx');
        });

        Schema::create('owner_intelligence_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('snapshot_type', 32)->default('personal_dna');
            $table->string('period_label', 80)->nullable();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->decimal('overall_coverage_pct', 5, 2)->default(0);
            $table->json('domain_summaries')->nullable();
            $table->json('key_characteristics')->nullable();
            $table->json('recurring_patterns')->nullable();
            $table->json('strengths')->nullable();
            $table->json('vulnerabilities')->nullable();
            $table->json('behavioral_tendencies')->nullable();
            $table->json('important_changes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'snapshot_type', 'created_at'], 'oi_snap_journal_type_idx');
        });

        Schema::create('owner_intelligence_patterns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('pattern_type', 48);
            $table->string('pattern_key', 120);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->json('sequence_steps')->nullable();
            $table->json('related_domains')->nullable();
            $table->unsignedInteger('occurrences_count')->default(0);
            $table->unsignedInteger('sample_size')->default(0);
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('classification', 24)->default('inferred');
            $table->string('verification_status', 24)->default('unverified');
            $table->date('first_seen_at')->nullable();
            $table->date('last_seen_at')->nullable();
            $table->json('evidence_dates')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'pattern_key'], 'oi_patterns_journal_key_uniq');
            $table->index(['journal_id', 'pattern_type'], 'oi_patterns_journal_type_idx');
        });

        Schema::create('owner_intelligence_correlations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('correlation_key', 120);
            $table->string('metric_x', 80);
            $table->string('metric_y', 80);
            $table->string('correlation_kind', 32)->default('pearson');
            $table->integer('lag_days')->default(0);
            $table->decimal('coefficient', 6, 4)->nullable();
            $table->decimal('spearman_rho', 6, 4)->nullable();
            $table->decimal('ci_low', 6, 4)->nullable();
            $table->decimal('ci_high', 6, 4)->nullable();
            $table->unsignedInteger('sample_size')->default(0);
            $table->string('interpretation', 500)->nullable();
            $table->string('limitations', 500)->nullable();
            $table->string('analytics_ref', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'correlation_key'], 'oi_corr_journal_key_uniq');
            $table->index(['journal_id', 'sample_size'], 'oi_corr_journal_n_idx');
        });

        Schema::create('owner_intelligence_anomalies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('anomaly_key', 120);
            $table->string('domain_key', 48);
            $table->string('metric', 80);
            $table->date('detected_date');
            $table->decimal('observed_value', 10, 3)->nullable();
            $table->decimal('baseline_value', 10, 3)->nullable();
            $table->decimal('z_score', 6, 3)->nullable();
            $table->string('severity', 20)->default('moderate');
            $table->text('description')->nullable();
            $table->string('status', 24)->default('active');
            $table->string('analytics_ref', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'anomaly_key'], 'oi_anom_journal_key_uniq');
            $table->index(['journal_id', 'detected_date'], 'oi_anom_journal_date_idx');
        });

        Schema::create('owner_intelligence_predictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('prediction_key', 120);
            $table->string('prediction_type', 48);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->boolean('is_sufficient_evidence')->default(false);
            $table->decimal('estimated_probability', 5, 4)->nullable();
            $table->unsignedInteger('horizon_days')->default(30);
            $table->decimal('confidence', 4, 3)->nullable();
            $table->unsignedInteger('sample_size')->default(0);
            $table->json('supporting_evidence')->nullable();
            $table->text('limitations')->nullable();
            $table->timestamp('recalculated_at')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'prediction_key'], 'oi_pred_journal_key_uniq');
            $table->index(['journal_id', 'prediction_type'], 'oi_pred_journal_type_idx');
        });

        Schema::create('owner_intelligence_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_run_id')->nullable()->constrained('owner_intelligence_model_runs')->nullOnDelete();
            $table->string('report_type', 32)->default('the_mirror');
            $table->string('title', 255);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('generation_mode', 32)->default('deterministic');
            $table->string('model_identifier', 120)->nullable();
            $table->json('sections')->nullable();
            $table->json('evidence_references')->nullable();
            $table->text('narrative_summary')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'report_type', 'created_at'], 'oi_rep_journal_type_idx');
        });

        Schema::create('owner_intelligence_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('owner_intelligence_items')->nullOnDelete();
            $table->string('action', 32);
            $table->json('previous_value')->nullable();
            $table->json('corrected_value')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'created_at'], 'oi_fb_journal_created_idx');
            $table->index(['item_id', 'action'], 'oi_fb_item_action_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_intelligence_feedback');
        Schema::dropIfExists('owner_intelligence_reports');
        Schema::dropIfExists('owner_intelligence_predictions');
        Schema::dropIfExists('owner_intelligence_anomalies');
        Schema::dropIfExists('owner_intelligence_correlations');
        Schema::dropIfExists('owner_intelligence_patterns');
        Schema::dropIfExists('owner_intelligence_snapshots');
        Schema::dropIfExists('owner_intelligence_evidence');
        Schema::dropIfExists('owner_intelligence_items');
        Schema::dropIfExists('owner_intelligence_model_runs');
        Schema::dropIfExists('owner_intelligence_domains');
    }
};
