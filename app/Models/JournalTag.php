<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Class JournalTag
 *
 * Represents a free-form tag indexed per journal for autocomplete, filtering, and analytics.
 *
 * @property int $id
 * @property int $journal_id
 * @property string $name
 * @property string $normalized_name
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalTag extends Model
{
    /** @use HasFactory<\Database\Factories\JournalTagFactory> */
    use HasFactory;

    /**
     * @var string
     */
    protected $table = 'journal_tags';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'journal_id',
        'name',
        'normalized_name',
    ];

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsToMany<JournalEntry, $this>
     */
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(JournalEntry::class, 'journal_entry_tag', 'journal_tag_id', 'journal_entry_id')
            ->withTimestamps();
    }

    public static function cleanName(string $tag): string
    {
        $trimmed = mb_ltrim(mb_trim($tag), '#');

        return preg_replace('/\s+/u', ' ', mb_trim($trimmed)) ?? mb_trim($trimmed);
    }

    public static function normalizeName(string $tag): string
    {
        return mb_strtolower(self::cleanName($tag));
    }
}
