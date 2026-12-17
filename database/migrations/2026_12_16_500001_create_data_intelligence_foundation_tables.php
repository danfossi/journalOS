<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('source_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->string('source_type', 60);
            $table->string('source_identifier', 255);
            $table->timestamp('source_timestamp')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->string('title', 255)->nullable();
            $table->text('excerpt')->nullable();
            $table->string('content_hash', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->boolean('is_deleted')->default(false);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->index(['journal_id', 'source_type']);
            $table->index(['journal_id', 'source_identifier']);
            $table->index(['journal_id', 'source_timestamp']);
        });

        Schema::create('journal_entities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->string('entity_type', 32);
            $table->string('canonical_name', 160);
            $table->string('normalized_name', 160);
            $table->unsignedBigInteger('journal_person_id')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('merged_into_entity_id')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('journal_person_id')->references('id')->on('journal_people')->nullOnDelete();
            $table->index(['journal_id', 'entity_type', 'normalized_name'], 'journal_entities_lookup_idx');
            $table->index(['journal_id', 'merged_into_entity_id'], 'journal_entities_merge_idx');
        });

        Schema::create('journal_entity_aliases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('entity_id');
            $table->string('alias', 160);
            $table->string('normalized_alias', 160);
            $table->string('source_type', 60)->nullable();
            $table->string('external_identifier', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('entity_id')->references('id')->on('journal_entities')->onDelete('cascade');
            $table->index(['journal_id', 'normalized_alias']);
            $table->index(['entity_id', 'is_active']);
        });

        Schema::create('journal_entity_merges', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('source_entity_id');
            $table->unsignedBigInteger('target_entity_id');
            $table->string('reason', 255)->nullable();
            $table->json('snapshot');
            $table->unsignedBigInteger('merged_by_user_id')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('source_entity_id')->references('id')->on('journal_entities')->onDelete('cascade');
            $table->foreign('target_entity_id')->references('id')->on('journal_entities')->onDelete('cascade');
            $table->foreign('merged_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['journal_id', 'source_entity_id']);
            $table->index(['journal_id', 'target_entity_id']);
        });

        Schema::create('data_assertions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('assertion_kind', 24)->default('fact');
            $table->string('domain', 64);
            $table->unsignedBigInteger('subject_entity_id')->nullable();
            $table->string('attribute_key', 120);
            $table->json('value_json')->nullable();
            $table->text('value_text')->nullable();
            $table->string('unit', 40)->nullable();
            $table->string('missing_state', 20)->default('true');
            $table->string('inference_level', 24)->default('observed');
            $table->string('verification_status', 24)->default('unverified');
            $table->float('confidence')->nullable();
            $table->string('extraction_method', 80)->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_to')->nullable();
            $table->timestamp('observed_at')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->unsignedBigInteger('superseded_by_assertion_id')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->string('invalidation_reason', 255)->nullable();
            $table->string('conflict_group_key', 160)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('subject_entity_id')->references('id')->on('journal_entities')->nullOnDelete();
            $table->index(['journal_id', 'domain', 'attribute_key'], 'data_assertions_domain_attr_idx');
            $table->index(['journal_id', 'journal_entry_id'], 'data_assertions_entry_idx');
            $table->index(['journal_id', 'conflict_group_key'], 'data_assertions_conflict_idx');
            $table->index(['journal_id', 'inference_level', 'verification_status'], 'data_assertions_status_idx');
            $table->index(['journal_id', 'valid_from', 'valid_to'], 'data_assertions_valid_idx');
        });

        Schema::create('assertion_evidence', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assertion_id');
            $table->unsignedBigInteger('source_record_id');
            $table->text('evidence_excerpt')->nullable();
            $table->string('evidence_location', 255)->nullable();
            $table->float('relevance_score')->nullable();
            $table->timestamps();

            $table->foreign('assertion_id')->references('id')->on('data_assertions')->onDelete('cascade');
            $table->foreign('source_record_id')->references('id')->on('source_records')->onDelete('cascade');
            $table->index(['assertion_id', 'source_record_id']);
        });

        Schema::create('assertion_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assertion_id');
            $table->unsignedInteger('version');
            $table->json('previous_state');
            $table->string('change_type', 40);
            $table->string('change_reason', 255)->nullable();
            $table->unsignedBigInteger('changed_by_user_id')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->foreign('assertion_id')->references('id')->on('data_assertions')->onDelete('cascade');
            $table->foreign('changed_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['assertion_id', 'version']);
        });

        Schema::create('life_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('event_type', 64);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->date('event_date')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('temporal_precision', 24)->default('day');
            $table->string('date_uncertainty', 120)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->string('status', 24)->default('actual');
            $table->string('inference_level', 24)->default('observed');
            $table->string('verification_status', 24)->default('unverified');
            $table->float('confidence')->nullable();
            $table->string('extraction_method', 80)->nullable();
            $table->timestamp('source_recorded_at')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->json('related_modules')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('merged_into_event_id')->nullable();
            $table->string('conflict_group_key', 160)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->index(['journal_id', 'event_date'], 'life_events_date_idx');
            $table->index(['journal_id', 'event_type'], 'life_events_type_idx');
            $table->index(['journal_id', 'status'], 'life_events_status_idx');
            $table->index(['journal_id', 'merged_into_event_id'], 'life_events_merge_idx');
            $table->index(['journal_id', 'conflict_group_key'], 'life_events_conflict_idx');
        });

        Schema::create('life_event_sources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('life_event_id');
            $table->unsignedBigInteger('source_record_id');
            $table->text('evidence_excerpt')->nullable();
            $table->string('reported_status', 24)->nullable();
            $table->float('confidence')->nullable();
            $table->timestamps();

            $table->foreign('life_event_id')->references('id')->on('life_events')->onDelete('cascade');
            $table->foreign('source_record_id')->references('id')->on('source_records')->onDelete('cascade');
            $table->unique(['life_event_id', 'source_record_id']);
        });

        Schema::create('life_event_entities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('life_event_id');
            $table->unsignedBigInteger('entity_id');
            $table->string('role', 64)->default('participant');
            $table->timestamps();

            $table->foreign('life_event_id')->references('id')->on('life_events')->onDelete('cascade');
            $table->foreign('entity_id')->references('id')->on('journal_entities')->onDelete('cascade');
            $table->unique(['life_event_id', 'entity_id', 'role']);
            $table->index('entity_id');
        });

        Schema::create('life_event_relations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('source_event_id');
            $table->unsignedBigInteger('target_event_id');
            $table->string('relation_type', 40);
            $table->float('similarity_score')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('source_event_id')->references('id')->on('life_events')->onDelete('cascade');
            $table->foreign('target_event_id')->references('id')->on('life_events')->onDelete('cascade');
            $table->index(['journal_id', 'relation_type']);
            $table->index(['source_event_id', 'relation_type']);
            $table->index(['target_event_id', 'relation_type']);
        });

        Schema::create('life_event_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('life_event_id');
            $table->unsignedInteger('version');
            $table->json('previous_state');
            $table->string('change_type', 40);
            $table->string('change_reason', 255)->nullable();
            $table->unsignedBigInteger('changed_by_user_id')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->foreign('life_event_id')->references('id')->on('life_events')->onDelete('cascade');
            $table->foreign('changed_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['life_event_id', 'version']);
        });

        Schema::create('journal_attachments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('source_record_id')->nullable();
            $table->unsignedBigInteger('life_event_id')->nullable();
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->text('caption')->nullable();
            $table->timestamp('taken_at')->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('source_record_id')->references('id')->on('source_records')->nullOnDelete();
            $table->foreign('life_event_id')->references('id')->on('life_events')->nullOnDelete();
            $table->index(['journal_id', 'taken_at']);
            $table->index(['journal_id', 'journal_entry_id']);
            $table->index(['journal_id', 'life_event_id']);
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(<<<'SQL'
                CREATE VIRTUAL TABLE IF NOT EXISTS life_events_fts USING fts5(
                    event_id UNINDEXED,
                    journal_id UNINDEXED,
                    name,
                    description,
                    tokenize='unicode61 remove_diacritics 2'
                )
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS life_events_fts_after_insert
                AFTER INSERT ON life_events
                BEGIN
                    INSERT INTO life_events_fts (event_id, journal_id, name, description)
                    VALUES (NEW.id, NEW.journal_id, COALESCE(NEW.name, ''), COALESCE(NEW.description, ''));
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS life_events_fts_after_update
                AFTER UPDATE ON life_events
                BEGIN
                    DELETE FROM life_events_fts WHERE event_id = OLD.id;
                    INSERT INTO life_events_fts (event_id, journal_id, name, description)
                    VALUES (NEW.id, NEW.journal_id, COALESCE(NEW.name, ''), COALESCE(NEW.description, ''));
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS life_events_fts_after_delete
                AFTER DELETE ON life_events
                BEGIN
                    DELETE FROM life_events_fts WHERE event_id = OLD.id;
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS life_events_fts_after_insert');
            DB::statement('DROP TRIGGER IF EXISTS life_events_fts_after_update');
            DB::statement('DROP TRIGGER IF EXISTS life_events_fts_after_delete');
            DB::statement('DROP TABLE IF EXISTS life_events_fts');
        }

        Schema::dropIfExists('journal_attachments');
        Schema::dropIfExists('life_event_revisions');
        Schema::dropIfExists('life_event_relations');
        Schema::dropIfExists('life_event_entities');
        Schema::dropIfExists('life_event_sources');
        Schema::dropIfExists('life_events');
        Schema::dropIfExists('assertion_revisions');
        Schema::dropIfExists('assertion_evidence');
        Schema::dropIfExists('data_assertions');
        Schema::dropIfExists('journal_entity_merges');
        Schema::dropIfExists('journal_entity_aliases');
        Schema::dropIfExists('journal_entities');
        Schema::dropIfExists('source_records');
    }
};
