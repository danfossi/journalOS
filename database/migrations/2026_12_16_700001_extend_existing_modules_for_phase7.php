<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('module_health', function (Blueprint $table): void {
            $table->text('subjective_fatigue')->nullable()->after('health');
            $table->text('pain_discomfort')->nullable()->after('subjective_fatigue');
            $table->text('reported_symptoms')->nullable()->after('pain_discomfort');
            $table->text('illness_event')->nullable()->after('reported_symptoms');
        });

        Schema::table('module_meals', function (Blueprint $table): void {
            $table->text('water_intake_ml')->nullable()->after('notes');
            $table->text('supplements')->nullable()->after('water_intake_ml');
            $table->text('total_calories')->nullable()->after('supplements');
            $table->text('protein_g')->nullable()->after('total_calories');
            $table->text('carbs_g')->nullable()->after('protein_g');
            $table->text('fats_g')->nullable()->after('carbs_g');
            $table->text('fiber_g')->nullable()->after('fats_g');
            $table->text('measurement_kind')->nullable()->after('fiber_g');
        });

        Schema::table('module_work', function (Blueprint $table): void {
            $table->text('work_sessions_count')->nullable()->after('work_procrastinated');
            $table->text('focus_minutes')->nullable()->after('work_sessions_count');
            $table->text('meetings_count')->nullable()->after('focus_minutes');
            $table->text('context_switches')->nullable()->after('meetings_count');
            $table->text('tasks_completed')->nullable()->after('context_switches');
            $table->text('tasks_postponed')->nullable()->after('tasks_completed');
            $table->text('deadlines_met')->nullable()->after('tasks_postponed');
            $table->text('overtime_minutes')->nullable()->after('deadlines_met');
            $table->text('interruptions_count')->nullable()->after('overtime_minutes');
            $table->text('breaks_count')->nullable()->after('interruptions_count');
            $table->text('project_progress')->nullable()->after('breaks_count');
            $table->text('work_travel')->nullable()->after('project_progress');
        });

        Schema::table('module_cognitive_load', function (Blueprint $table): void {
            $table->text('is_proxy_estimate')->nullable()->after('load_quality');
            $table->text('proxy_basis')->nullable()->after('is_proxy_estimate');
        });
    }

    public function down(): void
    {
        Schema::table('module_cognitive_load', function (Blueprint $table): void {
            $table->dropColumn(['is_proxy_estimate', 'proxy_basis']);
        });

        Schema::table('module_work', function (Blueprint $table): void {
            $table->dropColumn([
                'work_sessions_count',
                'focus_minutes',
                'meetings_count',
                'context_switches',
                'tasks_completed',
                'tasks_postponed',
                'deadlines_met',
                'overtime_minutes',
                'interruptions_count',
                'breaks_count',
                'project_progress',
                'work_travel',
            ]);
        });

        Schema::table('module_meals', function (Blueprint $table): void {
            $table->dropColumn([
                'water_intake_ml',
                'supplements',
                'total_calories',
                'protein_g',
                'carbs_g',
                'fats_g',
                'fiber_g',
                'measurement_kind',
            ]);
        });

        Schema::table('module_health', function (Blueprint $table): void {
            $table->dropColumn([
                'subjective_fatigue',
                'pain_discomfort',
                'reported_symptoms',
                'illness_event',
            ]);
        });
    }
};
