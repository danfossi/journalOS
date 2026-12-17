<?php

declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Helpers\TextSanitizer;
use App\Models\Goal;
use App\Models\GoalMilestone;
use App\Models\GoalProgressLog;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\SourceRecord;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageGoal
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{title: string, target_date?: string|null, target_value?: float|null}>  $milestones
     */
    public static function create(Journal $journal, array $attributes, array $milestones = []): Goal
    {
        $category = mb_strtolower(TextSanitizer::plainText((string) ($attributes['category'] ?? '')));
        if (!in_array($category, Goal::CATEGORIES, true)) {
            throw ValidationException::withMessages([
                'category' => sprintf('Invalid goal category. Allowed: %s.', implode(', ', Goal::CATEGORIES)),
            ]);
        }

        $title = TextSanitizer::nullablePlainText((string) ($attributes['title'] ?? ''));
        if ($title === null || mb_strlen($title) > 200) {
            throw ValidationException::withMessages(['title' => 'Goal title is required (max 200 chars).']);
        }

        $status = mb_strtolower(TextSanitizer::plainText((string) ($attributes['status'] ?? 'active')));
        if (!in_array($status, Goal::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Invalid goal status.']);
        }

        return DB::transaction(static function () use ($journal, $category, $title, $status, $attributes, $milestones): Goal {
            $goal = Goal::query()->create([
                'journal_id' => $journal->id,
                'category' => $category,
                'title' => $title,
                'description' => isset($attributes['description']) && is_string($attributes['description'])
                    ? TextSanitizer::nullablePlainText($attributes['description'])
                    : null,
                'start_date' => isset($attributes['start_date']) && is_string($attributes['start_date']) && $attributes['start_date'] !== ''
                    ? Date::parse($attributes['start_date'])->format('Y-m-d')
                    : null,
                'target_date' => isset($attributes['target_date']) && is_string($attributes['target_date']) && $attributes['target_date'] !== ''
                    ? Date::parse($attributes['target_date'])->format('Y-m-d')
                    : null,
                'status' => $status,
                'target_value' => isset($attributes['target_value']) && is_numeric($attributes['target_value']) ? (float) $attributes['target_value'] : null,
                'current_value' => isset($attributes['current_value']) && is_numeric($attributes['current_value']) ? (float) $attributes['current_value'] : 0.0,
                'unit' => isset($attributes['unit']) && is_string($attributes['unit']) ? TextSanitizer::nullablePlainText($attributes['unit']) : null,
                'linked_module' => isset($attributes['linked_module']) && is_string($attributes['linked_module']) ? TextSanitizer::nullablePlainText($attributes['linked_module']) : null,
                'completed_at' => $status === 'completed' ? now() : null,
            ]);

            foreach ($milestones as $idx => $ms) {
                $msTitle = TextSanitizer::nullablePlainText($ms['title']);
                if ($msTitle === null) {
                    continue;
                }
                GoalMilestone::query()->create([
                    'goal_id' => $goal->id,
                    'title' => $msTitle,
                    'target_date' => isset($ms['target_date']) && is_string($ms['target_date']) && $ms['target_date'] !== ''
                        ? Date::parse($ms['target_date'])->format('Y-m-d')
                        : null,
                    'target_value' => isset($ms['target_value']) && is_numeric($ms['target_value']) ? (float) $ms['target_value'] : null,
                    'position' => $idx + 1,
                ]);
            }

            $goal->load(['milestones', 'progressLogs']);

            return $goal;
        });
    }

    public static function recordProgress(
        Goal $goal,
        float $value,
        ?string $recordedDate = null,
        ?string $note = null,
        ?JournalEntry $entry = null,
        ?SourceRecord $sourceRecord = null,
        bool $isCumulative = false,
    ): GoalProgressLog {
        $dateStr = $recordedDate !== null && mb_trim($recordedDate) !== ''
            ? Date::parse($recordedDate)->format('Y-m-d')
            : ($entry !== null ? sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day) : now()->format('Y-m-d'));

        return DB::transaction(static function () use ($goal, $value, $dateStr, $note, $entry, $sourceRecord, $isCumulative): GoalProgressLog {
            $log = GoalProgressLog::query()->create([
                'goal_id' => $goal->id,
                'journal_entry_id' => $entry?->id,
                'recorded_date' => $dateStr,
                'value' => $value,
                'note' => $note !== null ? TextSanitizer::nullablePlainText($note) : null,
                'source_record_id' => $sourceRecord?->id,
            ]);

            $newCurrent = $isCumulative ? $value : (($goal->current_value ?? 0.0) + $value);
            $goal->current_value = $newCurrent;

            if ($goal->target_value !== null && $newCurrent >= $goal->target_value && $goal->status === 'active') {
                $goal->status = 'completed';
                $goal->completed_at = now();
            }

            $goal->save();

            foreach ($goal->milestones()->whereNull('completed_at')->get() as $milestone) {
                if ($milestone->target_value !== null && $newCurrent >= $milestone->target_value) {
                    $milestone->completed_at = now();
                    $milestone->save();
                }
            }

            return $log;
        });
    }

    public static function completeMilestone(GoalMilestone $milestone): GoalMilestone
    {
        if ($milestone->completed_at === null) {
            $milestone->completed_at = now();
            $milestone->save();
        }

        return $milestone;
    }
}
