<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Class JournalPerson
 *
 * Represents a named person indexed per journal for autocomplete, filtering, and analytics.
 *
 * @property int $id
 * @property int $journal_id
 * @property string $name
 * @property string $normalized_name
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalPerson extends Model
{
    /** @use HasFactory<\Database\Factories\JournalPersonFactory> */
    use HasFactory;

    /**
     * @var string
     */
    protected $table = 'journal_people';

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
        return $this->belongsToMany(JournalEntry::class, 'journal_entry_person', 'journal_person_id', 'journal_entry_id')
            ->withTimestamps();
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', mb_trim($name)) ?? mb_trim($name);

        return mb_strtolower($collapsed);
    }
}
