<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'theme')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('theme', 16)->default('system')->after('locale');
            });
        }

        if (Schema::hasTable('journal_attachments')) {
            Schema::table('journal_attachments', function (Blueprint $table): void {
                if (!Schema::hasColumn('journal_attachments', 'journal_person_id')) {
                    $table->foreignId('journal_person_id')
                        ->nullable()
                        ->after('life_event_id')
                        ->constrained('journal_people')
                        ->nullOnDelete();
                }

                if (!Schema::hasColumn('journal_attachments', 'is_raw_source')) {
                    $table->boolean('is_raw_source')
                        ->default(false)
                        ->after('journal_person_id');
                }

                $table->index(['journal_id', 'journal_person_id'], 'ja_journal_person_idx');
            });
        }

        if (Schema::hasTable('raw_evidence')) {
            Schema::table('raw_evidence', function (Blueprint $table): void {
                if (!Schema::hasColumn('raw_evidence', 'journal_person_id')) {
                    $table->foreignId('journal_person_id')
                        ->nullable()
                        ->after('journal_entry_id')
                        ->constrained('journal_people')
                        ->nullOnDelete();
                }

                $table->index(['journal_id', 'journal_person_id'], 're_journal_person_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('raw_evidence') && Schema::hasColumn('raw_evidence', 'journal_person_id')) {
            Schema::table('raw_evidence', function (Blueprint $table): void {
                $table->dropIndex('re_journal_person_idx');
                $table->dropConstrainedForeignId('journal_person_id');
            });
        }

        if (Schema::hasTable('journal_attachments')) {
            Schema::table('journal_attachments', function (Blueprint $table): void {
                if (Schema::hasColumn('journal_attachments', 'journal_person_id')) {
                    $table->dropIndex('ja_journal_person_idx');
                    $table->dropConstrainedForeignId('journal_person_id');
                }
                if (Schema::hasColumn('journal_attachments', 'is_raw_source')) {
                    $table->dropColumn('is_raw_source');
                }
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'theme')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('theme');
            });
        }
    }
};
