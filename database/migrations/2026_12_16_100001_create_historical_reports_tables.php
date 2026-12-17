<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('historical_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 255);
            $table->string('period_type', 24)->default('custom');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('timezone', 64)->default('UTC');
            $table->string('output_format', 16)->default('both');
            $table->string('detail_level', 24)->default('complete');
            $table->boolean('include_evidence')->default(true);
            $table->boolean('include_statistics')->default(true);
            $table->boolean('include_charts')->default(true);
            $table->boolean('include_photos')->default(true);
            $table->boolean('include_sources')->default(true);
            $table->json('enabled_sections');
            $table->json('filters')->nullable();
            $table->unsignedInteger('latest_version')->default(0);
            $table->timestamps();

            $table->index(['journal_id', 'created_at'], 'idx_hist_reports_journal_created');
        });

        Schema::create('historical_report_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('historical_report_id')->constrained('historical_reports')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('status', 24)->default('pending');
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->text('error_message')->nullable();
            $table->string('dataset_snapshot_hash', 64)->nullable();
            $table->string('template_version', 32)->default('1.0.0');
            $table->string('methodology_version', 32)->default('2.0.0');
            $table->string('llm_model', 120)->nullable();
            $table->string('prompt_version', 32)->default('1.0.0');
            $table->json('source_coverage')->nullable();
            $table->string('pdf_disk', 32)->default('local');
            $table->string('pdf_path', 512)->nullable();
            $table->unsignedBigInteger('pdf_size_bytes')->nullable();
            $table->string('json_disk', 32)->default('local');
            $table->string('json_path', 512)->nullable();
            $table->unsignedBigInteger('json_size_bytes')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['historical_report_id', 'version_number'], 'uq_hist_report_version');
            $table->index('status', 'idx_hist_report_versions_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_report_versions');
        Schema::dropIfExists('historical_reports');
    }
};
