<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\Journal;
use App\Models\OwnerIntelligenceEvidence;
use App\Models\OwnerIntelligenceFeedback;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligenceModelRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Transactional, versioned knowledge store for Owner Intelligence items, evidence, and feedback.
 * Never silently overwrites historical versions and never mutates original classification
 * (e.g. `inferred`) into `observed` on owner confirmation.
 */
final class OwnerKnowledgeStore
{
    /**
     * Upsert an intelligence item with non-destructive temporal versioning.
     * If an active item exists with identical structured value & summary, updates metadata in place.
     * If its content meaningfully changed, supersedes the old version (preserving history).
     *
     * @param  array{
     *   domain_key: string,
     *   category: string,
     *   attribute_key: string,
     *   title: string,
     *   summary?: string|null,
     *   structured_value?: array<string, mixed>|null,
     *   classification?: string,
     *   missing_state?: string,
     *   confidence?: float|null,
     *   verification_status?: string,
     *   sensitivity?: string,
     *   sample_size?: int,
     *   first_observed_at?: string|null,
     *   last_observed_at?: string|null,
     *   valid_from?: string|null,
     *   valid_until?: string|null,
     *   analytics_ref?: string|null,
     *   change_reason?: string|null,
     *   evidence?: array<int, array<string, mixed>>
     * }  $data
     */
    public function upsertItem(
        Journal $journal,
        User $owner,
        array $data,
        ?OwnerIntelligenceModelRun $run = null,
    ): OwnerIntelligenceItem {
        $domainKey = $data['domain_key'];
        if (!OwnerDomainRegistry::isValid($domainKey)) {
            throw new InvalidArgumentException(sprintf('Unknown Owner Intelligence domain: %s', $domainKey));
        }

        $classification = in_array($data['classification'] ?? 'inferred', OwnerIntelligenceItem::CLASSIFICATIONS, true)
            ? (string) ($data['classification'] ?? 'inferred')
            : 'inferred';
        $missingState = in_array($data['missing_state'] ?? 'true', OwnerIntelligenceItem::MISSING_STATES, true)
            ? (string) ($data['missing_state'] ?? 'true')
            : 'true';

        return DB::transaction(function () use ($journal, $owner, $data, $run, $domainKey, $classification, $missingState): OwnerIntelligenceItem {
            $existing = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('domain_key', $domainKey)
                ->where('attribute_key', $data['attribute_key'])
                ->where('is_current', true)
                ->first();

            // Preserve owner-declared or owner-rejected/corrected records during automated re-runs
            if (
                $existing !== null
                && $run !== null
                && ($existing->classification === 'declared' || in_array($existing->verification_status, ['rejected', 'corrected', 'confirmed'], true))
                && $classification !== 'declared'
            ) {
                if (!empty($data['evidence'])) {
                    $this->replaceEvidence($journal, $existing, $data['evidence']);
                }

                return $existing;
            }

            $incomingSummary = isset($data['summary']) ? mb_trim($data['summary']) : null;
            $incomingValue = $data['structured_value'] ?? null;

            $isUnchanged = $existing !== null
                && $existing->title === $data['title']
                && $existing->summary === $incomingSummary
                && $existing->missing_state === $missingState
                && $existing->classification === $classification
                && json_encode($existing->structured_value) === json_encode($incomingValue);

            if ($isUnchanged && $existing !== null) {
                $existing->update([
                    'model_run_id' => $run !== null ? $run->id : $existing->model_run_id,
                    'confidence' => $data['confidence'] ?? $existing->confidence,
                    'sample_size' => $data['sample_size'] ?? $existing->sample_size,
                    'last_observed_at' => $data['last_observed_at'] ?? $existing->last_observed_at,
                    'analytics_ref' => $data['analytics_ref'] ?? $existing->analytics_ref,
                ]);
                if (!empty($data['evidence'])) {
                    $this->replaceEvidence($journal, $existing, $data['evidence']);
                }

                return $existing;
            }

            $nextVersion = $existing !== null ? ($existing->version + 1) : 1;

            $newItem = OwnerIntelligenceItem::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'domain_key' => $domainKey,
                'category' => $data['category'],
                'attribute_key' => $data['attribute_key'],
                'title' => mb_substr($data['title'], 0, 255),
                'summary' => $incomingSummary,
                'structured_value' => $incomingValue,
                'classification' => $classification,
                'missing_state' => $missingState,
                'confidence' => isset($data['confidence']) ? round(max(0.0, min(1.0, (float) $data['confidence'])), 3) : null,
                'verification_status' => $data['verification_status'] ?? ($classification === 'declared' ? 'confirmed' : 'unverified'),
                'sensitivity' => $data['sensitivity'] ?? 'personal',
                'sample_size' => max(0, (int) ($data['sample_size'] ?? 0)),
                'is_current' => true,
                'is_hidden' => false,
                'version' => $nextVersion,
                'change_reason' => $data['change_reason'] ?? ($existing !== null ? 'Updated from new journal evidence' : 'Initial extraction'),
                'first_observed_at' => $data['first_observed_at'] ?? ($existing?->first_observed_at?->toDateString()),
                'last_observed_at' => $data['last_observed_at'] ?? null,
                'valid_from' => $data['valid_from'] ?? now()->toDateString(),
                'valid_until' => $data['valid_until'] ?? null,
                'analytics_ref' => $data['analytics_ref'] ?? null,
            ]);

            if ($existing !== null) {
                $existing->update([
                    'is_current' => false,
                    'valid_until' => $existing->valid_until ?? now()->toDateString(),
                    'superseded_by_item_id' => $newItem->id,
                ]);
            }

            if (!empty($data['evidence'])) {
                $this->replaceEvidence($journal, $newItem, $data['evidence']);
            }

            return $newItem;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $evidenceRows
     */
    public function replaceEvidence(Journal $journal, OwnerIntelligenceItem $item, array $evidenceRows): void
    {
        OwnerIntelligenceEvidence::query()->where('item_id', $item->id)->delete();
        $seen = [];

        foreach (array_slice($evidenceRows, 0, 20) as $row) {
            $refType = (string) ($row['reference_type'] ?? 'journal_entry');
            $refDate = is_string($row['reference_date'] ?? null) && $row['reference_date'] !== '' ? $row['reference_date'] : null;
            $excerpt = is_string($row['excerpt'] ?? null) ? mb_substr(mb_trim($row['excerpt']), 0, 400) : null;
            $dedupeKey = $refType . '|' . ($row['reference_id'] ?? '') . '|' . ($refDate ?? '') . '|' . md5((string) $excerpt);
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;

            OwnerIntelligenceEvidence::query()->create([
                'journal_id' => $journal->id,
                'item_id' => $item->id,
                'stance' => in_array($row['stance'] ?? 'supporting', ['supporting', 'contradictory', 'contextual'], true) ? (string) ($row['stance'] ?? 'supporting') : 'supporting',
                'reference_type' => $refType,
                'reference_id' => isset($row['reference_id']) && is_numeric($row['reference_id']) ? (int) $row['reference_id'] : null,
                'reference_date' => $refDate,
                'source_label' => is_string($row['source_label'] ?? null) ? mb_substr($row['source_label'], 0, 120) : null,
                'excerpt' => $excerpt,
                'reference_url' => is_string($row['reference_url'] ?? null) ? mb_substr($row['reference_url'], 0, 500) : null,
                'metadata' => is_array($row['metadata'] ?? null) ? $row['metadata'] : null,
            ]);
        }
    }

    /**
     * Record owner validation feedback while strictly preserving original provenance classification.
     *
     * @param  array<string, mixed>|null  $correctedValue
     */
    public function recordFeedback(
        Journal $journal,
        User $owner,
        OwnerIntelligenceItem $item,
        string $action,
        ?string $note = null,
        ?array $correctedValue = null,
    ): OwnerIntelligenceFeedback {
        if (!in_array($action, OwnerIntelligenceFeedback::ACTIONS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported feedback action: %s', $action));
        }

        return DB::transaction(function () use ($journal, $owner, $item, $action, $note, $correctedValue): OwnerIntelligenceFeedback {
            $previous = [
                'classification' => $item->classification,
                'verification_status' => $item->verification_status,
                'title' => $item->title,
                'summary' => $item->summary,
                'structured_value' => $item->structured_value,
                'is_hidden' => $item->is_hidden,
            ];

            $feedback = OwnerIntelligenceFeedback::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'item_id' => $item->id,
                'action' => $action,
                'previous_value' => $previous,
                'corrected_value' => $correctedValue,
                'note' => $note !== null ? mb_substr(mb_trim($note), 0, 2000) : null,
            ]);

            switch ($action) {
                case 'confirm':
                    // Preserves original classification (e.g. `inferred` stays `inferred`), only sets verification_status!
                    $item->update(['verification_status' => 'confirmed']);
                    break;
                case 'reject':
                    $item->update(['verification_status' => 'rejected', 'is_hidden' => true]);
                    break;
                case 'correct':
                    $newSummary = is_string($correctedValue['summary'] ?? null) ? mb_trim($correctedValue['summary']) : $item->summary;
                    $newTitle = is_string($correctedValue['title'] ?? null) ? mb_trim($correctedValue['title']) : $item->title;
                    $newStruct = is_array($correctedValue['structured_value'] ?? null) ? $correctedValue['structured_value'] : $item->structured_value;
                    $newItem = OwnerIntelligenceItem::query()->create([
                        'journal_id' => $journal->id,
                        'user_id' => $owner->id,
                        'model_run_id' => $item->model_run_id,
                        'domain_key' => $item->domain_key,
                        'category' => $item->category,
                        'attribute_key' => $item->attribute_key,
                        'title' => $newTitle,
                        'summary' => $newSummary,
                        'structured_value' => $newStruct,
                        'classification' => 'validated',
                        'missing_state' => $item->missing_state,
                        'confidence' => 1.0,
                        'verification_status' => 'corrected',
                        'sensitivity' => $item->sensitivity,
                        'sample_size' => $item->sample_size,
                        'is_current' => true,
                        'is_hidden' => false,
                        'version' => $item->version + 1,
                        'change_reason' => $note !== null && mb_trim($note) !== '' ? 'Owner correction: ' . mb_trim($note) : 'Owner correction',
                        'first_observed_at' => $item->first_observed_at?->toDateString(),
                        'last_observed_at' => $item->last_observed_at?->toDateString(),
                        'valid_from' => now()->toDateString(),
                        'analytics_ref' => $item->analytics_ref,
                    ]);
                    $item->update([
                        'is_current' => false,
                        'valid_until' => now()->toDateString(),
                        'superseded_by_item_id' => $newItem->id,
                    ]);
                    $feedback->update(['item_id' => $newItem->id]);
                    break;
                case 'mark_outdated':
                    $item->update([
                        'verification_status' => 'outdated',
                        'valid_until' => now()->toDateString(),
                    ]);
                    break;
                case 'request_evidence':
                    $item->update(['verification_status' => 'needs_evidence']);
                    break;
                case 'hide':
                    $item->update(['is_hidden' => true]);
                    break;
                case 'delete':
                    $item->evidence()->delete();
                    $item->delete();
                    break;
            }

            return $feedback;
        });
    }

    /**
     * Allow owner to explicitly declare an identity or preference attribute.
     */
    public function declareIdentityAttribute(
        Journal $journal,
        User $owner,
        string $category,
        string $attributeKey,
        string $title,
        string $valueText,
        string $domainKey = 'identity',
    ): OwnerIntelligenceItem {
        return $this->upsertItem($journal, $owner, [
            'domain_key' => $domainKey,
            'category' => $category,
            'attribute_key' => $attributeKey,
            'title' => $title,
            'summary' => $valueText,
            'structured_value' => ['declared_text' => $valueText],
            'classification' => 'declared',
            'missing_state' => 'true',
            'confidence' => 1.0,
            'verification_status' => 'confirmed',
            'sample_size' => 1,
            'last_observed_at' => now()->toDateString(),
            'change_reason' => 'Owner self-declaration',
        ]);
    }
}
