<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->index(['journal_id', 'year', 'month', 'day'], 'journal_entries_journal_date_idx');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(<<<'SQL'
                CREATE VIRTUAL TABLE IF NOT EXISTS journal_entry_notes_fts USING fts5(
                    entry_id UNINDEXED,
                    journal_id UNINDEXED,
                    plain_text,
                    tokenize='unicode61 remove_diacritics 2'
                )
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS rich_texts_fts_after_insert
                AFTER INSERT ON rich_texts
                WHEN NEW.record_type = 'App\Models\JournalEntry' AND NEW.field = 'notes'
                BEGIN
                    DELETE FROM journal_entry_notes_fts WHERE entry_id = NEW.record_id;
                    INSERT INTO journal_entry_notes_fts (entry_id, journal_id, plain_text)
                    SELECT NEW.record_id, je.journal_id, NEW.body
                    FROM journal_entries je
                    WHERE je.id = NEW.record_id AND NEW.body IS NOT NULL AND TRIM(NEW.body) != '';
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS rich_texts_fts_after_update
                AFTER UPDATE ON rich_texts
                WHEN NEW.record_type = 'App\Models\JournalEntry' AND NEW.field = 'notes'
                BEGIN
                    DELETE FROM journal_entry_notes_fts WHERE entry_id = OLD.record_id;
                    DELETE FROM journal_entry_notes_fts WHERE entry_id = NEW.record_id;
                    INSERT INTO journal_entry_notes_fts (entry_id, journal_id, plain_text)
                    SELECT NEW.record_id, je.journal_id, NEW.body
                    FROM journal_entries je
                    WHERE je.id = NEW.record_id AND NEW.body IS NOT NULL AND TRIM(NEW.body) != '';
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS rich_texts_fts_after_delete
                AFTER DELETE ON rich_texts
                WHEN OLD.record_type = 'App\Models\JournalEntry' AND OLD.field = 'notes'
                BEGIN
                    DELETE FROM journal_entry_notes_fts WHERE entry_id = OLD.record_id;
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS journal_entries_fts_after_delete
                AFTER DELETE ON journal_entries
                BEGIN
                    DELETE FROM journal_entry_notes_fts WHERE entry_id = OLD.id;
                END
            SQL);

            DB::statement(<<<'SQL'
                INSERT INTO journal_entry_notes_fts (entry_id, journal_id, plain_text)
                SELECT r.record_id, je.journal_id, r.body
                FROM rich_texts r
                INNER JOIN journal_entries je ON je.id = r.record_id
                WHERE r.record_type = 'App\Models\JournalEntry'
                  AND r.field = 'notes'
                  AND r.body IS NOT NULL
                  AND TRIM(r.body) != ''
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS rich_texts_fts_after_insert');
            DB::statement('DROP TRIGGER IF EXISTS rich_texts_fts_after_update');
            DB::statement('DROP TRIGGER IF EXISTS rich_texts_fts_after_delete');
            DB::statement('DROP TRIGGER IF EXISTS journal_entries_fts_after_delete');
            DB::statement('DROP TABLE IF EXISTS journal_entry_notes_fts');
        }

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex('journal_entries_journal_date_idx');
        });
    }
};
