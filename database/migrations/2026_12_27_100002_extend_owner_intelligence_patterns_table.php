<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('owner_intelligence_patterns', function (Blueprint $table): void {
            $table->string('pattern_category', 48)->default('cross_domain')->after('pattern_type');
            $table->string('lifecycle_status', 24)->default('discovered')->after('verification_status');
            $table->json('involved_metrics')->nullable()->after('related_domains');
            $table->json('trigger_conditions')->nullable()->after('involved_metrics');
            $table->json('observed_consequences')->nullable()->after('trigger_conditions');
            $table->json('statistical_significance')->nullable()->after('confidence');
            $table->json('alternative_explanations')->nullable()->after('statistical_significance');
            $table->json('contradictory_observations')->nullable()->after('alternative_explanations');
            $table->json('supporting_evidence')->nullable()->after('evidence_dates');
            $table->decimal('novelty_score', 4, 3)->nullable()->after('supporting_evidence');
            $table->unsignedInteger('version')->default(1)->after('novelty_score');
            $table->json('history')->nullable()->after('version');
            $table->timestamp('reviewed_at')->nullable()->after('history');
            $table->text('user_note')->nullable()->after('reviewed_at');

            $table->index(['journal_id', 'lifecycle_status'], 'oi_patterns_journal_lifecycle_idx');
            $table->index(['journal_id', 'pattern_category'], 'oi_patterns_journal_category_idx');
        });
    }

    public function down(): void
    {
        Schema::table('owner_intelligence_patterns', function (Blueprint $table): void {
            $table->dropIndex('oi_patterns_journal_lifecycle_idx');
            $table->dropIndex('oi_patterns_journal_category_idx');
            $table->dropColumn([
                'pattern_category',
                'lifecycle_status',
                'involved_metrics',
                'trigger_conditions',
                'observed_consequences',
                'statistical_significance',
                'alternative_explanations',
                'contradictory_observations',
                'supporting_evidence',
                'novelty_score',
                'version',
                'history',
                'reviewed_at',
                'user_note',
            ]);
        });
    }
};
