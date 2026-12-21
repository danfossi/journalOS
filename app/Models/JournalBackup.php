<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $journal_id
 * @property int $user_id
 * @property string $scope
 * @property string $label
 * @property string $disk
 * @property string $file_path
 * @property int $file_size_bytes
 * @property string $sha256_checksum
 * @property bool $is_encrypted
 * @property string|null $encryption_cipher
 * @property string|null $key_fingerprint
 * @property array<string, mixed>|null $manifest
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalBackup extends Model
{
    public const string SCOPE_JOURNAL_PORTABLE = 'journal_portable';

    public const string SCOPE_JOURNAL_ENCRYPTED = 'journal_encrypted';

    public const string SCOPE_DATABASE_SQLITE = 'database_sqlite';

    /** @var array<int, string> */
    public const array SCOPES = [
        self::SCOPE_JOURNAL_PORTABLE,
        self::SCOPE_JOURNAL_ENCRYPTED,
        self::SCOPE_DATABASE_SQLITE,
    ];

    protected $table = 'journal_backups';

    protected $fillable = [
        'journal_id',
        'user_id',
        'scope',
        'label',
        'disk',
        'file_path',
        'file_size_bytes',
        'sha256_checksum',
        'is_encrypted',
        'encryption_cipher',
        'key_fingerprint',
        'manifest',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'is_encrypted' => 'boolean',
            'manifest' => 'array',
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
}
