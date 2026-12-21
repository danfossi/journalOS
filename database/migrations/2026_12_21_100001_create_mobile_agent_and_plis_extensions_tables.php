<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mobile_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('device_uid', 128);
            $table->string('name', 160);
            $table->string('platform', 32)->default('android');
            $table->string('os_version', 64)->nullable();
            $table->string('app_version', 64)->nullable();
            $table->string('status', 24)->default('active');
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
            $table->json('granted_capabilities')->nullable();
            $table->json('configured_collectors')->nullable();
            $table->json('sync_config')->nullable();
            $table->boolean('ai_processing_consent')->default(true);
            $table->unsignedInteger('retention_days')->nullable();
            $table->timestamp('registered_at');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revocation_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'device_uid'], 'uq_mobile_devices_journal_uid');
            $table->index(['user_id', 'status'], 'idx_mobile_devices_user_status');
            $table->index('personal_access_token_id', 'idx_mobile_devices_pat');
        });

        Schema::create('mobile_sync_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('mobile_device_id')->constrained('mobile_devices')->cascadeOnDelete();
            $table->string('batch_uid', 128);
            $table->string('schema_version', 24)->default('1.0');
            $table->string('status', 24)->default('accepted');
            $table->unsignedInteger('submitted_count')->default(0);
            $table->unsignedInteger('accepted_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->unsignedInteger('processed_count')->default(0);
            $table->json('accepted_event_ids')->nullable();
            $table->json('duplicate_event_ids')->nullable();
            $table->json('rejected_records')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['mobile_device_id', 'batch_uid'], 'uq_mobile_sync_batches_device_uid');
            $table->index(['journal_id', 'received_at'], 'idx_mobile_sync_batches_journal_time');
        });

        Schema::create('mobile_evidence_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('mobile_device_id')->nullable()->constrained('mobile_devices')->nullOnDelete();
            $table->foreignId('mobile_sync_batch_id')->nullable()->constrained('mobile_sync_batches')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->constrained('source_records')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('life_event_id')->nullable()->constrained('life_events')->nullOnDelete();
            $table->string('event_id', 160);
            $table->string('schema_version', 24)->default('1.0');
            $table->string('collector_id', 64);
            $table->string('source_type', 64);
            $table->string('source_id', 255)->nullable();
            $table->string('acquisition_method', 64)->default('official_api');
            $table->string('completeness_level', 32)->default('complete');
            $table->timestamp('source_timestamp')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->json('payload');
            $table->json('metadata')->nullable();
            $table->float('confidence')->nullable();
            $table->string('extraction_method', 80)->nullable();
            $table->string('evidence_reference', 255)->nullable();
            $table->string('inference_level', 24)->default('observed');
            $table->string('verification_status', 24)->default('unverified');
            $table->string('content_hash', 64)->nullable();
            $table->json('attachments')->nullable();
            $table->json('relationships')->nullable();
            $table->string('processing_status', 24)->default('pending');
            $table->text('processing_notes')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'event_id'], 'uq_mobile_evidence_journal_event');
            $table->index(['journal_id', 'collector_id', 'occurred_at'], 'idx_mobile_evidence_collector_time');
            $table->index(['journal_id', 'content_hash'], 'idx_mobile_evidence_hash');
            $table->index(['journal_id', 'processing_status'], 'idx_mobile_evidence_proc_status');
        });

        Schema::create('mobile_sync_checkpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('mobile_device_id')->constrained('mobile_devices')->cascadeOnDelete();
            $table->string('collector_id', 64);
            $table->string('cursor_token', 255)->nullable();
            $table->string('last_event_id', 160)->nullable();
            $table->timestamp('last_occurred_at')->nullable();
            $table->timestamp('last_synced_at');
            $table->unsignedBigInteger('records_synced_total')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['mobile_device_id', 'collector_id'], 'uq_mobile_checkpoints_device_collector');
            $table->index(['journal_id', 'collector_id'], 'idx_mobile_checkpoints_journal_collector');
        });

        Schema::create('mobile_media_uploads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('mobile_device_id')->nullable()->constrained('mobile_devices')->nullOnDelete();
            $table->string('upload_uid', 128)->unique();
            $table->string('media_kind', 24)->default('photo');
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('expected_size_bytes')->default(0);
            $table->unsignedBigInteger('received_size_bytes')->default(0);
            $table->string('sha256_checksum', 64)->nullable();
            $table->unsignedInteger('chunk_count')->default(1);
            $table->json('received_chunks')->nullable();
            $table->string('staging_path', 500)->nullable();
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('status', 24)->default('initiated');
            $table->foreignId('journal_attachment_id')->nullable()->constrained('journal_attachments')->nullOnDelete();
            $table->foreignId('mobile_evidence_item_id')->nullable()->constrained('mobile_evidence_items')->nullOnDelete();
            $table->timestamp('occurred_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'status'], 'idx_mobile_media_journal_status');
            $table->index(['journal_id', 'sha256_checksum'], 'idx_mobile_media_sha256');
        });

        Schema::create('mobile_device_diagnostics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('mobile_device_id')->constrained('mobile_devices')->cascadeOnDelete();
            $table->string('diagnostic_type', 48);
            $table->string('severity', 24)->default('info');
            $table->string('collector_id', 64)->nullable();
            $table->string('summary', 255);
            $table->json('payload')->nullable();
            $table->timestamp('reported_at');
            $table->timestamps();

            $table->index(['mobile_device_id', 'reported_at'], 'idx_mobile_diag_device_time');
            $table->index(['journal_id', 'severity'], 'idx_mobile_diag_journal_sev');
        });

        Schema::table('goals', function (Blueprint $table): void {
            $table->string('horizon', 24)->default('medium_term')->after('category');
            $table->string('objective_type', 24)->default('quantitative')->after('horizon');
            $table->boolean('is_habit')->default(false)->after('linked_module');
            $table->string('habit_frequency', 24)->nullable()->after('is_habit');
        });

        Schema::table('journals', function (Blueprint $table): void {
            $table->text('ai_provider_credentials')->nullable()->after('allow_finance_in_external_ai');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(<<<'SQL'
                CREATE VIRTUAL TABLE IF NOT EXISTS ai_memory_items_fts USING fts5(
                    memory_id UNINDEXED,
                    journal_id UNINDEXED,
                    title,
                    content,
                    tokenize='unicode61 remove_diacritics 2'
                )
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS ai_memory_items_fts_after_insert
                AFTER INSERT ON ai_memory_items
                BEGIN
                    INSERT INTO ai_memory_items_fts (memory_id, journal_id, title, content)
                    VALUES (NEW.id, NEW.journal_id, COALESCE(NEW.title, ''), COALESCE(NEW.content, ''));
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS ai_memory_items_fts_after_update
                AFTER UPDATE ON ai_memory_items
                BEGIN
                    DELETE FROM ai_memory_items_fts WHERE memory_id = OLD.id;
                    INSERT INTO ai_memory_items_fts (memory_id, journal_id, title, content)
                    VALUES (NEW.id, NEW.journal_id, COALESCE(NEW.title, ''), COALESCE(NEW.content, ''));
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS ai_memory_items_fts_after_delete
                AFTER DELETE ON ai_memory_items
                BEGIN
                    DELETE FROM ai_memory_items_fts WHERE memory_id = OLD.id;
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS ai_memory_items_fts_after_insert');
            DB::statement('DROP TRIGGER IF EXISTS ai_memory_items_fts_after_update');
            DB::statement('DROP TRIGGER IF EXISTS ai_memory_items_fts_after_delete');
            DB::statement('DROP TABLE IF EXISTS ai_memory_items_fts');
        }

        Schema::table('journals', function (Blueprint $table): void {
            $table->dropColumn('ai_provider_credentials');
        });

        Schema::table('goals', function (Blueprint $table): void {
            $table->dropColumn(['horizon', 'objective_type', 'is_habit', 'habit_frequency']);
        });

        Schema::dropIfExists('mobile_device_diagnostics');
        Schema::dropIfExists('mobile_media_uploads');
        Schema::dropIfExists('mobile_sync_checkpoints');
        Schema::dropIfExists('mobile_evidence_items');
        Schema::dropIfExists('mobile_sync_batches');
        Schema::dropIfExists('mobile_devices');
    }
};
