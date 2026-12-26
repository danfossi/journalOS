<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('raw_evidence')) {
            return;
        }

        Schema::create('raw_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->date('entry_date');
            $table->string('source_type', 48);
            $table->string('source_identifier', 255);
            $table->string('sha256', 64);
            $table->longText('raw_excerpt_or_transcript');
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'sha256'], 'raw_evidence_journal_sha256_unique');
            $table->index(['journal_id', 'entry_date', 'source_type'], 'raw_evidence_journal_date_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_evidence');
    }
};
