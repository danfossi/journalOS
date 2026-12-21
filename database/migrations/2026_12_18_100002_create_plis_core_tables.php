<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('knowledge_graph_edges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('source_node_type', 32);
            $table->unsignedBigInteger('source_node_id');
            $table->string('source_label', 200);
            $table->string('relation_type', 64);
            $table->string('target_node_type', 32);
            $table->unsignedBigInteger('target_node_id');
            $table->string('target_label', 200);
            $table->float('weight')->default(1.0);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->string('verification_status', 24)->default('unverified');
            $table->float('confidence')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'source_node_type', 'source_node_id'], 'idx_kg_edges_source');
            $table->index(['journal_id', 'target_node_type', 'target_node_id'], 'idx_kg_edges_target');
            $table->index(['journal_id', 'relation_type'], 'idx_kg_edges_relation');
        });

        Schema::create('decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('title', 200);
            $table->date('decided_at');
            $table->string('domain', 48)->default('personal');
            $table->string('status', 24)->default('decided');
            $table->text('context')->nullable();
            $table->text('problem')->nullable();
            $table->json('alternatives')->nullable();
            $table->text('selected_option')->nullable();
            $table->text('reasoning')->nullable();
            $table->text('expected_outcomes')->nullable();
            $table->text('risks')->nullable();
            $table->text('actual_outcomes')->nullable();
            $table->text('lessons_learned')->nullable();
            $table->string('outcome_alignment', 24)->nullable();
            $table->float('confidence')->nullable();
            $table->json('related_people')->nullable();
            $table->json('related_event_ids')->nullable();
            $table->string('related_project', 160)->nullable();
            $table->json('review_intervals_days')->nullable();
            $table->date('next_review_date')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->timestamps();

            $table->index(['journal_id', 'decided_at'], 'idx_decisions_journal_date');
            $table->index(['journal_id', 'status', 'next_review_date'], 'idx_decisions_status_review');
        });

        Schema::create('decision_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('decision_id')->constrained('decisions')->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->unsignedInteger('interval_days')->nullable();
            $table->date('scheduled_for')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('status', 24)->default('pending');
            $table->text('actual_outcome')->nullable();
            $table->text('expectation_comparison')->nullable();
            $table->unsignedTinyInteger('outcome_score')->nullable();
            $table->text('lessons_learned')->nullable();
            $table->boolean('would_decide_again')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'status', 'scheduled_for'], 'idx_decision_reviews_schedule');
        });

        Schema::create('media_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('life_event_id')->nullable()->constrained('life_events')->nullOnDelete();
            $table->string('media_type', 32);
            $table->string('title', 255);
            $table->string('creator', 200)->nullable();
            $table->date('consumed_at')->nullable();
            $table->string('completion_status', 24)->default('completed');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('notes')->nullable();
            $table->json('topics')->nullable();
            $table->json('interests')->nullable();
            $table->json('related_people')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'media_type', 'consumed_at'], 'idx_media_items_journal_type_date');
            $table->index(['journal_id', 'completion_status'], 'idx_media_items_status');
        });

        Schema::create('financial_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('account_type', 32);
            $table->boolean('is_liability')->default(false);
            $table->string('currency', 8)->default('EUR');
            $table->decimal('current_balance', 14, 2)->default(0);
            $table->string('institution', 160)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['journal_id', 'is_active', 'is_liability'], 'idx_fin_accounts_journal');
        });

        Schema::create('net_worth_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->date('snapshot_date');
            $table->decimal('total_assets', 14, 2)->default(0);
            $table->decimal('total_liabilities', 14, 2)->default(0);
            $table->decimal('net_worth', 14, 2)->default(0);
            $table->string('currency', 8)->default('EUR');
            $table->json('breakdown')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'snapshot_date'], 'idx_net_worth_journal_date');
        });

        Schema::create('life_insights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('insight_key', 160)->nullable();
            $table->string('category', 48);
            $table->string('title', 255);
            $table->text('description');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->json('supporting_data')->nullable();
            $table->json('evidence_references')->nullable();
            $table->unsignedInteger('sample_size')->default(0);
            $table->float('confidence')->nullable();
            $table->string('inference_level', 24)->default('calculated');
            $table->json('alternative_explanations')->nullable();
            $table->json('related_domains')->nullable();
            $table->string('status', 24)->default('new');
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['journal_id', 'status', 'generated_at'], 'idx_life_insights_status');
            $table->index(['journal_id', 'insight_key'], 'idx_life_insights_key');
        });

        Schema::create('ai_memory_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('memory_type', 32)->default('fact');
            $table->string('domain', 48)->default('general');
            $table->string('title', 255);
            $table->text('content');
            $table->json('entities')->nullable();
            $table->json('keywords')->nullable();
            $table->json('token_weights')->nullable();
            $table->date('occurred_at')->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->string('verification_status', 24)->default('unverified');
            $table->float('confidence')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'memory_type', 'occurred_at'], 'idx_ai_memory_type_date');
            $table->index(['journal_id', 'domain'], 'idx_ai_memory_domain');
        });

        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('model', 120);
            $table->string('task_type', 40)->default('reasoning');
            $table->string('status', 24)->default('ok');
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->decimal('estimated_cost_usd', 10, 6)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'created_at'], 'idx_ai_usage_journal_time');
        });

        Schema::create('journal_connectors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('provider_key', 48);
            $table->string('name', 160);
            $table->string('status', 24)->default('configured');
            $table->text('config')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->string('sync_schedule', 32)->default('manual');
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_status', 24)->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('items_imported_total')->default(0);
            $table->timestamps();

            $table->index(['journal_id', 'provider_key'], 'idx_connectors_journal_provider');
        });

        Schema::create('connector_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_connector_id')->constrained('journal_connectors')->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('status', 24)->default('completed');
            $table->string('trigger_type', 24)->default('manual');
            $table->unsignedInteger('items_processed')->default(0);
            $table->unsignedInteger('items_created')->default(0);
            $table->unsignedInteger('items_skipped_duplicate')->default(0);
            $table->unsignedInteger('items_failed')->default(0);
            $table->text('summary')->nullable();
            $table->json('error_details')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['journal_connector_id', 'started_at'], 'idx_sync_logs_connector_time');
        });

        Schema::table('journals', function (Blueprint $table): void {
            $table->json('ai_task_models')->nullable()->after('local_llm_timeout');
            $table->string('ai_fallback_provider', 32)->nullable()->after('ai_task_models');
            $table->string('ai_fallback_model', 120)->nullable()->after('ai_fallback_provider');
            $table->string('ai_fallback_endpoint', 255)->nullable()->after('ai_fallback_model');
            $table->boolean('allow_finance_in_external_ai')->default(false)->after('ai_fallback_endpoint');
        });

        Schema::table('historical_reports', function (Blueprint $table): void {
            $table->string('report_type', 40)->default('historical')->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('historical_reports', function (Blueprint $table): void {
            $table->dropColumn('report_type');
        });

        Schema::table('journals', function (Blueprint $table): void {
            $table->dropColumn([
                'ai_task_models',
                'ai_fallback_provider',
                'ai_fallback_model',
                'ai_fallback_endpoint',
                'allow_finance_in_external_ai',
            ]);
        });

        Schema::dropIfExists('connector_sync_logs');
        Schema::dropIfExists('journal_connectors');
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_memory_items');
        Schema::dropIfExists('life_insights');
        Schema::dropIfExists('net_worth_snapshots');
        Schema::dropIfExists('financial_accounts');
        Schema::dropIfExists('media_items');
        Schema::dropIfExists('decision_reviews');
        Schema::dropIfExists('decisions');
        Schema::dropIfExists('knowledge_graph_edges');
    }
};
