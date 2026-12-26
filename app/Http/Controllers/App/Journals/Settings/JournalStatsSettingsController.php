<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Settings;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalConnector;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\MobileDevice;
use App\Models\RawEvidence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JournalStatsSettingsController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        // SQLite database file size
        $dbPath = config('database.default') === 'sqlite'
            ? (string) config('database.connections.sqlite.database', '')
            : '';
        $dbSizeBytes = ($dbPath !== '' && $dbPath !== ':memory:' && is_file($dbPath))
            ? (int) filesize($dbPath)
            : 0;

        // Directory storage breakdown under storage/app/private/journals/{id} & global private dirs
        $privateRoot = storage_path('app/private');
        $storageBreakdown = [
            'raw_sources' => $this->directoryStats($privateRoot . '/journals/' . $journal->id . '/raw_sources'),
            'attachments' => $this->directoryStats($privateRoot . '/journals/' . $journal->id . '/attachments'),
            'ml_artifacts' => $this->directoryStats($privateRoot . '/ml_artifacts'),
            'backups' => $this->directoryStats($privateRoot . '/backups'),
        ];
        $totalStorageBytes = array_sum(array_column($storageBreakdown, 'bytes'));

        // Key table counts scoped to this journal when journal_id exists
        $tables = [
            'journal_entries',
            'raw_evidence',
            'journal_attachments',
            'data_assertions',
            'life_events',
            'journal_people',
            'knowledge_graph_edges',
            'media_items',
            'decisions',
            'goals',
            'financial_transactions',
            'mobile_evidence_items',
            'owner_intelligence_patterns',
            'intelligence_prediction_records',
            'ml_models',
            'ml_predictions',
        ];

        $tableCounts = [];
        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table);
            if (Schema::hasColumn($table, 'journal_id')) {
                $query->where('journal_id', $journal->id);
            }
            $tableCounts[$table] = (int) $query->count();
        }

        // System cohesion summary
        $cohesion = [
            'llm_access_enabled' => $journal->llm_access_key !== null && $journal->llm_access_key !== '',
            'llm_can_write' => (bool) ($journal->llm_can_write ?? false),
            'local_llm_configured' => $journal->local_llm_enabled ?? false,
            'ml_enabled' => (bool) ($journal->ml_enabled ?? true),
            'ml_models_active' => Schema::hasTable('ml_models')
                ? MlModel::query()->where('journal_id', $journal->id)->where('status', 'active')->count()
                : 0,
            'ml_models_total' => Schema::hasTable('ml_models')
                ? MlModel::query()->where('journal_id', $journal->id)->count()
                : 0,
            'ml_predictions_total' => Schema::hasTable('ml_predictions')
                ? MlPrediction::query()->where('journal_id', $journal->id)->count()
                : 0,
            'mobile_devices_active' => Schema::hasTable('mobile_devices')
                ? MobileDevice::query()->where('journal_id', $journal->id)->where('status', 'active')->count()
                : 0,
            'connectors_count' => Schema::hasTable('journal_connectors')
                ? JournalConnector::query()->where('journal_id', $journal->id)->count()
                : 0,
        ];

        // Paginated Attachments Explorer
        $attFilter = is_string($request->query('att_filter')) ? $request->query('att_filter') : 'all';
        $attQueryText = is_string($request->query('att_q')) ? mb_trim($request->query('att_q')) : '';

        $attachmentsQuery = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->with(['entry', 'lifeEvent', 'person'])
            ->orderByDesc('created_at');

        if ($attFilter === 'raw') {
            $attachmentsQuery->where('is_raw_source', true);
        } elseif ($attFilter === 'attachments') {
            $attachmentsQuery->where('is_raw_source', false);
        }

        if ($attQueryText !== '') {
            $attachmentsQuery->where(static function ($q) use ($attQueryText): void {
                $like = '%' . $attQueryText . '%';
                $q->where('original_filename', 'like', $like)
                    ->orWhere('mime_type', 'like', $like)
                    ->orWhere('caption', 'like', $like)
                    ->orWhere('source_reference', 'like', $like);
            });
        }

        $attachments = $attachmentsQuery->paginate(15, ['*'], 'att_page')->withQueryString();

        // Paginated Raw Evidence Explorer
        $evType = is_string($request->query('ev_type')) ? $request->query('ev_type') : 'all';
        $evQueryText = is_string($request->query('ev_q')) ? mb_trim($request->query('ev_q')) : '';

        $evidenceQuery = RawEvidence::query()
            ->where('journal_id', $journal->id)
            ->with(['journalEntry', 'person'])
            ->orderByDesc('entry_date')
            ->orderByDesc('id');

        if ($evType !== 'all' && in_array($evType, RawEvidence::SOURCE_TYPES, true)) {
            $evidenceQuery->where('source_type', $evType);
        }

        if ($evQueryText !== '') {
            $evidenceQuery->where(static function ($q) use ($evQueryText): void {
                $like = '%' . $evQueryText . '%';
                $q->where('source_identifier', 'like', $like)
                    ->orWhere('raw_excerpt_or_transcript', 'like', $like);
            });
        }

        $rawEvidences = $evidenceQuery->paginate(15, ['*'], 'ev_page')->withQueryString();

        return view('app.journal.settings.stats.index', [
            'journal' => $journal,
            'dbPath' => $dbPath !== '' ? basename($dbPath) : config('database.default'),
            'dbSizeBytes' => $dbSizeBytes,
            'storageBreakdown' => $storageBreakdown,
            'totalStorageBytes' => $totalStorageBytes,
            'tableCounts' => $tableCounts,
            'cohesion' => $cohesion,
            'attachments' => $attachments,
            'rawEvidences' => $rawEvidences,
            'filters' => [
                'att_filter' => $attFilter,
                'att_q' => $attQueryText,
                'ev_type' => $evType,
                'ev_q' => $evQueryText,
            ],
        ]);
    }

    public function downloadEvidence(Request $request, string $slug, int $evidence): StreamedResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = RawEvidence::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($evidence);

        $safeId = preg_replace('/[^a-zA-Z0-9._-]/', '_', $record->source_identifier) ?: 'evidence';
        $filename = sprintf('raw_evidence_%s_%s_%d.txt', $record->entry_date->format('Y-m-d'), mb_substr($safeId, 0, 60), $record->id);
        $content = (string) $record->raw_excerpt_or_transcript;

        return response()->streamDownload(static function () use ($content): void {
            echo $content;
        }, $filename, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * @return array{files: int, bytes: int}
     */
    private function directoryStats(string $path): array
    {
        if (!is_dir($path)) {
            return ['files' => 0, 'bytes' => 0];
        }

        $files = 0;
        $bytes = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($iterator as $item) {
            if ($item instanceof SplFileInfo && $item->isFile()) {
                $files++;
                $bytes += (int) $item->getSize();
            }
        }

        return ['files' => $files, 'bytes' => $bytes];
    }
}
