<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Jobs\LogUserAction;
use App\Models\AiMemoryItem;
use App\Models\AssertionEvidence;
use App\Models\DataAssertion;
use App\Models\Decision;
use App\Models\DecisionReview;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\GoalMilestone;
use App\Models\GoalProgressLog;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalBackup;
use App\Models\JournalEntity;
use App\Models\JournalEntityAlias;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\LifeInsight;
use App\Models\MediaItem;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\MobileSyncCheckpoint;
use App\Models\ModuleCognitiveLoad;
use App\Models\ModuleDayType;
use App\Models\ModuleDigitalActivity;
use App\Models\ModuleEnergy;
use App\Models\ModuleHealth;
use App\Models\ModuleHobbies;
use App\Models\ModuleHygiene;
use App\Models\ModuleKids;
use App\Models\ModuleMeals;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModulePrimaryObligation;
use App\Models\ModuleReading;
use App\Models\ModuleSexualActivity;
use App\Models\ModuleShopping;
use App\Models\ModuleSleep;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleSocialEvents;
use App\Models\ModuleSubstancesHabits;
use App\Models\ModuleTravel;
use App\Models\ModuleWeather;
use App\Models\ModuleWeatherInfluence;
use App\Models\ModuleWork;
use App\Models\NetWorthSnapshot;
use App\Models\NutritionItem;
use App\Models\OwnerIntelligenceEvidence;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\RawEvidence;
use App\Models\SocialInteraction;
use App\Models\SourceRecord;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * End-to-end Backup, Restore, and Portable Encrypted/Decrypted Export/Import service.
 *
 * Supports:
 * 1. Portable decrypted JSON export/import (cross-APP_KEY portable).
 * 2. AES-256-GCM passphrase/key-encrypted journal archives (with explicit decrypt key).
 * 3. Full SQLite database snapshots with SHA-256 verification, automatic pre-restore
 *    safety backup, and automatic encrypted-column re-encryption when restoring from
 *    an instance with a different APP_KEY.
 */
final class JournalBackupService
{
    private const string ENCRYPTED_FORMAT = 'journalos-encrypted-backup-v1';

    private const string PORTABLE_FORMAT = 'journalos-portable-backup-v1';

    private const int PBKDF2_ITERATIONS = 100000;

    /**
     * Encrypted columns per table (Laravel 'encrypted' cast) used when migrating a raw SQLite DB
     * between instances that have different APP_KEY values.
     *
     * @var array<string, array<int, string>>
     */
    private const array ENCRYPTED_COLUMNS_BY_TABLE = [
        'users' => ['first_name', 'last_name', 'nickname', 'email', 'two_factor_secret', 'two_factor_recovery_codes'],
        'journals' => ['name', 'slug', 'local_llm_api_key', 'ai_provider_credentials'],
        'journal_entries' => ['notes'],
        'module_sleep' => ['bedtime', 'wake_up_time', 'sleep_duration_in_minutes', 'sleep_quality', 'awakenings', 'nap_minutes'],
        'module_work' => [
            'worked', 'work_mode', 'work_load', 'work_procrastinated',
            'work_sessions_count', 'focus_minutes', 'meetings_count', 'context_switches',
            'tasks_completed', 'tasks_postponed', 'deadlines_met', 'overtime_minutes',
            'interruptions_count', 'breaks_count', 'project_progress', 'work_travel',
        ],
        'module_travel' => ['has_traveled_today', 'travel_mode', 'travel_details'],
        'module_weather' => ['condition', 'temperature_range', 'precipitation', 'daylight'],
        'module_weather_influence' => ['mood_effect', 'energy_effect', 'plans_influence', 'outside_time'],
        'module_shopping' => ['has_shopped_today', 'shopping_type', 'shopping_intent', 'shopping_context', 'shopping_for'],
        'module_meals' => [
            'meal_presence', 'meal_type', 'social_context', 'has_notes', 'notes',
            'water_intake_ml', 'supplements', 'total_calories', 'protein_g',
            'carbs_g', 'fats_g', 'fiber_g', 'measurement_kind',
        ],
        'module_kids' => ['had_kids_today'],
        'module_day_type' => ['day_type'],
        'module_primary_obligation' => ['primary_obligation'],
        'module_physical_activity' => ['has_done_physical_activity', 'activity_type', 'activity_types', 'activity_intensity', 'duration_minutes'],
        'module_sexual_activity' => ['had_sexual_activity', 'sexual_activity_type'],
        'module_health' => ['health', 'subjective_fatigue', 'pain_discomfort', 'reported_symptoms', 'illness_event'],
        'module_hygiene' => ['showered', 'brushed_teeth', 'skincare'],
        'module_mood' => ['mood'],
        'module_reading' => ['did_read_today', 'reading_amount', 'mental_state', 'reading_feel', 'want_continue', 'reading_limit'],
        'module_energy' => ['energy'],
        'module_cognitive_load' => ['cognitive_load', 'primary_source', 'load_quality', 'is_proxy_estimate', 'proxy_basis'],
        'module_social_density' => ['social_density'],
        'module_social_events' => ['event_type', 'tone', 'duration'],
        'module_hobbies' => ['did_hobbies', 'hobby_types', 'duration_minutes', 'enjoyment'],
        'module_substances_habits' => ['alcohol', 'caffeine_cups', 'nicotine', 'medications_supplements', 'drugs'],
        'journal_connectors' => ['config', 'webhook_secret'],
        'journal_day_syntheses' => [
            'proposed_notes',
            'proposed_modules',
            'proposed_events',
            'proposed_decisions',
            'proposed_media',
            'proposed_assertions',
        ],
    ];

    public static function currentAppKeyFingerprint(): string
    {
        $key = (string) config('app.key', '');

        return hash('sha256', $key);
    }

    /**
     * Export a journal into a portable decrypted JSON or AES-256-GCM encrypted backup archive.
     *
     * @return array{backup: JournalBackup, decrypt_key: string|null}
     */
    public function exportJournal(
        Journal $journal,
        User $user,
        bool $encrypt = false,
        ?string $passphrase = null,
        ?string $label = null,
    ): array {
        $payload = $this->buildPortablePayload($journal);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $decryptKey = null;
        $keyFingerprint = null;
        $cipher = null;
        $scope = JournalBackup::SCOPE_JOURNAL_PORTABLE;
        $ext = 'json';
        $fileBytes = $json;

        if ($encrypt) {
            $scope = JournalBackup::SCOPE_JOURNAL_ENCRYPTED;
            $cipher = 'aes-256-gcm';
            $ext = 'josenc.json';
            $secret = ($passphrase !== null && mb_trim($passphrase) !== '')
                ? mb_trim($passphrase)
                : 'joskey:' . base64_encode(random_bytes(32));
            $decryptKey = $secret;
            $keyFingerprint = hash('sha256', $secret);
            $fileBytes = $this->encryptPayload($json, $secret, $keyFingerprint);
        }

        $timestamp = now()->format('Ymd-His');
        $slugSafe = Str::slug($journal->name) ?: 'journal';
        $relativePath = sprintf('backups/journal-%d/%s-%s-%s.%s', $journal->id, $slugSafe, $scope, $timestamp, $ext);

        Storage::disk('local')->put($relativePath, $fileBytes);
        $checksum = hash('sha256', $fileBytes);
        $size = mb_strlen($fileBytes, '8bit');

        $backup = JournalBackup::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'scope' => $scope,
            'label' => ($label !== null && mb_trim($label) !== '')
                ? mb_trim($label)
                : sprintf('%s (%s)', $journal->name, $encrypt ? 'Encrypted Archive' : 'Portable JSON'),
            'disk' => 'local',
            'file_path' => $relativePath,
            'file_size_bytes' => $size,
            'sha256_checksum' => $checksum,
            'is_encrypted' => $encrypt,
            'encryption_cipher' => $cipher,
            'key_fingerprint' => $keyFingerprint,
            'manifest' => $payload['counts'],
        ]);

        LogUserAction::dispatch(
            user: $user,
            journal: $journal,
            action: 'journal_backup_created',
            description: sprintf('Created %s backup #%d (%d bytes)', $scope, $backup->id, $size),
        )->onQueue('low');

        return [
            'backup' => $backup,
            'decrypt_key' => $decryptKey,
        ];
    }

    /**
     * Import or restore a portable JSON or AES-256-GCM encrypted journal archive into a target journal.
     *
     * @return array{stats: array<string, int>, safety_backup_id: int|null}
     */
    public function importJournal(
        Journal $targetJournal,
        User $user,
        string $rawContents,
        ?string $decryptKey = null,
        bool $createSafetyBackup = true,
    ): array {
        $decoded = json_decode($rawContents, true);
        if (!is_array($decoded)) {
            throw ValidationException::withMessages([
                'backup_file' => 'Invalid backup file: expected valid JSON or encrypted JournalOS archive.',
            ]);
        }

        if (($decoded['format'] ?? null) === self::ENCRYPTED_FORMAT) {
            if ($decryptKey === null || mb_trim($decryptKey) === '') {
                throw ValidationException::withMessages([
                    'decrypt_key' => 'This archive is encrypted. Please provide the decrypt key or passphrase.',
                ]);
            }
            $plainJson = $this->decryptPayload($decoded, mb_trim($decryptKey));
            $decoded = json_decode($plainJson, true);
        }

        if (!is_array($decoded) || ($decoded['format'] ?? null) !== self::PORTABLE_FORMAT) {
            throw ValidationException::withMessages([
                'backup_file' => 'Unsupported backup format. Expected a JournalOS portable or encrypted archive.',
            ]);
        }

        $safetyBackupId = null;
        if ($createSafetyBackup && JournalEntry::query()->where('journal_id', $targetJournal->id)->exists()) {
            $safety = $this->exportJournal(
                journal: $targetJournal,
                user: $user,
                encrypt: false,
                label: sprintf('Auto pre-restore safety backup (%s)', now()->format('Y-m-d H:i')),
            );
            $safetyBackupId = $safety['backup']->id;
        }

        $stats = [
            'entries_restored' => 0,
            'events_restored' => 0,
            'goals_restored' => 0,
            'decisions_restored' => 0,
            'media_restored' => 0,
            'transactions_restored' => 0,
            'accounts_restored' => 0,
            'graph_edges_restored' => 0,
            'memories_restored' => 0,
            'source_records_restored' => 0,
            'assertions_restored' => 0,
            'entities_restored' => 0,
            'attachments_restored' => 0,
            'mobile_devices_restored' => 0,
            'mobile_evidence_restored' => 0,
            'raw_evidence_restored' => 0,
            'owner_intelligence_restored' => 0,
        ];

        DB::transaction(function () use ($targetJournal, $user, $decoded, &$stats): void {
            /** @var array<int, int> $sourceIdMap */
            $sourceIdMap = [];
            foreach ((array) ($decoded['source_records'] ?? []) as $sr) {
                if (!is_array($sr) || !is_string($sr['source_type'] ?? null) || !is_string($sr['source_identifier'] ?? null)) {
                    continue;
                }
                $record = SourceRecord::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'source_type' => $sr['source_type'],
                    'source_identifier' => $sr['source_identifier'],
                ], [
                    'source_timestamp' => $sr['source_timestamp'] ?? null,
                    'recorded_at' => $sr['recorded_at'] ?? now(),
                    'title' => $sr['title'] ?? null,
                    'excerpt' => $sr['excerpt'] ?? null,
                    'content_hash' => $sr['content_hash'] ?? null,
                    'metadata' => $sr['metadata'] ?? null,
                    'is_deleted' => (bool) ($sr['is_deleted'] ?? false),
                    'deleted_at' => $sr['deleted_at'] ?? null,
                ]);
                if (isset($sr['original_id']) && is_numeric($sr['original_id'])) {
                    $sourceIdMap[(int) $sr['original_id']] = $record->id;
                }
                $stats['source_records_restored']++;
            }

            foreach ((array) ($decoded['journal_entities'] ?? []) as $ent) {
                if (!is_array($ent) || !is_string($ent['canonical_name'] ?? null)) {
                    continue;
                }
                $normEntName = $ent['normalized_name'] ?? mb_strtolower(mb_trim($ent['canonical_name']));
                $matchedPerson = ($ent['entity_type'] ?? 'person') === 'person'
                    ? JournalPerson::query()->where('journal_id', $targetJournal->id)->where('normalized_name', $normEntName)->first()
                    : null;
                $entity = JournalEntity::query()->updateOrCreate([
                    'journal_id' => $targetJournal->id,
                    'entity_type' => $ent['entity_type'] ?? 'person',
                    'normalized_name' => $normEntName,
                ], [
                    'canonical_name' => $ent['canonical_name'],
                    'journal_person_id' => $matchedPerson?->id,
                    'description' => $ent['description'] ?? null,
                    'metadata' => $ent['metadata'] ?? null,
                ]);
                foreach ((array) ($ent['aliases'] ?? []) as $al) {
                    if (!is_array($al) || !is_string($al['alias'] ?? null)) {
                        continue;
                    }
                    JournalEntityAlias::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'entity_id' => $entity->id,
                        'normalized_alias' => $al['normalized_alias'] ?? mb_strtolower(mb_trim($al['alias'])),
                    ], [
                        'alias' => $al['alias'],
                        'source_type' => $al['source_type'] ?? null,
                        'external_identifier' => $al['external_identifier'] ?? null,
                        'is_active' => (bool) ($al['is_active'] ?? true),
                    ]);
                }
                $stats['entities_restored']++;
            }
            /** @var array<int, array<string, mixed>> $entriesData */
            $entriesData = is_array($decoded['entries'] ?? null) ? $decoded['entries'] : [];
            foreach ($entriesData as $eData) {
                $year = (int) ($eData['year'] ?? 0);
                $month = (int) ($eData['month'] ?? 0);
                $day = (int) ($eData['day'] ?? 0);
                if ($year < 1900 || !checkdate($month, $day, $year)) {
                    continue;
                }

                $entry = JournalEntry::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'year' => $year,
                    'month' => $month,
                    'day' => $day,
                ], [
                    'has_content' => false,
                ]);

                if (is_string($eData['notes_html'] ?? null) && mb_trim($eData['notes_html']) !== '') {
                    $entry->richTextNotes()->updateOrCreate(
                        ['field' => 'notes'],
                        ['body' => $eData['notes_html']],
                    );
                }

                $modules = is_array($eData['modules'] ?? null) ? $eData['modules'] : [];
                $this->restoreEntryModules($entry, $modules);

                if (is_array($eData['people'] ?? null)) {
                    $personIds = [];
                    foreach ($eData['people'] as $pName) {
                        if (!is_string($pName) || mb_trim($pName) === '') {
                            continue;
                        }
                        $clean = mb_trim($pName);
                        $person = JournalPerson::query()->firstOrCreate([
                            'journal_id' => $targetJournal->id,
                            'slug' => Str::slug($clean) ?: md5($clean),
                        ], [
                            'name' => $clean,
                        ]);
                        $personIds[] = $person->id;
                    }
                    if ($personIds !== []) {
                        $entry->people()->syncWithoutDetaching($personIds);
                    }
                }

                if (is_array($eData['tags'] ?? null)) {
                    $tagIds = [];
                    foreach ($eData['tags'] as $tName) {
                        if (!is_string($tName) || mb_trim($tName) === '') {
                            continue;
                        }
                        $clean = mb_trim($tName);
                        $tag = JournalTag::query()->firstOrCreate([
                            'journal_id' => $targetJournal->id,
                            'slug' => Str::slug($clean) ?: md5($clean),
                        ], [
                            'name' => $clean,
                        ]);
                        $tagIds[] = $tag->id;
                    }
                    if ($tagIds !== []) {
                        $entry->tags()->syncWithoutDetaching($tagIds);
                    }
                }

                CheckPresenceOfContentInJournalEntry::syncNow($entry);
                $stats['entries_restored']++;
            }

            foreach ((array) ($decoded['life_events'] ?? []) as $ev) {
                if (!is_array($ev) || !is_string($ev['name'] ?? null)) {
                    continue;
                }
                $eventModel = LifeEvent::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'name' => $ev['name'],
                    'event_date' => $ev['event_date'] ?? null,
                    'event_type' => $ev['event_type'] ?? 'event',
                ], [
                    'description' => $ev['description'] ?? null,
                    'temporal_precision' => $ev['temporal_precision'] ?? 'day',
                    'status' => $ev['status'] ?? 'actual',
                    'inference_level' => $ev['inference_level'] ?? 'observed',
                    'verification_status' => $ev['verification_status'] ?? 'verified',
                    'confidence' => $ev['confidence'] ?? null,
                    'related_modules' => $ev['related_modules'] ?? null,
                ]);
                foreach ((array) ($ev['entities'] ?? []) as $evEnt) {
                    if (!is_array($evEnt) || !is_string($evEnt['canonical_name'] ?? null)) {
                        continue;
                    }
                    $entType = is_string($evEnt['entity_type'] ?? null) ? $evEnt['entity_type'] : 'person';
                    $normName = mb_strtolower(mb_trim($evEnt['canonical_name']));
                    $linkedEnt = JournalEntity::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'entity_type' => $entType,
                        'normalized_name' => $normName,
                    ], [
                        'canonical_name' => mb_trim($evEnt['canonical_name']),
                    ]);
                    $eventModel->entities()->syncWithoutDetaching([$linkedEnt->id => ['role' => $evEnt['role'] ?? 'participant']]);
                }
                $stats['events_restored']++;
            }

            foreach ((array) ($decoded['goals'] ?? []) as $g) {
                if (!is_array($g) || !is_string($g['title'] ?? null)) {
                    continue;
                }
                $goal = Goal::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'title' => $g['title'],
                ], [
                    'category' => $g['category'] ?? 'personal',
                    'description' => $g['description'] ?? null,
                    'start_date' => $g['start_date'] ?? null,
                    'target_date' => $g['target_date'] ?? null,
                    'status' => $g['status'] ?? 'active',
                    'target_value' => $g['target_value'] ?? null,
                    'current_value' => $g['current_value'] ?? null,
                    'unit' => $g['unit'] ?? null,
                    'linked_module' => $g['linked_module'] ?? null,
                ]);

                foreach ((array) ($g['milestones'] ?? []) as $ms) {
                    if (!is_array($ms) || !is_string($ms['title'] ?? null)) {
                        continue;
                    }
                    GoalMilestone::query()->firstOrCreate([
                        'goal_id' => $goal->id,
                        'title' => $ms['title'],
                    ], [
                        'target_date' => $ms['target_date'] ?? null,
                        'target_value' => $ms['target_value'] ?? null,
                        'completed_at' => $ms['completed_at'] ?? null,
                        'position' => (int) ($ms['position'] ?? 0),
                    ]);
                }
                $stats['goals_restored']++;
            }

            if (Schema::hasTable('decisions')) {
                foreach ((array) ($decoded['decisions'] ?? []) as $d) {
                    if (!is_array($d) || !is_string($d['title'] ?? null)) {
                        continue;
                    }
                    $dec = Decision::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'title' => $d['title'],
                        'decided_at' => $d['decided_at'] ?? now()->toDateString(),
                    ], [
                        'domain' => $d['domain'] ?? 'personal',
                        'status' => $d['status'] ?? 'decided',
                        'context' => $d['context'] ?? null,
                        'problem' => $d['problem'] ?? null,
                        'alternatives' => $d['alternatives'] ?? null,
                        'selected_option' => $d['selected_option'] ?? null,
                        'reasoning' => $d['reasoning'] ?? null,
                        'expected_outcomes' => $d['expected_outcomes'] ?? null,
                        'risks' => $d['risks'] ?? null,
                        'actual_outcomes' => $d['actual_outcomes'] ?? null,
                        'lessons_learned' => $d['lessons_learned'] ?? null,
                        'outcome_alignment' => $d['outcome_alignment'] ?? null,
                        'related_people' => $d['related_people'] ?? null,
                        'related_project' => $d['related_project'] ?? null,
                        'review_intervals_days' => $d['review_intervals_days'] ?? [30, 90, 180],
                        'next_review_date' => $d['next_review_date'] ?? null,
                    ]);
                    foreach ((array) ($d['reviews'] ?? []) as $rev) {
                        if (!is_array($rev)) {
                            continue;
                        }
                        DecisionReview::query()->firstOrCreate([
                            'decision_id' => $dec->id,
                            'journal_id' => $targetJournal->id,
                            'scheduled_for' => $rev['scheduled_for'] ?? null,
                            'interval_days' => $rev['interval_days'] ?? null,
                        ], [
                            'reviewed_at' => $rev['reviewed_at'] ?? null,
                            'status' => $rev['status'] ?? 'pending',
                            'actual_outcome' => $rev['actual_outcome'] ?? null,
                            'expectation_comparison' => $rev['expectation_comparison'] ?? null,
                            'outcome_score' => $rev['outcome_score'] ?? null,
                            'lessons_learned' => $rev['lessons_learned'] ?? null,
                            'would_decide_again' => $rev['would_decide_again'] ?? null,
                        ]);
                    }
                    $stats['decisions_restored']++;
                }
            }

            if (Schema::hasTable('media_items')) {
                foreach ((array) ($decoded['media_items'] ?? []) as $m) {
                    if (!is_array($m) || !is_string($m['title'] ?? null)) {
                        continue;
                    }
                    MediaItem::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'media_type' => $m['media_type'] ?? 'movie',
                        'title' => $m['title'],
                        'consumed_at' => $m['consumed_at'] ?? null,
                    ], [
                        'creator' => $m['creator'] ?? null,
                        'completion_status' => $m['completion_status'] ?? 'completed',
                        'rating' => $m['rating'] ?? null,
                        'notes' => $m['notes'] ?? null,
                        'topics' => $m['topics'] ?? null,
                        'interests' => $m['interests'] ?? null,
                        'related_people' => $m['related_people'] ?? null,
                    ]);
                    $stats['media_restored']++;
                }
            }

            foreach ((array) ($decoded['financial_transactions'] ?? []) as $tx) {
                if (!is_array($tx) || !isset($tx['amount'])) {
                    continue;
                }
                FinancialTransaction::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'transaction_type' => $tx['transaction_type'] ?? 'expense',
                    'amount' => $tx['amount'],
                    'transacted_at' => $tx['transacted_at'] ?? null,
                    'merchant' => $tx['merchant'] ?? null,
                ], [
                    'currency' => $tx['currency'] ?? 'EUR',
                    'category' => $tx['category'] ?? null,
                    'payment_method' => $tx['payment_method'] ?? null,
                    'is_recurring' => (bool) ($tx['is_recurring'] ?? false),
                    'is_subscription' => (bool) ($tx['is_subscription'] ?? false),
                    'transaction_status' => $tx['transaction_status'] ?? 'verified',
                    'description' => $tx['description'] ?? null,
                ]);
                $stats['transactions_restored']++;
            }

            if (Schema::hasTable('financial_accounts')) {
                foreach ((array) ($decoded['financial_accounts'] ?? []) as $acc) {
                    if (!is_array($acc) || !is_string($acc['name'] ?? null)) {
                        continue;
                    }
                    FinancialAccount::query()->updateOrCreate([
                        'journal_id' => $targetJournal->id,
                        'name' => $acc['name'],
                    ], [
                        'account_type' => $acc['account_type'] ?? 'checking',
                        'is_liability' => (bool) ($acc['is_liability'] ?? false),
                        'currency' => $acc['currency'] ?? 'EUR',
                        'current_balance' => $acc['current_balance'] ?? 0,
                        'institution' => $acc['institution'] ?? null,
                        'notes' => $acc['notes'] ?? null,
                        'is_active' => (bool) ($acc['is_active'] ?? true),
                    ]);
                    $stats['accounts_restored']++;
                }
            }

            if (Schema::hasTable('knowledge_graph_edges')) {
                foreach ((array) ($decoded['knowledge_graph_edges'] ?? []) as $edge) {
                    if (!is_array($edge) || !is_string($edge['relation_type'] ?? null)) {
                        continue;
                    }
                    KnowledgeGraphEdge::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'source_node_type' => $edge['source_node_type'] ?? 'entity',
                        'source_node_id' => (int) ($edge['source_node_id'] ?? 0),
                        'relation_type' => $edge['relation_type'],
                        'target_node_type' => $edge['target_node_type'] ?? 'entity',
                        'target_node_id' => (int) ($edge['target_node_id'] ?? 0),
                    ], [
                        'source_label' => $edge['source_label'] ?? 'Unknown',
                        'target_label' => $edge['target_label'] ?? 'Unknown',
                        'weight' => (float) ($edge['weight'] ?? 1.0),
                        'valid_from' => $edge['valid_from'] ?? null,
                        'valid_until' => $edge['valid_until'] ?? null,
                        'inference_level' => $edge['inference_level'] ?? 'observed',
                        'verification_status' => $edge['verification_status'] ?? 'verified',
                        'confidence' => $edge['confidence'] ?? null,
                        'source_record_id' => isset($edge['source_record_id']) && is_numeric($edge['source_record_id']) ? ($sourceIdMap[(int) $edge['source_record_id']] ?? null) : null,
                        'metadata' => is_array($edge['metadata'] ?? null) ? $edge['metadata'] : null,
                    ]);
                    $stats['graph_edges_restored']++;
                }
            }

            if (Schema::hasTable('ai_memory_items')) {
                foreach ((array) ($decoded['ai_memory_items'] ?? []) as $mem) {
                    if (!is_array($mem) || !is_string($mem['title'] ?? null)) {
                        continue;
                    }
                    AiMemoryItem::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'title' => $mem['title'],
                        'memory_type' => $mem['memory_type'] ?? 'fact',
                    ], [
                        'domain' => $mem['domain'] ?? 'general',
                        'content' => (string) ($mem['content'] ?? ''),
                        'entities' => $mem['entities'] ?? null,
                        'keywords' => $mem['keywords'] ?? null,
                        'token_weights' => $mem['token_weights'] ?? null,
                        'occurred_at' => $mem['occurred_at'] ?? null,
                        'inference_level' => $mem['inference_level'] ?? 'observed',
                        'verification_status' => $mem['verification_status'] ?? 'verified',
                        'confidence' => $mem['confidence'] ?? null,
                    ]);
                    $stats['memories_restored']++;
                }
            }

            foreach ((array) ($decoded['data_assertions'] ?? []) as $da) {
                if (!is_array($da) || !is_string($da['attribute_key'] ?? null)) {
                    continue;
                }
                $assertion = DataAssertion::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'domain' => $da['domain'] ?? 'general',
                    'attribute_key' => $da['attribute_key'],
                    'observed_at' => $da['observed_at'] ?? null,
                ], [
                    'assertion_kind' => $da['assertion_kind'] ?? 'fact',
                    'value_json' => $da['value_json'] ?? null,
                    'value_text' => $da['value_text'] ?? null,
                    'unit' => $da['unit'] ?? null,
                    'missing_state' => $da['missing_state'] ?? 'true',
                    'inference_level' => $da['inference_level'] ?? 'observed',
                    'verification_status' => $da['verification_status'] ?? 'unverified',
                    'confidence' => $da['confidence'] ?? null,
                    'extraction_method' => $da['extraction_method'] ?? null,
                    'valid_from' => $da['valid_from'] ?? null,
                    'valid_to' => $da['valid_to'] ?? null,
                    'extracted_at' => $da['extracted_at'] ?? null,
                    'recorded_at' => $da['recorded_at'] ?? now(),
                    'conflict_group_key' => $da['conflict_group_key'] ?? null,
                ]);
                foreach ((array) ($da['evidence'] ?? []) as $evRow) {
                    if (!is_array($evRow)) {
                        continue;
                    }
                    $origSrId = isset($evRow['source_record_original_id']) ? (int) $evRow['source_record_original_id'] : 0;
                    $mappedSrId = $sourceIdMap[$origSrId] ?? null;
                    if ($mappedSrId !== null) {
                        AssertionEvidence::query()->firstOrCreate([
                            'assertion_id' => $assertion->id,
                            'source_record_id' => $mappedSrId,
                        ], [
                            'evidence_excerpt' => $evRow['evidence_excerpt'] ?? null,
                            'evidence_location' => $evRow['evidence_location'] ?? null,
                            'relevance_score' => $evRow['relevance_score'] ?? null,
                        ]);
                    }
                }
                $stats['assertions_restored']++;
            }

            foreach ((array) ($decoded['journal_attachments'] ?? []) as $att) {
                if (!is_array($att) || !is_string($att['original_filename'] ?? null)) {
                    continue;
                }
                $origSrId = isset($att['source_record_original_id']) ? (int) $att['source_record_original_id'] : 0;
                $mappedSrId = $sourceIdMap[$origSrId] ?? null;
                $storagePath = is_string($att['storage_path'] ?? null)
                    ? $att['storage_path']
                    : sprintf('attachments/journal-%d/restored-%s-%s', $targetJournal->id, Str::random(8), basename($att['original_filename']));

                if (is_string($att['embedded_base64'] ?? null) && $att['embedded_base64'] !== '') {
                    $binary = base64_decode($att['embedded_base64'], true);
                    if (is_string($binary)) {
                        Storage::disk('local')->put($storagePath, $binary);
                    }
                }

                JournalAttachment::query()->firstOrCreate([
                    'journal_id' => $targetJournal->id,
                    'original_filename' => $att['original_filename'],
                    'sha256' => $att['sha256'] ?? null,
                ], [
                    'source_record_id' => $mappedSrId,
                    'disk' => 'local',
                    'storage_path' => $storagePath,
                    'mime_type' => $att['mime_type'] ?? 'application/octet-stream',
                    'size_bytes' => (int) ($att['size_bytes'] ?? 0),
                    'caption' => $att['caption'] ?? null,
                    'taken_at' => $att['taken_at'] ?? null,
                    'source_reference' => $att['source_reference'] ?? null,
                    'metadata' => $att['metadata'] ?? null,
                ]);
                $stats['attachments_restored']++;
            }

            /** @var array<string, int> $deviceUidMap */
            $deviceUidMap = [];
            if (Schema::hasTable('mobile_devices')) {
                foreach ((array) ($decoded['mobile_devices'] ?? []) as $md) {
                    if (!is_array($md) || !is_string($md['device_uid'] ?? null)) {
                        continue;
                    }
                    $device = MobileDevice::query()->updateOrCreate([
                        'journal_id' => $targetJournal->id,
                        'device_uid' => $md['device_uid'],
                    ], [
                        'user_id' => $user->id,
                        'name' => $md['name'] ?? 'Restored Android Device',
                        'platform' => $md['platform'] ?? 'android',
                        'os_version' => $md['os_version'] ?? null,
                        'app_version' => $md['app_version'] ?? null,
                        'status' => $md['status'] ?? MobileDevice::STATUS_ACTIVE,
                        'granted_capabilities' => $md['granted_capabilities'] ?? null,
                        'configured_collectors' => $md['configured_collectors'] ?? null,
                        'sync_config' => $md['sync_config'] ?? null,
                        'ai_processing_consent' => (bool) ($md['ai_processing_consent'] ?? true),
                        'retention_days' => $md['retention_days'] ?? null,
                        'registered_at' => $md['registered_at'] ?? now(),
                        'last_synced_at' => $md['last_synced_at'] ?? null,
                    ]);
                    $deviceUidMap[$md['device_uid']] = $device->id;
                    $stats['mobile_devices_restored']++;
                }
            }

            if (Schema::hasTable('mobile_evidence_items')) {
                foreach ((array) ($decoded['mobile_evidence_items'] ?? []) as $mei) {
                    if (!is_array($mei) || !is_string($mei['event_id'] ?? null)) {
                        continue;
                    }
                    $origSrId = isset($mei['source_record_original_id']) ? (int) $mei['source_record_original_id'] : 0;
                    $mappedSrId = $sourceIdMap[$origSrId] ?? null;
                    $devUid = is_string($mei['device_uid'] ?? null) ? $mei['device_uid'] : '';
                    $mappedDevId = $deviceUidMap[$devUid] ?? null;

                    MobileEvidenceItem::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'event_id' => $mei['event_id'],
                    ], [
                        'mobile_device_id' => $mappedDevId,
                        'source_record_id' => $mappedSrId,
                        'schema_version' => $mei['schema_version'] ?? '1.0',
                        'collector_id' => $mei['collector_id'] ?? 'generic',
                        'source_type' => $mei['source_type'] ?? 'mobile',
                        'source_id' => $mei['source_id'] ?? null,
                        'acquisition_method' => $mei['acquisition_method'] ?? 'official_api',
                        'completeness_level' => $mei['completeness_level'] ?? 'complete',
                        'source_timestamp' => $mei['source_timestamp'] ?? null,
                        'occurred_at' => $mei['occurred_at'] ?? null,
                        'recorded_at' => $mei['recorded_at'] ?? null,
                        'extracted_at' => $mei['extracted_at'] ?? null,
                        'received_at' => $mei['received_at'] ?? now(),
                        'processed_at' => $mei['processed_at'] ?? null,
                        'timezone' => $mei['timezone'] ?? null,
                        'payload' => is_array($mei['payload'] ?? null) ? $mei['payload'] : [],
                        'metadata' => is_array($mei['metadata'] ?? null) ? $mei['metadata'] : null,
                        'confidence' => $mei['confidence'] ?? null,
                        'extraction_method' => $mei['extraction_method'] ?? null,
                        'evidence_reference' => $mei['evidence_reference'] ?? null,
                        'inference_level' => $mei['inference_level'] ?? 'observed',
                        'verification_status' => $mei['verification_status'] ?? 'unverified',
                        'content_hash' => $mei['content_hash'] ?? null,
                        'attachments' => $mei['attachments'] ?? null,
                        'relationships' => $mei['relationships'] ?? null,
                        'processing_status' => $mei['processing_status'] ?? 'processed',
                    ]);
                    $stats['mobile_evidence_restored']++;
                }
            }

            if (Schema::hasTable('mobile_sync_checkpoints')) {
                foreach ((array) ($decoded['mobile_sync_checkpoints'] ?? []) as $cp) {
                    if (!is_array($cp) || !is_string($cp['device_uid'] ?? null) || !is_string($cp['collector_id'] ?? null)) {
                        continue;
                    }
                    $mappedDevId = $deviceUidMap[$cp['device_uid']] ?? null;
                    if ($mappedDevId === null) {
                        continue;
                    }
                    MobileSyncCheckpoint::query()->updateOrCreate([
                        'mobile_device_id' => $mappedDevId,
                        'collector_id' => $cp['collector_id'],
                    ], [
                        'journal_id' => $targetJournal->id,
                        'cursor_token' => $cp['cursor_token'] ?? null,
                        'last_event_id' => $cp['last_event_id'] ?? null,
                        'last_occurred_at' => $cp['last_occurred_at'] ?? null,
                        'last_synced_at' => $cp['last_synced_at'] ?? now(),
                        'records_synced_total' => (int) ($cp['records_synced_total'] ?? 0),
                        'metadata' => $cp['metadata'] ?? null,
                    ]);
                }
            }

            if (Schema::hasTable('raw_evidence')) {
                foreach ((array) ($decoded['raw_evidence'] ?? []) as $re) {
                    if (!is_array($re) || !is_string($re['sha256'] ?? null) || !is_string($re['entry_date'] ?? null) || !is_string($re['raw_excerpt_or_transcript'] ?? null)) {
                        continue;
                    }
                    $parts = explode('-', $re['entry_date']);
                    $linkedEntry = count($parts) === 3
                        ? JournalEntry::query()
                            ->where('journal_id', $targetJournal->id)
                            ->where('year', (int) $parts[0])
                            ->where('month', (int) $parts[1])
                            ->where('day', (int) $parts[2])
                            ->first()
                        : null;
                    RawEvidence::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'sha256' => $re['sha256'],
                    ], [
                        'journal_entry_id' => $linkedEntry?->id,
                        'entry_date' => $re['entry_date'],
                        'source_type' => $re['source_type'] ?? 'other',
                        'source_identifier' => $re['source_identifier'] ?? 'imported',
                        'raw_excerpt_or_transcript' => $re['raw_excerpt_or_transcript'],
                        'metadata_json' => is_array($re['metadata_json'] ?? null) ? $re['metadata_json'] : null,
                    ]);
                    $stats['raw_evidence_restored']++;
                }
            }

            if (Schema::hasTable('owner_intelligence_items')) {
                foreach ((array) ($decoded['owner_intelligence_items'] ?? []) as $oi) {
                    if (!is_array($oi) || !is_string($oi['domain_key'] ?? null) || !is_string($oi['attribute_key'] ?? null)) {
                        continue;
                    }
                    $oiItem = OwnerIntelligenceItem::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'domain_key' => $oi['domain_key'],
                        'attribute_key' => $oi['attribute_key'],
                        'version' => (int) ($oi['version'] ?? 1),
                    ], [
                        'user_id' => $user->id,
                        'category' => $oi['category'] ?? 'general',
                        'title' => $oi['title'] ?? $oi['attribute_key'],
                        'summary' => $oi['summary'] ?? null,
                        'structured_value' => is_array($oi['structured_value'] ?? null) ? $oi['structured_value'] : null,
                        'classification' => $oi['classification'] ?? 'inferred',
                        'missing_state' => $oi['missing_state'] ?? 'true',
                        'confidence' => $oi['confidence'] ?? null,
                        'verification_status' => $oi['verification_status'] ?? 'unverified',
                        'sensitivity' => $oi['sensitivity'] ?? 'personal',
                        'sample_size' => (int) ($oi['sample_size'] ?? 0),
                        'is_current' => (bool) ($oi['is_current'] ?? true),
                        'is_hidden' => (bool) ($oi['is_hidden'] ?? false),
                        'change_reason' => $oi['change_reason'] ?? null,
                        'first_observed_at' => $oi['first_observed_at'] ?? null,
                        'last_observed_at' => $oi['last_observed_at'] ?? null,
                        'valid_from' => $oi['valid_from'] ?? null,
                        'valid_until' => $oi['valid_until'] ?? null,
                        'analytics_ref' => $oi['analytics_ref'] ?? null,
                    ]);
                    foreach ((array) ($oi['evidence'] ?? []) as $evRow) {
                        if (!is_array($evRow)) {
                            continue;
                        }
                        OwnerIntelligenceEvidence::query()->firstOrCreate([
                            'journal_id' => $targetJournal->id,
                            'item_id' => $oiItem->id,
                            'reference_type' => $evRow['reference_type'] ?? 'journal_entry',
                            'reference_date' => $evRow['reference_date'] ?? null,
                            'source_label' => $evRow['source_label'] ?? null,
                        ], [
                            'stance' => $evRow['stance'] ?? 'supporting',
                            'excerpt' => $evRow['excerpt'] ?? null,
                            'reference_url' => $evRow['reference_url'] ?? null,
                            'metadata' => is_array($evRow['metadata'] ?? null) ? $evRow['metadata'] : null,
                        ]);
                    }
                    $stats['owner_intelligence_restored']++;
                }

                foreach ((array) ($decoded['owner_intelligence_reports'] ?? []) as $rep) {
                    if (!is_array($rep) || !is_string($rep['report_type'] ?? null)) {
                        continue;
                    }
                    OwnerIntelligenceReport::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'report_type' => $rep['report_type'],
                        'version' => (int) ($rep['version'] ?? 1),
                    ], [
                        'user_id' => $user->id,
                        'title' => $rep['title'] ?? 'The Mirror',
                        'period_from' => $rep['period_from'] ?? null,
                        'period_to' => $rep['period_to'] ?? null,
                        'generation_mode' => $rep['generation_mode'] ?? 'deterministic',
                        'model_identifier' => $rep['model_identifier'] ?? null,
                        'sections' => is_array($rep['sections'] ?? null) ? $rep['sections'] : [],
                        'evidence_references' => is_array($rep['evidence_references'] ?? null) ? $rep['evidence_references'] : [],
                        'narrative_summary' => $rep['narrative_summary'] ?? null,
                        'metadata' => is_array($rep['metadata'] ?? null) ? $rep['metadata'] : null,
                        'generated_at' => $rep['generated_at'] ?? now(),
                    ]);
                }

                foreach ((array) ($decoded['owner_intelligence_snapshots'] ?? []) as $sn) {
                    if (!is_array($sn) || !is_string($sn['snapshot_type'] ?? null)) {
                        continue;
                    }
                    OwnerIntelligenceSnapshot::query()->firstOrCreate([
                        'journal_id' => $targetJournal->id,
                        'snapshot_type' => $sn['snapshot_type'],
                        'version' => (int) ($sn['version'] ?? 1),
                    ], [
                        'user_id' => $user->id,
                        'period_label' => $sn['period_label'] ?? null,
                        'period_from' => $sn['period_from'] ?? null,
                        'period_to' => $sn['period_to'] ?? null,
                        'overall_coverage_pct' => (float) ($sn['overall_coverage_pct'] ?? 0.0),
                        'domain_summaries' => is_array($sn['domain_summaries'] ?? null) ? $sn['domain_summaries'] : [],
                        'key_characteristics' => is_array($sn['key_characteristics'] ?? null) ? $sn['key_characteristics'] : [],
                        'recurring_patterns' => is_array($sn['recurring_patterns'] ?? null) ? $sn['recurring_patterns'] : [],
                        'strengths' => is_array($sn['strengths'] ?? null) ? $sn['strengths'] : [],
                        'vulnerabilities' => is_array($sn['vulnerabilities'] ?? null) ? $sn['vulnerabilities'] : [],
                        'behavioral_tendencies' => is_array($sn['behavioral_tendencies'] ?? null) ? $sn['behavioral_tendencies'] : [],
                        'important_changes' => is_array($sn['important_changes'] ?? null) ? $sn['important_changes'] : [],
                    ]);
                }
            }
        });

        LogUserAction::dispatch(
            user: $user,
            journal: $targetJournal,
            action: 'journal_backup_restored',
            description: sprintf('Imported/restored portable backup into "%s" (%d entries)', $targetJournal->name, $stats['entries_restored']),
        )->onQueue('low');

        return [
            'stats' => $stats,
            'safety_backup_id' => $safetyBackupId,
        ];
    }

    /**
     * Create an atomic full SQLite database snapshot with SHA-256 checksum & APP_KEY fingerprint.
     */
    public function createSqliteDatabaseBackup(User $user, ?Journal $journal = null, ?string $label = null): JournalBackup
    {
        $driver = DB::connection()->getDriverName();
        $dbPath = (string) config('database.connections.' . config('database.default') . '.database', '');

        if ($driver !== 'sqlite' || $dbPath === '' || $dbPath === ':memory:' || !is_file($dbPath)) {
            throw ValidationException::withMessages([
                'database' => 'Full SQLite snapshot backup requires a file-backed SQLite database. Use Portable Journal Backup instead.',
            ]);
        }

        $timestamp = now()->format('Ymd-His');
        $relativePath = sprintf('backups/database/journalos-db-%s.sqlite', $timestamp);
        $disk = Storage::disk('local');
        $disk->makeDirectory('backups/database');
        $destFullPath = $disk->path($relativePath);

        if (is_file($destFullPath)) {
            @unlink($destFullPath);
        }

        try {
            $escaped = str_replace("'", "''", $destFullPath);
            DB::statement("VACUUM INTO '{$escaped}'");
        } catch (Throwable) {
            if (!@copy($dbPath, $destFullPath)) {
                throw new RuntimeException('Failed to snapshot SQLite database.');
            }
        }

        $checksum = hash_file('sha256', $destFullPath) ?: '';
        $size = filesize($destFullPath) ?: 0;

        $manifest = [
            'driver' => 'sqlite',
            'journals_count' => Journal::query()->count(),
            'entries_count' => JournalEntry::query()->count(),
            'requires_app_key_match' => true,
            'app_cipher' => (string) config('app.cipher', 'AES-256-CBC'),
        ];

        return JournalBackup::query()->create([
            'journal_id' => $journal?->id,
            'user_id' => $user->id,
            'scope' => JournalBackup::SCOPE_DATABASE_SQLITE,
            'label' => ($label !== null && mb_trim($label) !== '')
                ? mb_trim($label)
                : sprintf('SQLite Full DB Snapshot (%s)', now()->format('Y-m-d H:i')),
            'disk' => 'local',
            'file_path' => $relativePath,
            'file_size_bytes' => $size,
            'sha256_checksum' => $checksum,
            'is_encrypted' => true,
            'encryption_cipher' => (string) config('app.cipher', 'AES-256-CBC'),
            'key_fingerprint' => self::currentAppKeyFingerprint(),
            'manifest' => $manifest,
        ]);
    }

    /**
     * Restore a full SQLite database file, optionally re-encrypting columns from a source APP_KEY
     * to the current instance APP_KEY before atomically replacing the active SQLite file.
     *
     * @return array{safety_backup: JournalBackup|null, reencrypted_rows: int, tables_reencrypted: int}
     */
    public function restoreSqliteDatabase(
        User $user,
        string $sourceFilePath,
        ?string $sourceAppKey = null,
        ?Journal $journal = null,
    ): array {
        $driver = DB::connection()->getDriverName();
        $dbPath = (string) config('database.connections.' . config('database.default') . '.database', '');

        if ($driver !== 'sqlite' || $dbPath === '' || $dbPath === ':memory:' || !is_file($dbPath)) {
            throw ValidationException::withMessages([
                'database' => 'Full SQLite restore requires a file-backed SQLite database.',
            ]);
        }

        if (!is_file($sourceFilePath) || filesize($sourceFilePath) < 100) {
            throw ValidationException::withMessages([
                'backup_file' => 'Uploaded file is not a valid SQLite database.',
            ]);
        }

        $header = file_get_contents($sourceFilePath, false, null, 0, 16);
        if ($header !== "SQLite format 3\0") {
            throw ValidationException::withMessages([
                'backup_file' => 'File signature does not match SQLite format 3.',
            ]);
        }

        $stagingPath = sys_get_temp_dir() . '/journalos-restore-' . Str::uuid()->toString() . '.sqlite';
        if (!copy($sourceFilePath, $stagingPath)) {
            throw new RuntimeException('Unable to stage SQLite database for verification.');
        }

        try {
            $pdo = new PDO('sqlite:' . $stagingPath);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
            if (mb_strtolower($integrity) !== 'ok') {
                throw ValidationException::withMessages([
                    'backup_file' => 'SQLite integrity check failed: ' . $integrity,
                ]);
            }

            $hasJournalsTable = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='journals'")->fetchColumn();
            if ($hasJournalsTable === false) {
                throw ValidationException::withMessages([
                    'backup_file' => 'SQLite file does not look like a JournalOS database (missing journals table).',
                ]);
            }

            $reencryptedRows = 0;
            $tablesReencrypted = 0;

            $cleanSourceKey = $sourceAppKey !== null ? mb_trim($sourceAppKey) : '';
            $currentKey = (string) config('app.key', '');
            if ($cleanSourceKey !== '' && $cleanSourceKey !== $currentKey) {
                $reenc = $this->reencryptSqliteDatabase($pdo, $cleanSourceKey, $currentKey);
                $reencryptedRows = $reenc['rows'];
                $tablesReencrypted = $reenc['tables'];
            }

            $pdo = null;

            // Always take an automatic safety backup of the current live DB before overwriting!
            $safetyBackup = $this->createSqliteDatabaseBackup(
                user: $user,
                journal: $journal,
                label: sprintf('Auto pre-restore SQLite safety backup (%s)', now()->format('Y-m-d H:i')),
            );

            DB::disconnect();

            foreach ([$dbPath . '-wal', $dbPath . '-shm'] as $walFile) {
                if (is_file($walFile)) {
                    @unlink($walFile);
                }
            }

            if (!copy($stagingPath, $dbPath)) {
                throw new RuntimeException('Failed to swap restored SQLite file into active database path.');
            }

            DB::purge();
            DB::reconnect();

            return [
                'safety_backup' => $safetyBackup,
                'reencrypted_rows' => $reencryptedRows,
                'tables_reencrypted' => $tablesReencrypted,
            ];
        } finally {
            if (is_file($stagingPath)) {
                @unlink($stagingPath);
            }
        }
    }

    /**
     * Verify that a stored backup file still exists and matches its recorded SHA-256 checksum.
     *
     * @return array{exists: bool, checksum_valid: bool, key_matches_current_app_key: bool|null, size_bytes: int}
     */
    public function verifyBackup(JournalBackup $backup): array
    {
        $disk = Storage::disk($backup->disk);
        if (!$disk->exists($backup->file_path)) {
            return [
                'exists' => false,
                'checksum_valid' => false,
                'key_matches_current_app_key' => null,
                'size_bytes' => 0,
            ];
        }

        $fullPath = $disk->path($backup->file_path);
        $actualHash = hash_file('sha256', $fullPath) ?: '';
        $size = filesize($fullPath) ?: 0;

        $keyMatches = null;
        if ($backup->scope === JournalBackup::SCOPE_DATABASE_SQLITE && $backup->key_fingerprint !== null) {
            $keyMatches = hash_equals($backup->key_fingerprint, self::currentAppKeyFingerprint());
        }

        return [
            'exists' => true,
            'checksum_valid' => hash_equals($backup->sha256_checksum, $actualHash),
            'key_matches_current_app_key' => $keyMatches,
            'size_bytes' => $size,
        ];
    }

    public function deleteBackup(JournalBackup $backup): void
    {
        $disk = Storage::disk($backup->disk);
        if ($disk->exists($backup->file_path)) {
            $disk->delete($backup->file_path);
        }

        $backup->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPortablePayload(Journal $journal): array
    {
        $exportedEntries = [];
        JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'richTextNotes',
                'people',
                'tags',
                'moduleSleep',
                'moduleWork',
                'moduleTravel',
                'moduleWeather',
                'moduleWeatherInfluence',
                'moduleShopping',
                'moduleMeals',
                'moduleKids',
                'moduleDayType',
                'modulePrimaryObligation',
                'modulePhysicalActivity',
                'moduleSexualActivity',
                'moduleHealth',
                'moduleHygiene',
                'moduleMood',
                'moduleReading',
                'moduleEnergy',
                'moduleCognitiveLoad',
                'moduleSocialDensity',
                'moduleSocialEvents',
                'moduleHobbies',
                'moduleSubstancesHabits',
                'moduleDigitalActivity',
            ])
            ->chunkById(300, function (EloquentCollection $chunk) use (&$exportedEntries): void {
                foreach ($chunk as $entry) {
                    /** @var JournalEntry $entry */
                    $rawNotes = $entry->richTextNotes?->getRawOriginal('body');
                    $exportedEntries[] = [
                        'year' => $entry->year,
                        'month' => $entry->month,
                        'day' => $entry->day,
                        'has_content' => $entry->has_content,
                        'notes_html' => is_string($rawNotes) ? $rawNotes : null,
                        'people' => $entry->people->pluck('name')->values()->all(),
                        'tags' => $entry->tags->pluck('name')->values()->all(),
                        'modules' => $this->serializeEntryModules($entry),
                    ];
                }
            });

        usort($exportedEntries, static fn(array $a, array $b): int => [$a['year'], $a['month'], $a['day']] <=> [$b['year'], $b['month'], $b['day']]);

        $lifeEvents = LifeEvent::query()->where('journal_id', $journal->id)->with('entities')->get()->map(static fn(LifeEvent $e): array => [
            'event_type' => $e->event_type,
            'name' => $e->name,
            'description' => $e->description,
            'event_date' => $e->event_date?->format('Y-m-d'),
            'temporal_precision' => $e->temporal_precision->value,
            'status' => $e->status->value,
            'inference_level' => $e->inference_level->value,
            'verification_status' => $e->verification_status->value,
            'confidence' => $e->confidence,
            'related_modules' => $e->related_modules,
            'entities' => $e->entities->map(static fn(JournalEntity $ent): array => [
                'entity_type' => $ent->entity_type->value,
                'canonical_name' => $ent->canonical_name,
            ])->all(),
        ])->all();

        $goals = Goal::query()->where('journal_id', $journal->id)->with(['milestones', 'progressLogs'])->get()->map(static fn(Goal $g): array => [
            'category' => $g->category,
            'title' => $g->title,
            'description' => $g->description,
            'start_date' => $g->start_date?->format('Y-m-d'),
            'target_date' => $g->target_date?->format('Y-m-d'),
            'status' => $g->status,
            'target_value' => $g->target_value,
            'current_value' => $g->current_value,
            'unit' => $g->unit,
            'linked_module' => $g->linked_module,
            'milestones' => $g->milestones->map(static fn(GoalMilestone $m): array => [
                'title' => $m->title,
                'target_date' => $m->target_date?->format('Y-m-d'),
                'target_value' => $m->target_value,
                'completed_at' => $m->completed_at?->toIso8601String(),
                'position' => $m->position,
            ])->all(),
            'progress_logs' => $g->progressLogs->map(static fn(GoalProgressLog $l): array => [
                'recorded_date' => $l->recorded_date->format('Y-m-d'),
                'value' => $l->value,
                'note' => $l->note,
            ])->all(),
        ])->all();

        $decisions = Schema::hasTable('decisions')
            ? Decision::query()->where('journal_id', $journal->id)->with('reviews')->get()->map(static fn(Decision $d): array => [
                'title' => $d->title,
                'decided_at' => $d->decided_at->format('Y-m-d'),
                'domain' => $d->domain,
                'status' => $d->status,
                'context' => $d->context,
                'problem' => $d->problem,
                'alternatives' => $d->alternatives,
                'selected_option' => $d->selected_option,
                'reasoning' => $d->reasoning,
                'expected_outcomes' => $d->expected_outcomes,
                'risks' => $d->risks,
                'actual_outcomes' => $d->actual_outcomes,
                'lessons_learned' => $d->lessons_learned,
                'outcome_alignment' => $d->outcome_alignment,
                'related_people' => $d->related_people,
                'related_project' => $d->related_project,
                'review_intervals_days' => $d->review_intervals_days,
                'next_review_date' => $d->next_review_date?->format('Y-m-d'),
                'reviews' => $d->reviews->map(static fn(DecisionReview $r): array => [
                    'interval_days' => $r->interval_days,
                    'scheduled_for' => $r->scheduled_for?->format('Y-m-d'),
                    'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                    'status' => $r->status,
                    'actual_outcome' => $r->actual_outcome,
                    'expectation_comparison' => $r->expectation_comparison,
                    'outcome_score' => $r->outcome_score,
                    'lessons_learned' => $r->lessons_learned,
                    'would_decide_again' => $r->would_decide_again,
                ])->all(),
            ])->all()
            : [];

        $mediaItems = Schema::hasTable('media_items')
            ? MediaItem::query()->where('journal_id', $journal->id)->get()->map(static fn(MediaItem $m): array => [
                'media_type' => $m->media_type,
                'title' => $m->title,
                'creator' => $m->creator,
                'consumed_at' => $m->consumed_at?->format('Y-m-d'),
                'completion_status' => $m->completion_status,
                'rating' => $m->rating,
                'notes' => $m->notes,
                'topics' => $m->topics,
                'interests' => $m->interests,
                'related_people' => $m->related_people,
            ])->all()
            : [];

        $transactions = FinancialTransaction::query()->where('journal_id', $journal->id)->get()->map(static fn(FinancialTransaction $t): array => [
            'transaction_type' => $t->transaction_type,
            'amount' => $t->amount,
            'currency' => $t->currency,
            'category' => $t->category,
            'merchant' => $t->merchant,
            'payment_method' => $t->payment_method,
            'is_recurring' => $t->is_recurring,
            'is_subscription' => $t->is_subscription,
            'transaction_status' => $t->transaction_status,
            'transacted_at' => $t->transacted_at?->toIso8601String(),
            'description' => $t->description,
        ])->all();

        $financialAccounts = Schema::hasTable('financial_accounts')
            ? FinancialAccount::query()->where('journal_id', $journal->id)->get()->map(static fn(FinancialAccount $a): array => [
                'name' => $a->name,
                'account_type' => $a->account_type,
                'is_liability' => $a->is_liability,
                'currency' => $a->currency,
                'current_balance' => $a->current_balance,
                'institution' => $a->institution,
                'notes' => $a->notes,
                'is_active' => $a->is_active,
            ])->all()
            : [];

        $netWorthSnapshots = Schema::hasTable('net_worth_snapshots')
            ? NetWorthSnapshot::query()->where('journal_id', $journal->id)->get()->toArray()
            : [];

        $graphEdges = Schema::hasTable('knowledge_graph_edges')
            ? KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->get()->toArray()
            : [];

        $memories = Schema::hasTable('ai_memory_items')
            ? AiMemoryItem::query()->where('journal_id', $journal->id)->get()->toArray()
            : [];

        $insights = Schema::hasTable('life_insights')
            ? LifeInsight::query()->where('journal_id', $journal->id)->get()->toArray()
            : [];

        $sourceRecords = SourceRecord::query()->where('journal_id', $journal->id)->get()->map(static fn(SourceRecord $sr): array => [
            'original_id' => $sr->id,
            'source_type' => $sr->source_type,
            'source_identifier' => $sr->source_identifier,
            'source_timestamp' => $sr->source_timestamp?->toIso8601String(),
            'recorded_at' => $sr->recorded_at?->toIso8601String(),
            'title' => $sr->title,
            'excerpt' => $sr->excerpt,
            'content_hash' => $sr->content_hash,
            'metadata' => $sr->metadata,
            'is_deleted' => $sr->is_deleted,
            'deleted_at' => $sr->deleted_at?->toIso8601String(),
        ])->all();

        $entities = JournalEntity::query()->where('journal_id', $journal->id)->with('aliases')->get()->map(static fn(JournalEntity $ent): array => [
            'entity_type' => $ent->entity_type->value,
            'canonical_name' => $ent->canonical_name,
            'normalized_name' => $ent->normalized_name,
            'description' => $ent->description,
            'metadata' => $ent->metadata,
            'aliases' => $ent->aliases->map(static fn(JournalEntityAlias $al): array => [
                'alias' => $al->alias,
                'normalized_alias' => $al->normalized_alias,
                'source_type' => $al->source_type,
                'external_identifier' => $al->external_identifier,
                'is_active' => $al->is_active,
            ])->all(),
        ])->all();

        $assertions = DataAssertion::query()->where('journal_id', $journal->id)->with('evidences')->get()->map(static fn(DataAssertion $da): array => [
            'assertion_kind' => $da->assertion_kind->value,
            'domain' => $da->domain,
            'attribute_key' => $da->attribute_key,
            'value_json' => $da->value_json,
            'value_text' => $da->value_text,
            'unit' => $da->unit,
            'missing_state' => $da->missing_state->value,
            'inference_level' => $da->inference_level->value,
            'verification_status' => $da->verification_status->value,
            'confidence' => $da->confidence,
            'extraction_method' => $da->extraction_method,
            'valid_from' => $da->valid_from?->toIso8601String(),
            'valid_to' => $da->valid_to?->toIso8601String(),
            'observed_at' => $da->observed_at?->toIso8601String(),
            'extracted_at' => $da->extracted_at?->toIso8601String(),
            'recorded_at' => $da->recorded_at?->toIso8601String(),
            'conflict_group_key' => $da->conflict_group_key,
            'evidence' => $da->evidences->map(static fn(AssertionEvidence $ev): array => [
                'source_record_original_id' => $ev->source_record_id,
                'evidence_excerpt' => $ev->evidence_excerpt,
                'evidence_location' => $ev->evidence_location,
                'relevance_score' => $ev->relevance_score,
            ])->all(),
        ])->all();

        $attachments = JournalAttachment::query()->where('journal_id', $journal->id)->get()->map(static function (JournalAttachment $att): array {
            $embeddedBase64 = null;
            if ($att->size_bytes <= 2097152 && Storage::disk($att->disk)->exists($att->storage_path)) {
                $bytes = Storage::disk($att->disk)->get($att->storage_path);
                if (is_string($bytes)) {
                    $embeddedBase64 = base64_encode($bytes);
                }
            }

            return [
                'source_record_original_id' => $att->source_record_id,
                'storage_path' => $att->storage_path,
                'original_filename' => $att->original_filename,
                'mime_type' => $att->mime_type,
                'size_bytes' => $att->size_bytes,
                'sha256' => $att->sha256,
                'caption' => $att->caption,
                'taken_at' => $att->taken_at?->toIso8601String(),
                'source_reference' => $att->source_reference,
                'metadata' => $att->metadata,
                'embedded_base64' => $embeddedBase64,
            ];
        })->all();

        $mobileDevices = Schema::hasTable('mobile_devices')
            ? MobileDevice::query()->where('journal_id', $journal->id)->get()->map(static fn(MobileDevice $d): array => [
                'device_uid' => $d->device_uid,
                'name' => $d->name,
                'platform' => $d->platform,
                'os_version' => $d->os_version,
                'app_version' => $d->app_version,
                'status' => $d->status,
                'granted_capabilities' => $d->granted_capabilities,
                'configured_collectors' => $d->configured_collectors,
                'sync_config' => $d->sync_config,
                'ai_processing_consent' => $d->ai_processing_consent,
                'retention_days' => $d->retention_days,
                'registered_at' => $d->registered_at->toIso8601String(),
                'last_synced_at' => $d->last_synced_at?->toIso8601String(),
            ])->all()
            : [];

        $mobileEvidence = Schema::hasTable('mobile_evidence_items')
            ? MobileEvidenceItem::query()->where('journal_id', $journal->id)->with('device')->get()->map(static fn(MobileEvidenceItem $m): array => [
                'event_id' => $m->event_id,
                'schema_version' => $m->schema_version,
                'device_uid' => $m->device?->device_uid,
                'source_record_original_id' => $m->source_record_id,
                'collector_id' => $m->collector_id,
                'source_type' => $m->source_type,
                'source_id' => $m->source_id,
                'acquisition_method' => $m->acquisition_method,
                'completeness_level' => $m->completeness_level,
                'source_timestamp' => $m->source_timestamp?->toIso8601String(),
                'occurred_at' => $m->occurred_at?->toIso8601String(),
                'recorded_at' => $m->recorded_at?->toIso8601String(),
                'extracted_at' => $m->extracted_at?->toIso8601String(),
                'received_at' => $m->received_at->toIso8601String(),
                'processed_at' => $m->processed_at?->toIso8601String(),
                'timezone' => $m->timezone,
                'payload' => $m->payload,
                'metadata' => $m->metadata,
                'confidence' => $m->confidence,
                'extraction_method' => $m->extraction_method,
                'evidence_reference' => $m->evidence_reference,
                'inference_level' => $m->inference_level,
                'verification_status' => $m->verification_status,
                'content_hash' => $m->content_hash,
                'attachments' => $m->attachments,
                'relationships' => $m->relationships,
                'processing_status' => $m->processing_status,
            ])->all()
            : [];

        $mobileCheckpoints = Schema::hasTable('mobile_sync_checkpoints')
            ? MobileSyncCheckpoint::query()->where('journal_id', $journal->id)->with('device')->get()->map(static fn(MobileSyncCheckpoint $c): array => [
                'device_uid' => $c->device?->device_uid,
                'collector_id' => $c->collector_id,
                'cursor_token' => $c->cursor_token,
                'last_event_id' => $c->last_event_id,
                'last_occurred_at' => $c->last_occurred_at?->toIso8601String(),
                'last_synced_at' => $c->last_synced_at->toIso8601String(),
                'records_synced_total' => $c->records_synced_total,
                'metadata' => $c->metadata,
            ])->all()
            : [];

        $rawEvidence = Schema::hasTable('raw_evidence')
            ? RawEvidence::query()->where('journal_id', $journal->id)->get()->map(static fn(RawEvidence $re): array => [
                'entry_date' => $re->entry_date->toDateString(),
                'source_type' => $re->source_type,
                'source_identifier' => $re->source_identifier,
                'sha256' => $re->sha256,
                'raw_excerpt_or_transcript' => $re->raw_excerpt_or_transcript,
                'metadata_json' => $re->metadata_json,
                'created_at' => $re->created_at?->toIso8601String(),
            ])->all()
            : [];

        $ownerIntelligenceItems = Schema::hasTable('owner_intelligence_items')
            ? OwnerIntelligenceItem::query()->where('journal_id', $journal->id)->with('evidence')->get()->map(static fn(OwnerIntelligenceItem $oi): array => [
                'domain_key' => $oi->domain_key,
                'category' => $oi->category,
                'attribute_key' => $oi->attribute_key,
                'title' => $oi->title,
                'summary' => $oi->summary,
                'structured_value' => $oi->structured_value,
                'classification' => $oi->classification,
                'missing_state' => $oi->missing_state,
                'confidence' => $oi->confidence,
                'verification_status' => $oi->verification_status,
                'sensitivity' => $oi->sensitivity,
                'sample_size' => $oi->sample_size,
                'is_current' => $oi->is_current,
                'is_hidden' => $oi->is_hidden,
                'version' => $oi->version,
                'change_reason' => $oi->change_reason,
                'first_observed_at' => $oi->first_observed_at?->toDateString(),
                'last_observed_at' => $oi->last_observed_at?->toDateString(),
                'valid_from' => $oi->valid_from?->toDateString(),
                'valid_until' => $oi->valid_until?->toDateString(),
                'analytics_ref' => $oi->analytics_ref,
                'evidence' => $oi->evidence->map(static fn(OwnerIntelligenceEvidence $ev): array => [
                    'stance' => $ev->stance,
                    'reference_type' => $ev->reference_type,
                    'reference_date' => $ev->reference_date?->toDateString(),
                    'source_label' => $ev->source_label,
                    'excerpt' => $ev->excerpt,
                    'reference_url' => $ev->reference_url,
                    'metadata' => $ev->metadata,
                ])->all(),
            ])->all()
            : [];

        $ownerIntelligenceReports = Schema::hasTable('owner_intelligence_reports')
            ? OwnerIntelligenceReport::query()->where('journal_id', $journal->id)->get()->toArray()
            : [];

        $ownerIntelligenceSnapshots = Schema::hasTable('owner_intelligence_snapshots')
            ? OwnerIntelligenceSnapshot::query()->where('journal_id', $journal->id)->get()->toArray()
            : [];

        return [
            'format' => self::PORTABLE_FORMAT,
            'exported_at' => now()->toIso8601String(),
            'journal' => [
                'name' => $journal->name,
                'can_edit_past' => $journal->can_edit_past,
            ],
            'counts' => [
                'entries' => count($exportedEntries),
                'life_events' => count($lifeEvents),
                'goals' => count($goals),
                'decisions' => count($decisions),
                'media_items' => count($mediaItems),
                'financial_transactions' => count($transactions),
                'financial_accounts' => count($financialAccounts),
                'knowledge_graph_edges' => count($graphEdges),
                'ai_memory_items' => count($memories),
                'life_insights' => count($insights),
                'source_records' => count($sourceRecords),
                'data_assertions' => count($assertions),
                'entities' => count($entities),
                'attachments' => count($attachments),
                'mobile_devices' => count($mobileDevices),
                'mobile_evidence_items' => count($mobileEvidence),
                'raw_evidence' => count($rawEvidence),
                'owner_intelligence_items' => count($ownerIntelligenceItems),
                'owner_intelligence_reports' => count($ownerIntelligenceReports),
                'health_metrics' => HealthMetric::query()->where('journal_id', $journal->id)->count(),
                'nutrition_items' => NutritionItem::query()->where('journal_id', $journal->id)->count(),
                'social_interactions' => SocialInteraction::query()->where('journal_id', $journal->id)->count(),
                'budgets' => FinancialBudget::query()->where('journal_id', $journal->id)->count(),
            ],
            'source_records' => $sourceRecords,
            'raw_evidence' => $rawEvidence,
            'journal_entities' => $entities,
            'data_assertions' => $assertions,
            'journal_attachments' => $attachments,
            'mobile_devices' => $mobileDevices,
            'mobile_evidence_items' => $mobileEvidence,
            'mobile_sync_checkpoints' => $mobileCheckpoints,
            'owner_intelligence_items' => $ownerIntelligenceItems,
            'owner_intelligence_reports' => $ownerIntelligenceReports,
            'owner_intelligence_snapshots' => $ownerIntelligenceSnapshots,
            'entries' => $exportedEntries,
            'life_events' => $lifeEvents,
            'goals' => $goals,
            'decisions' => $decisions,
            'media_items' => $mediaItems,
            'financial_transactions' => $transactions,
            'financial_accounts' => $financialAccounts,
            'net_worth_snapshots' => $netWorthSnapshots,
            'knowledge_graph_edges' => $graphEdges,
            'ai_memory_items' => $memories,
            'life_insights' => $insights,
        ];
    }

    /**
     * Dynamically serialize all non-null persisted attributes of every loaded module
     * without ever accessing unretrieved or non-existent columns under Model::shouldBeStrict().
     *
     * @return array<string, array<string, mixed>>
     */
    private function serializeEntryModules(JournalEntry $entry): array
    {
        $relations = [
            'sleep' => $entry->moduleSleep,
            'work' => $entry->moduleWork,
            'travel' => $entry->moduleTravel,
            'weather' => $entry->moduleWeather,
            'weather_influence' => $entry->moduleWeatherInfluence,
            'shopping' => $entry->moduleShopping,
            'meals' => $entry->moduleMeals,
            'kids' => $entry->moduleKids,
            'day_type' => $entry->moduleDayType,
            'primary_obligation' => $entry->modulePrimaryObligation,
            'physical_activity' => $entry->modulePhysicalActivity,
            'sexual_activity' => $entry->moduleSexualActivity,
            'health' => $entry->moduleHealth,
            'hygiene' => $entry->moduleHygiene,
            'mood' => $entry->moduleMood,
            'reading' => $entry->moduleReading,
            'energy' => $entry->moduleEnergy,
            'cognitive_load' => $entry->moduleCognitiveLoad,
            'social_density' => $entry->moduleSocialDensity,
            'social_events' => $entry->moduleSocialEvents,
            'hobbies' => $entry->moduleHobbies,
            'substances_habits' => $entry->moduleSubstancesHabits,
            'digital_activity' => $entry->moduleDigitalActivity,
        ];

        $out = [];
        foreach ($relations as $key => $module) {
            $extracted = $this->extractModuleAttributes($module);
            if ($extracted !== null) {
                $out[$key] = $extracted;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractModuleAttributes(?Model $module): ?array
    {
        if ($module === null) {
            return null;
        }

        $skip = [
            'id' => true,
            'journal_entry_id' => true,
            'category' => true,
            'created_at' => true,
            'updated_at' => true,
        ];

        $attrs = [];
        foreach (array_keys($module->getAttributes()) as $column) {
            if (isset($skip[$column])) {
                continue;
            }
            $value = $module->getAttribute($column);
            if ($value instanceof BackedEnum) {
                $value = $value->value;
            }
            if ($value !== null) {
                $attrs[$column] = $value;
            }
        }

        return $attrs !== [] ? $attrs : null;
    }

    /**
     * @param  array<string, mixed>  $modules
     */
    private function restoreEntryModules(JournalEntry $entry, array $modules): void
    {
        /** @var array<string, class-string<Model>> $modelMap */
        $modelMap = [
            'sleep' => ModuleSleep::class,
            'work' => ModuleWork::class,
            'travel' => ModuleTravel::class,
            'weather' => ModuleWeather::class,
            'weather_influence' => ModuleWeatherInfluence::class,
            'shopping' => ModuleShopping::class,
            'meals' => ModuleMeals::class,
            'kids' => ModuleKids::class,
            'day_type' => ModuleDayType::class,
            'primary_obligation' => ModulePrimaryObligation::class,
            'physical_activity' => ModulePhysicalActivity::class,
            'sexual_activity' => ModuleSexualActivity::class,
            'health' => ModuleHealth::class,
            'hygiene' => ModuleHygiene::class,
            'mood' => ModuleMood::class,
            'reading' => ModuleReading::class,
            'energy' => ModuleEnergy::class,
            'cognitive_load' => ModuleCognitiveLoad::class,
            'social_density' => ModuleSocialDensity::class,
            'social_events' => ModuleSocialEvents::class,
            'hobbies' => ModuleHobbies::class,
            'substances_habits' => ModuleSubstancesHabits::class,
            'digital_activity' => ModuleDigitalActivity::class,
        ];

        foreach ($modelMap as $key => $modelClass) {
            $attrs = $modules[$key] ?? null;
            if (!is_array($attrs) || $attrs === []) {
                continue;
            }

            /** @var Model $prototype */
            $prototype = new $modelClass();
            $allowed = array_flip($prototype->getFillable());
            unset($allowed['id'], $allowed['journal_entry_id'], $allowed['category']);

            $safeAttrs = array_intersect_key($attrs, $allowed);
            if ($safeAttrs === []) {
                continue;
            }

            $modelClass::query()->updateOrCreate(
                ['journal_entry_id' => $entry->id],
                $safeAttrs,
            );
        }
    }

    private function encryptPayload(string $plaintext, string $secret, string $keyFingerprint): string
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $derivedKey = hash_pbkdf2('sha256', $secret, $salt, self::PBKDF2_ITERATIONS, 32, true);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if (!is_string($ciphertext)) {
            throw new RuntimeException('AES-256-GCM encryption failed.');
        }

        return json_encode([
            'format' => self::ENCRYPTED_FORMAT,
            'cipher' => 'aes-256-gcm',
            'kdf' => 'pbkdf2-sha256',
            'iterations' => self::PBKDF2_ITERATIONS,
            'key_fingerprint' => $keyFingerprint,
            'salt' => base64_encode($salt),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'ciphertext' => base64_encode($ciphertext),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    private function decryptPayload(array $envelope, string $secret): string
    {
        $expectedFingerprint = is_string($envelope['key_fingerprint'] ?? null) ? $envelope['key_fingerprint'] : null;
        if ($expectedFingerprint !== null && !hash_equals($expectedFingerprint, hash('sha256', $secret))) {
            throw ValidationException::withMessages([
                'decrypt_key' => 'Invalid decrypt key or passphrase (key fingerprint mismatch).',
            ]);
        }

        $salt = base64_decode((string) ($envelope['salt'] ?? ''), true);
        $iv = base64_decode((string) ($envelope['iv'] ?? ''), true);
        $tag = base64_decode((string) ($envelope['tag'] ?? ''), true);
        $ciphertext = base64_decode((string) ($envelope['ciphertext'] ?? ''), true);
        $iterations = max(10000, (int) ($envelope['iterations'] ?? self::PBKDF2_ITERATIONS));

        if (!is_string($salt) || !is_string($iv) || !is_string($tag) || !is_string($ciphertext)) {
            throw ValidationException::withMessages([
                'backup_file' => 'Corrupted encrypted backup envelope.',
            ]);
        }

        $derivedKey = hash_pbkdf2('sha256', $secret, $salt, $iterations, 32, true);
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag);
        if (!is_string($plaintext)) {
            throw ValidationException::withMessages([
                'decrypt_key' => 'Decryption failed: wrong key or tampered backup file.',
            ]);
        }

        return $plaintext;
    }

    /**
     * Re-encrypt every Laravel-encrypted column in a staged SQLite DB from $sourceAppKey to $targetAppKey.
     *
     * @return array{rows: int, tables: int}
     */
    private function reencryptSqliteDatabase(PDO $pdo, string $sourceAppKey, string $targetAppKey): array
    {
        $cipher = (string) config('app.cipher', 'AES-256-CBC');
        $sourceEncrypter = new Encrypter($this->parseAppKey($sourceAppKey), $cipher);
        $targetEncrypter = new Encrypter($this->parseAppKey($targetAppKey), $cipher);

        $existingTables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $existingMap = array_flip(is_array($existingTables) ? $existingTables : []);

        $reencryptedRows = 0;
        $tablesTouched = 0;

        $pdo->beginTransaction();
        try {
            foreach (self::ENCRYPTED_COLUMNS_BY_TABLE as $table => $columns) {
                if (!isset($existingMap[$table])) {
                    continue;
                }

                $colInfo = $pdo->query("PRAGMA table_info(\"{$table}\")")->fetchAll(PDO::FETCH_ASSOC);
                $actualCols = array_column($colInfo, 'name');
                $targetCols = array_values(array_intersect($columns, $actualCols));
                if ($targetCols === []) {
                    continue;
                }

                $selectCols = implode(', ', array_map(static fn(string $c): string => "\"{$c}\"", array_merge(['id'], $targetCols)));
                $rows = $pdo->query("SELECT {$selectCols} FROM \"{$table}\"")->fetchAll(PDO::FETCH_ASSOC);
                $tableHadUpdates = false;

                foreach ($rows as $row) {
                    $updates = [];
                    $params = [':id' => $row['id']];

                    foreach ($targetCols as $col) {
                        $raw = $row[$col] ?? null;
                        if (!is_string($raw) || $raw === '') {
                            continue;
                        }
                        try {
                            $decrypted = $sourceEncrypter->decrypt($raw, false);
                            $updates[] = "\"{$col}\" = :col_{$col}";
                            $params[":col_{$col}"] = $targetEncrypter->encrypt($decrypted, false);
                        } catch (Throwable) {
                            // Leave untouched if column value was already plaintext or encrypted with target key
                        }
                    }

                    if ($updates !== []) {
                        $stmt = $pdo->prepare(sprintf('UPDATE "%s" SET %s WHERE id = :id', $table, implode(', ', $updates)));
                        $stmt->execute($params);
                        $reencryptedRows++;
                        $tableHadUpdates = true;
                    }
                }

                if ($tableHadUpdates) {
                    $tablesTouched++;
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw ValidationException::withMessages([
                'source_app_key' => 'Failed to re-encrypt SQLite database with provided source APP_KEY: ' . $e->getMessage(),
            ]);
        }

        return ['rows' => $reencryptedRows, 'tables' => $tablesTouched];
    }

    private function parseAppKey(string $key): string
    {
        $trimmed = mb_trim($key);
        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(mb_substr($trimmed, 7), true);
            if (!is_string($decoded) || $decoded === '') {
                throw ValidationException::withMessages([
                    'source_app_key' => 'Invalid base64 APP_KEY format.',
                ]);
            }

            return $decoded;
        }

        return $trimmed;
    }
}
