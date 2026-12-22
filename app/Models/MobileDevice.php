<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int $journal_id
 * @property string $device_uid
 * @property string $name
 * @property string $platform
 * @property string|null $os_version
 * @property string|null $app_version
 * @property string $status
 * @property int|null $personal_access_token_id
 * @property array<int, string>|null $granted_capabilities
 * @property array<string, array<string, mixed>>|null $configured_collectors
 * @property array<string, mixed>|null $sync_config
 * @property bool $ai_processing_consent
 * @property int|null $retention_days
 * @property Carbon $registered_at
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $revoked_at
 * @property string|null $revocation_reason
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MobileDevice extends Model
{
    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_PAUSED = 'paused';

    public const string STATUS_REVOKED = 'revoked';

    public const array STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PAUSED,
        self::STATUS_REVOKED,
    ];

    public const array PLATFORMS = ['android'];

    protected $table = 'mobile_devices';

    protected $fillable = [
        'user_id',
        'journal_id',
        'device_uid',
        'name',
        'platform',
        'os_version',
        'app_version',
        'status',
        'personal_access_token_id',
        'granted_capabilities',
        'configured_collectors',
        'sync_config',
        'ai_processing_consent',
        'retention_days',
        'registered_at',
        'last_synced_at',
        'last_activity_at',
        'revoked_at',
        'revocation_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'personal_access_token_id' => 'integer',
            'granted_capabilities' => 'array',
            'configured_collectors' => 'array',
            'sync_config' => 'array',
            'ai_processing_consent' => 'boolean',
            'retention_days' => 'integer',
            'registered_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isRevoked(): bool
    {
        return $this->status === self::STATUS_REVOKED || $this->revoked_at !== null;
    }

    public function isCollectorEnabled(string $collectorId): bool
    {
        if ($this->isRevoked() || $this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        if (!\App\Services\MobileAgent\MobileCollectorRegistry::exists($collectorId)) {
            return false;
        }

        $collectors = $this->configured_collectors;
        if (!is_array($collectors) || $collectors === []) {
            return true;
        }

        // Newly added collectors in MobileCollectorRegistry default to enabled for already-paired devices
        // unless the user explicitly disables them.
        if (!isset($collectors[$collectorId])) {
            return true;
        }

        return (bool) ($collectors[$collectorId]['enabled'] ?? false);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return HasMany<MobileEvidenceItem, $this>
     */
    public function evidenceItems(): HasMany
    {
        return $this->hasMany(MobileEvidenceItem::class);
    }

    /**
     * @return HasMany<MobileSyncCheckpoint, $this>
     */
    public function checkpoints(): HasMany
    {
        return $this->hasMany(MobileSyncCheckpoint::class);
    }

    /**
     * @return HasMany<MobileDeviceDiagnostic, $this>
     */
    public function diagnostics(): HasMany
    {
        return $this->hasMany(MobileDeviceDiagnostic::class);
    }
}
