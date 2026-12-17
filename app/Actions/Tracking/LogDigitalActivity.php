<?php

declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Enums\InferenceLevel;
use App\Helpers\TextSanitizer;
use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Models\JournalEntry;
use App\Models\ModuleDigitalActivity;
use App\Models\SourceRecord;
use Illuminate\Validation\ValidationException;

final readonly class LogDigitalActivity
{
    /**
     * @param  array<string, int>|null  $appUsage
     * @param  array<int, string>|null  $browserActivity
     * @param  array<int, string>|null  $contentConsumed
     */
    public function __construct(
        private JournalEntry $entry,
        private ?int $screenTimeMinutes = null,
        private ?int $desktopMinutes = null,
        private ?int $socialMediaMinutes = null,
        private ?int $gamingMinutes = null,
        private ?int $musicMinutes = null,
        private ?int $videoMinutes = null,
        private ?array $appUsage = null,
        private ?array $browserActivity = null,
        private ?array $contentConsumed = null,
        private string $measurementKind = 'measured',
        private ?SourceRecord $sourceRecord = null,
        private ?float $confidence = null,
        private InferenceLevel|string $inferenceLevel = InferenceLevel::Observed,
    ) {}

    public function execute(): ModuleDigitalActivity
    {
        $inference = $this->inferenceLevel instanceof InferenceLevel
            ? $this->inferenceLevel
            : InferenceLevel::tryFrom(mb_strtolower(TextSanitizer::plainText($this->inferenceLevel)));
        if ($inference === null) {
            throw ValidationException::withMessages(['inference_level' => 'Invalid inference_level.']);
        }

        // Section 7.6 guardrail: Never infer precise digital usage duration from communication volume.
        if ($inference === InferenceLevel::Inferred) {
            throw ValidationException::withMessages([
                'inference_level' => 'Digital activity durations require legitimate observed or extracted usage data and cannot be inferred.',
            ]);
        }

        $kind = mb_strtolower(TextSanitizer::plainText($this->measurementKind));
        if (!in_array($kind, ModuleDigitalActivity::MEASUREMENT_KINDS, true)) {
            throw ValidationException::withMessages(['measurement_kind' => 'measurement_kind must be measured or estimated.']);
        }

        foreach ([
            'screen_time_minutes' => $this->screenTimeMinutes,
            'desktop_minutes' => $this->desktopMinutes,
            'social_media_minutes' => $this->socialMediaMinutes,
            'gaming_minutes' => $this->gamingMinutes,
            'music_minutes' => $this->musicMinutes,
            'video_minutes' => $this->videoMinutes,
        ] as $field => $val) {
            if ($val !== null && ($val < 0 || $val > 1440)) {
                throw ValidationException::withMessages([$field => $field . ' must be between 0 and 1440 minutes.']);
            }
        }

        $record = $this->entry->moduleDigitalActivity()->firstOrCreate([
            'journal_entry_id' => $this->entry->id,
        ]);

        if ($this->screenTimeMinutes !== null) {
            $record->screen_time_minutes = $this->screenTimeMinutes;
        }
        if ($this->desktopMinutes !== null) {
            $record->desktop_minutes = $this->desktopMinutes;
        }
        if ($this->socialMediaMinutes !== null) {
            $record->social_media_minutes = $this->socialMediaMinutes;
        }
        if ($this->gamingMinutes !== null) {
            $record->gaming_minutes = $this->gamingMinutes;
        }
        if ($this->musicMinutes !== null) {
            $record->music_minutes = $this->musicMinutes;
        }
        if ($this->videoMinutes !== null) {
            $record->video_minutes = $this->videoMinutes;
        }
        if ($this->appUsage !== null) {
            $record->app_usage = $this->appUsage;
        }
        if ($this->browserActivity !== null) {
            $record->browser_activity = $this->browserActivity;
        }
        if ($this->contentConsumed !== null) {
            $record->content_consumed = $this->contentConsumed;
        }

        $record->measurement_kind = $kind;
        $record->source_record_id = $this->sourceRecord !== null ? $this->sourceRecord->id : $record->source_record_id;
        $record->confidence = $this->confidence ?? $record->confidence;
        $record->inference_level = $inference;
        $record->save();

        CheckPresenceOfContentInJournalEntry::dispatch($this->entry)->onQueue('low');

        return $record;
    }
}
