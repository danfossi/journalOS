<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\GenerateJournalAvatar;
use App\Enums\LlmAccessMode;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Class Journal
 *
 * Represents a journal entry in the system.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property ?string $slug
 * @property bool $can_edit_past
 * @property bool $has_llm_access
 * @property LlmAccessMode|null $llm_access_mode
 * @property string|null $llm_access_key
 * @property bool $local_llm_enabled
 * @property string $local_llm_provider
 * @property string|null $local_llm_endpoint
 * @property string|null $local_llm_model
 * @property string|null $local_llm_api_key
 * @property int $local_llm_timeout
 * @property array<string, mixed>|null $ai_task_models
 * @property string|null $ai_fallback_provider
 * @property string|null $ai_fallback_model
 * @property string|null $ai_fallback_endpoint
 * @property bool $allow_finance_in_external_ai
 * @property bool $ml_enabled
 * @property array<string, mixed>|null $ml_settings
 * @property array<string, string>|null $ai_provider_credentials
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class Journal extends Model
{
    /** @use HasFactory<\Database\Factories\JournalFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'journals';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'can_edit_past',
        'has_llm_access',
        'llm_access_mode',
        'llm_access_key',
        'local_llm_enabled',
        'local_llm_provider',
        'local_llm_endpoint',
        'local_llm_model',
        'local_llm_api_key',
        'local_llm_timeout',
        'ai_task_models',
        'ai_fallback_provider',
        'ai_fallback_model',
        'ai_fallback_endpoint',
        'allow_finance_in_external_ai',
        'ml_enabled',
        'ml_settings',
        'mobile_synthesis_mode',
        'ai_provider_credentials',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'slug' => 'encrypted',
            'can_edit_past' => 'boolean',
            'has_llm_access' => 'boolean',
            'llm_access_mode' => LlmAccessMode::class,
            'local_llm_enabled' => 'boolean',
            'local_llm_api_key' => 'encrypted',
            'local_llm_timeout' => 'integer',
            'ai_task_models' => 'array',
            'allow_finance_in_external_ai' => 'boolean',
            'ml_enabled' => 'boolean',
            'ml_settings' => 'array',
            'ai_provider_credentials' => 'encrypted:array',
        ];
    }

    /**
     * Get the user associated with the journal.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the journal entries associated with the journal.
     *
     * @return HasMany<JournalEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /**
     * Get the layouts associated with the journal.
     *
     * @return HasMany<Layout, $this>
     */
    public function layouts(): HasMany
    {
        return $this->hasMany(Layout::class);
    }

    /**
     * Get the LLM access logs associated with the journal.
     *
     * @return HasMany<JournalLlmAccessLog, $this>
     */
    public function llmAccessLogs(): HasMany
    {
        return $this->hasMany(JournalLlmAccessLog::class);
    }

    /**
     * Get the indexed people associated with the journal.
     *
     * @return HasMany<JournalPerson, $this>
     */
    public function people(): HasMany
    {
        return $this->hasMany(JournalPerson::class);
    }

    /**
     * Get the indexed tags associated with the journal.
     *
     * @return HasMany<JournalTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(JournalTag::class);
    }

    /**
     * @return HasMany<SourceRecord, $this>
     */
    public function sourceRecords(): HasMany
    {
        return $this->hasMany(SourceRecord::class);
    }

    /**
     * @return HasMany<JournalEntity, $this>
     */
    public function entities(): HasMany
    {
        return $this->hasMany(JournalEntity::class);
    }

    /**
     * @return HasMany<DataAssertion, $this>
     */
    public function assertions(): HasMany
    {
        return $this->hasMany(DataAssertion::class);
    }

    /**
     * @return HasMany<LifeEvent, $this>
     */
    public function lifeEvents(): HasMany
    {
        return $this->hasMany(LifeEvent::class);
    }

    /**
     * @return HasMany<JournalAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(JournalAttachment::class);
    }

    /**
     * Get the journal avatar.
     */
    public function avatar(): string
    {
        return new GenerateJournalAvatar($this->id . '-' . $this->name)->execute();
    }

    /**
     * Get the effective LLM access mode for the journal.
     */
    public function llmAccessMode(): LlmAccessMode
    {
        if (!$this->has_llm_access) {
            return LlmAccessMode::NONE;
        }

        if ($this->llm_access_mode instanceof LlmAccessMode && $this->llm_access_mode !== LlmAccessMode::NONE) {
            return $this->llm_access_mode;
        }

        return LlmAccessMode::READ;
    }

    /**
     * Determine if LLMs can read entries from this journal.
     */
    public function canLlmRead(): bool
    {
        return $this->llmAccessMode()->canRead();
    }

    /**
     * Determine if LLMs can write entries to this journal.
     */
    public function canLlmWrite(): bool
    {
        return $this->llmAccessMode()->canWrite();
    }

    /**
     * Determine if a local LLM server is enabled and configured for Life Intelligence.
     */
    public function hasLocalLlmConfigured(): bool
    {
        return $this->local_llm_enabled
            && is_string($this->local_llm_endpoint)
            && mb_trim($this->local_llm_endpoint) !== ''
            && is_string($this->local_llm_model)
            && mb_trim($this->local_llm_model) !== '';
    }

    /**
     * @return HasMany<HealthMetric, $this>
     */
    public function healthMetrics(): HasMany
    {
        return $this->hasMany(HealthMetric::class);
    }

    /**
     * @return HasMany<NutritionItem, $this>
     */
    public function nutritionItems(): HasMany
    {
        return $this->hasMany(NutritionItem::class);
    }

    /**
     * @return HasMany<SocialInteraction, $this>
     */
    public function socialInteractions(): HasMany
    {
        return $this->hasMany(SocialInteraction::class);
    }

    /**
     * @return HasMany<FinancialTransaction, $this>
     */
    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    /**
     * @return HasMany<FinancialBudget, $this>
     */
    public function financialBudgets(): HasMany
    {
        return $this->hasMany(FinancialBudget::class);
    }

    /**
     * @return HasMany<Goal, $this>
     */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /**
     * @return HasMany<HistoricalReport, $this>
     */
    public function historicalReports(): HasMany
    {
        return $this->hasMany(HistoricalReport::class);
    }

    /**
     * @return HasMany<MobileDevice, $this>
     */
    public function mobileDevices(): HasMany
    {
        return $this->hasMany(MobileDevice::class);
    }

    /**
     * @return HasMany<Decision, $this>
     */
    public function decisions(): HasMany
    {
        return $this->hasMany(Decision::class);
    }

    /**
     * @return HasMany<MediaItem, $this>
     */
    public function mediaItems(): HasMany
    {
        return $this->hasMany(MediaItem::class);
    }

    /**
     * @return HasMany<KnowledgeGraphEdge, $this>
     */
    public function knowledgeGraphEdges(): HasMany
    {
        return $this->hasMany(KnowledgeGraphEdge::class);
    }

    /**
     * @return HasMany<LifeInsight, $this>
     */
    public function lifeInsights(): HasMany
    {
        return $this->hasMany(LifeInsight::class);
    }

    /**
     * @return HasMany<AiMemoryItem, $this>
     */
    public function aiMemoryItems(): HasMany
    {
        return $this->hasMany(AiMemoryItem::class);
    }

    /**
     * @return HasMany<JournalBackup, $this>
     */
    public function backups(): HasMany
    {
        return $this->hasMany(JournalBackup::class);
    }
}
