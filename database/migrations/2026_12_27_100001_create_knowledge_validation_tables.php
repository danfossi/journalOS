<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('knowledge_validation_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('issue_key', 160);
            $table->string('issue_type', 48);
            $table->string('severity', 16)->default('medium');
            $table->string('status', 24)->default('open');
            $table->string('subject_type', 48);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('related_subject_id')->nullable();
            $table->string('domain', 64)->nullable();
            $table->string('title', 255);
            $table->text('description');
            $table->text('proposed_resolution')->nullable();
            $table->json('evidence_snapshot')->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('detected_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('deferred_until')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'issue_key'], 'kvi_journal_key_uniq');
            $table->index(['journal_id', 'status', 'severity'], 'kvi_journal_status_sev_idx');
            $table->index(['journal_id', 'issue_type'], 'kvi_journal_type_idx');
            $table->index(['journal_id', 'subject_type', 'subject_id'], 'kvi_journal_subject_idx');
        });

        Schema::create('knowledge_quality_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type', 32);
            $table->string('scope_key', 80);
            $table->decimal('completeness_score', 5, 2)->default(0);
            $table->decimal('validation_score', 5, 2)->default(0);
            $table->decimal('consistency_score', 5, 2)->default(0);
            $table->decimal('overall_quality_score', 5, 2)->default(0);
            $table->unsignedInteger('open_issues_count')->default(0);
            $table->json('explanation')->nullable();
            $table->timestamp('computed_at');
            $table->timestamps();

            $table->index(['journal_id', 'scope_type', 'scope_key'], 'kqs_journal_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_quality_snapshots');
        Schema::dropIfExists('knowledge_validation_issues');
    }
};
