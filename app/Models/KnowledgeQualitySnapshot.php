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
 * @property string $scope_type
 * @property string $scope_key
 * @property float $completeness_score
 * @property float $validation_score
 * @property float $consistency_score
 * @property float $overall_quality_score
 * @property int $open_issues_count
 * @property array<string, mixed>|null $explanation
 * @property Carbon $computed_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class KnowledgeQualitySnapshot extends Model
{
    public const array SCOPE_TYPES = [
        'knowledge_base',
        'domain',
        'period',
    ];

    protected $table = 'knowledge_quality_snapshots';

    protected $fillable = [
        'journal_id',
        'user_id',
        'scope_type',
        'scope_key',
        'completeness_score',
        'validation_score',
        'consistency_score',
        'overall_quality_score',
        'open_issues_count',
        'explanation',
        'computed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completeness_score' => 'float',
            'validation_score' => 'float',
            'consistency_score' => 'float',
            'overall_quality_score' => 'float',
            'open_issues_count' => 'integer',
            'explanation' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
