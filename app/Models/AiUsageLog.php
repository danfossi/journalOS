<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $user_id
 * @property string $provider
 * @property string $model
 * @property string $task_type
 * @property string $status
 * @property int|null $prompt_tokens
 * @property int|null $completion_tokens
 * @property float|null $estimated_cost_usd
 * @property int $duration_ms
 * @property string|null $error_message
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class AiUsageLog extends Model
{
    protected $table = 'ai_usage_logs';

    protected $fillable = [
        'journal_id',
        'user_id',
        'provider',
        'model',
        'task_type',
        'status',
        'prompt_tokens',
        'completion_tokens',
        'estimated_cost_usd',
        'duration_ms',
        'error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'estimated_cost_usd' => 'float',
            'duration_ms' => 'integer',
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
