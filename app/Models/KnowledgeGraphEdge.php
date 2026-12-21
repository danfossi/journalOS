<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $source_node_type
 * @property int $source_node_id
 * @property string $source_label
 * @property string $relation_type
 * @property string $target_node_type
 * @property int $target_node_id
 * @property string $target_label
 * @property float $weight
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property string $inference_level
 * @property string $verification_status
 * @property float|null $confidence
 * @property int|null $source_record_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class KnowledgeGraphEdge extends Model
{
    public const array NODE_TYPES = [
        'person',
        'place',
        'organization',
        'event',
        'activity',
        'project',
        'goal',
        'decision',
        'document',
        'media',
        'interest',
        'skill',
        'experience',
        'domain',
        'entity',
    ];

    protected $table = 'knowledge_graph_edges';

    protected $fillable = [
        'journal_id',
        'source_node_type',
        'source_node_id',
        'source_label',
        'relation_type',
        'target_node_type',
        'target_node_id',
        'target_label',
        'weight',
        'valid_from',
        'valid_until',
        'inference_level',
        'verification_status',
        'confidence',
        'source_record_id',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_node_id' => 'integer',
            'target_node_id' => 'integer',
            'weight' => 'float',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'confidence' => 'float',
            'metadata' => 'array',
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
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class);
    }
}
