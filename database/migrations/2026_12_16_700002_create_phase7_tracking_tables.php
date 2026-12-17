<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('health_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('metric_type', 48);
            $table->double('value');
            $table->string('unit', 32);
            $table->timestamp('measured_at')->nullable();
            $table->string('device', 120)->nullable();
            $table->string('methodology', 120)->nullable();
            $table->string('measurement_kind', 24)->default('measured');
            $table->float('confidence')->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'metric_type', 'measured_at'], 'idx_health_metrics_journal_type_time');
            $table->index('journal_entry_id', 'idx_health_metrics_entry');
        });

        Schema::create('nutrition_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('meal_type', 32)->default('meal');
            $table->string('food_name', 255);
            $table->timestamp('eaten_at')->nullable();
            $table->double('calories')->nullable();
            $table->double('protein_g')->nullable();
            $table->double('carbs_g')->nullable();
            $table->double('fats_g')->nullable();
            $table->double('fiber_g')->nullable();
            $table->unsignedInteger('water_ml')->nullable();
            $table->string('measurement_kind', 24)->default('estimated');
            $table->string('estimation_source', 64)->nullable();
            $table->float('confidence')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->timestamps();

            $table->index(['journal_id', 'eaten_at'], 'idx_nutrition_items_journal_time');
            $table->index('journal_entry_id', 'idx_nutrition_items_entry');
        });

        Schema::create('social_interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('journal_person_id')->nullable()->constrained('journal_people')->nullOnDelete();
            $table->foreignId('entity_id')->nullable()->constrained('journal_entities')->nullOnDelete();
            $table->string('person_name', 160);
            $table->string('interaction_type', 64)->default('conversation');
            $table->string('channel', 32)->default('in_person');
            $table->boolean('is_in_person')->default(true);
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('initiator', 24)->nullable();
            $table->string('context', 255)->nullable();
            $table->string('shared_activity', 255)->nullable();
            $table->timestamp('interacted_at')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->float('confidence')->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->timestamps();

            $table->index(['journal_id', 'interacted_at'], 'idx_social_interactions_journal_time');
            $table->index(['journal_id', 'journal_person_id'], 'idx_social_interactions_person');
            $table->index('journal_entry_id', 'idx_social_interactions_entry');
        });

        Schema::create('financial_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('transaction_type', 24);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8)->default('EUR');
            $table->string('category', 80)->nullable();
            $table->string('merchant', 160)->nullable();
            $table->string('payment_method', 64)->nullable();
            $table->boolean('is_recurring')->default(false);
            $table->boolean('is_subscription')->default(false);
            $table->string('transaction_status', 24)->default('unverified');
            $table->timestamp('transacted_at')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->float('confidence')->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->timestamps();

            $table->index(['journal_id', 'transacted_at'], 'idx_fin_tx_journal_time');
            $table->index(['journal_id', 'transaction_type', 'category'], 'idx_fin_tx_type_cat');
            $table->index('journal_entry_id', 'idx_fin_tx_entry');
        });

        Schema::create('financial_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('category', 80);
            $table->string('period_type', 24)->default('monthly');
            $table->decimal('limit_amount', 12, 2);
            $table->string('currency', 8)->default('EUR');
            $table->date('active_from')->nullable();
            $table->date('active_to')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'category', 'period_type'], 'idx_fin_budgets_journal_cat');
        });

        Schema::create('module_digital_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_entry_id')->unique()->constrained('journal_entries')->cascadeOnDelete();
            $table->string('category', 64)->default('digital_activity');
            $table->unsignedInteger('screen_time_minutes')->nullable();
            $table->unsignedInteger('desktop_minutes')->nullable();
            $table->unsignedInteger('social_media_minutes')->nullable();
            $table->unsignedInteger('gaming_minutes')->nullable();
            $table->unsignedInteger('music_minutes')->nullable();
            $table->unsignedInteger('video_minutes')->nullable();
            $table->json('app_usage')->nullable();
            $table->json('browser_activity')->nullable();
            $table->json('content_consumed')->nullable();
            $table->string('measurement_kind', 24)->default('measured');
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->float('confidence')->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->timestamps();
        });

        Schema::create('goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();
            $table->string('status', 24)->default('active');
            $table->double('target_value')->nullable();
            $table->double('current_value')->nullable();
            $table->string('unit', 40)->nullable();
            $table->string('linked_module', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'status', 'category'], 'idx_goals_journal_status_cat');
        });

        Schema::create('goal_milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goal_id')->constrained('goals')->cascadeOnDelete();
            $table->string('title', 200);
            $table->date('target_date')->nullable();
            $table->double('target_value')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['goal_id', 'position'], 'idx_goal_milestones_goal_pos');
        });

        Schema::create('goal_progress_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goal_id')->constrained('goals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->date('recorded_date');
            $table->double('value');
            $table->text('note')->nullable();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->timestamps();

            $table->index(['goal_id', 'recorded_date'], 'idx_goal_progress_goal_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_progress_logs');
        Schema::dropIfExists('goal_milestones');
        Schema::dropIfExists('goals');
        Schema::dropIfExists('module_digital_activity');
        Schema::dropIfExists('financial_budgets');
        Schema::dropIfExists('financial_transactions');
        Schema::dropIfExists('social_interactions');
        Schema::dropIfExists('nutrition_items');
        Schema::dropIfExists('health_metrics');
    }
};
