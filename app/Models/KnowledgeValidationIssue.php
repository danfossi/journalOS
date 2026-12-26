<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $user_id
 * @property string $issue_key
 * @property string $issue_type
 * @property string $severity
 * @property string $status
 * @property string $subject_type
 * @property int|null $subject_id
 * @property int|null $related_subject_id
 * @property string|null $domain
 * @property string $title
 * @property string $description
 * @property string|null $proposed_resolution
 * @property array<string, mixed>|null $evidence_snapshot
 * @property string|null $resolution_note
 * @property int|null $resolved_by_user_id
 * @property Carbon $detected_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $deferred_until
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class KnowledgeValidationIssue extends Model
{
    public const array ISSUE_TYPES = [
        'conflicting_assertions',
        'duplicate_event',
        'impossible_value',
        'temporal_inconsistency',
        'low_confidence_inference',
        'stale_assertion',
        'unverified_assumption',
        'missing_critical_data',
        'inconsistent_measurement',
        'entity_association',
    ];

    public const array SEVERITIES = [
        'low',
        'medium',
        'high',
        'critical',
    ];

    public const array STATUSES = [
        'open',
        'confirmed',
        'resolved',
        'rejected',
        'deferred',
    ];

    public const array RESOLUTION_ACTIONS = [
        'confirm',
        'resolve',
        'reject',
        'defer',
    ];

    protected $table = 'knowledge_validation_issues';

    protected $fillable = [
        'journal_id',
        'user_id',
        'issue_key',
        'issue_type',
        'severity',
        'status',
        'subject_type',
        'subject_id',
        'related_subject_id',
        'domain',
        'title',
        'description',
        'proposed_resolution',
        'evidence_snapshot',
        'resolution_note',
        'resolved_by_user_id',
        'detected_at',
        'resolved_at',
        'deferred_until',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'related_subject_id' => 'integer',
            'evidence_snapshot' => 'array',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
            'deferred_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }
}
