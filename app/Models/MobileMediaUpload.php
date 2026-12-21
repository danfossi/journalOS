<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $mobile_device_id
 * @property string $upload_uid
 * @property string $media_kind
 * @property string $original_filename
 * @property string $mime_type
 * @property int $expected_size_bytes
 * @property int $received_size_bytes
 * @property string|null $sha256_checksum
 * @property int $chunk_count
 * @property array<int, int>|null $received_chunks
 * @property string|null $staging_path
 * @property string|null $thumbnail_path
 * @property string $status
 * @property int|null $journal_attachment_id
 * @property int|null $mobile_evidence_item_id
 * @property Carbon|null $occurred_at
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MobileMediaUpload extends Model
{
    public const array MEDIA_KINDS = ['photo', 'video', 'document', 'audio'];

    protected $table = 'mobile_media_uploads';

    protected $fillable = [
        'journal_id',
        'mobile_device_id',
        'upload_uid',
        'media_kind',
        'original_filename',
        'mime_type',
        'expected_size_bytes',
        'received_size_bytes',
        'sha256_checksum',
        'chunk_count',
        'received_chunks',
        'staging_path',
        'thumbnail_path',
        'status',
        'journal_attachment_id',
        'mobile_evidence_item_id',
        'occurred_at',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_size_bytes' => 'integer',
            'received_size_bytes' => 'integer',
            'chunk_count' => 'integer',
            'received_chunks' => 'array',
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<JournalAttachment, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(JournalAttachment::class, 'journal_attachment_id');
    }
}
