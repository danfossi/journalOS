<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('journals', 'mobile_synthesis_mode')) {
            Schema::table('journals', function (Blueprint $table): void {
                $table->string('mobile_synthesis_mode', 32)
                    ->default('review_required')
                    ->after('allow_finance_in_external_ai');
            });
        }

        if (! Schema::hasColumn('mobile_evidence_items', 'synthesized_at')) {
            Schema::table('mobile_evidence_items', function (Blueprint $table): void {
                $table->timestamp('synthesized_at')->nullable()->after('processed_at');
                $table->index(['journal_id', 'synthesized_at']);
            });
        }

        if (! Schema::hasTable('journal_day_syntheses')) {
            Schema::create('journal_day_syntheses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
                $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->date('synthesis_date');
                $table->string('status', 32)->default('pending_review');
                $table->string('source_engine', 48)->default('internal_ai');
                $table->string('ai_provider', 48)->nullable();
                $table->string('ai_model', 120)->nullable();
                $table->text('proposed_notes')->nullable();
                $table->text('proposed_modules')->nullable();
                $table->text('proposed_events')->nullable();
                $table->text('proposed_decisions')->nullable();
                $table->text('proposed_media')->nullable();
                $table->text('proposed_assertions')->nullable();
                $table->json('evidence_ids')->nullable();
                $table->json('evidence_summary')->nullable();
                $table->float('confidence')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->timestamps();

                $table->index(['journal_id', 'status', 'synthesis_date']);
                $table->index(['journal_id', 'synthesis_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_day_syntheses');

        if (Schema::hasColumn('mobile_evidence_items', 'synthesized_at')) {
            Schema::table('mobile_evidence_items', function (Blueprint $table): void {
                $table->dropIndex(['journal_id', 'synthesized_at']);
                $table->dropColumn('synthesized_at');
            });
        }

        if (Schema::hasColumn('journals', 'mobile_synthesis_mode')) {
            Schema::table('journals', function (Blueprint $table): void {
                $table->dropColumn('mobile_synthesis_mode');
            });
        }
    }
};
