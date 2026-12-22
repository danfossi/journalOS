<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Tracking\ManageGoal;
use App\Http\Controllers\Controller;
use App\Models\Goal;
use App\Models\GoalMilestone;
use App\Models\Journal;
use App\Services\Tracking\GoalSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalGoalController extends Controller
{
    public function index(Request $request, GoalSyncService $syncService): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $syncService->syncLinkedGoals($journal);

        $statusFilter = is_string($request->input('status')) ? mb_trim($request->input('status')) : '';
        $categoryFilter = is_string($request->input('category')) ? mb_trim($request->input('category')) : '';

        $query = Goal::query()
            ->where('journal_id', $journal->id)
            ->with(['milestones', 'progressLogs']);

        if ($statusFilter !== '' && in_array($statusFilter, Goal::STATUSES, true)) {
            $query->where('status', $statusFilter);
        }
        if ($categoryFilter !== '' && in_array($categoryFilter, Goal::CATEGORIES, true)) {
            $query->where('category', $categoryFilter);
        }

        $goals = $query->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END")
            ->orderByDesc('updated_at')
            ->get();

        return view('app.journal.goals.index', [
            'journal' => $journal,
            'goals' => $goals,
            'statusFilter' => $statusFilter,
            'categoryFilter' => $categoryFilter,
            'categories' => Goal::CATEGORIES,
            'statuses' => Goal::STATUSES,
            'linkedModules' => GoalSyncService::LINKED_MODULES,
        ]);
    }

    public function autoPopulate(Request $request, GoalSyncService $syncService): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $created = $syncService->bootstrapSuggestedGoals($journal);

        return back()->with('status', __('Created :count goal(s) from your journal data and synced progress.', ['count' => $created]));
    }

    public function sync(Request $request, GoalSyncService $syncService): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $updated = $syncService->syncLinkedGoals($journal);

        return back()->with('status', __('Synced progress for :count linked goal(s).', ['count' => $updated]));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'in:' . implode(',', Goal::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date'],
            'target_value' => ['nullable', 'numeric'],
            'current_value' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:40'],
            'linked_module' => ['nullable', 'string', 'max:64'],
            'milestones_text' => ['nullable', 'string', 'max:2000'],
        ]);

        $milestones = [];
        if (isset($validated['milestones_text']) && mb_trim($validated['milestones_text']) !== '') {
            foreach (preg_split('/\r?\n/', $validated['milestones_text']) ?: [] as $line) {
                $clean = mb_trim($line);
                if ($clean !== '') {
                    $milestones[] = ['title' => $clean];
                }
            }
        }

        ManageGoal::create($journal, $validated, $milestones);

        return back()->with('status', __('Goal created'));
    }

    public function recordProgress(Request $request, string $slug, int $goal): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = Goal::query()->where('journal_id', $journal->id)->findOrFail($goal);

        $validated = $request->validate([
            'value' => ['required', 'numeric'],
            'recorded_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'is_cumulative' => ['nullable', 'boolean'],
        ]);

        ManageGoal::recordProgress(
            goal: $record,
            value: (float) $validated['value'],
            recordedDate: $validated['recorded_date'] ?? null,
            note: $validated['note'] ?? null,
            isCumulative: (bool) ($validated['is_cumulative'] ?? false),
        );

        return back()->with('status', __('Goal progress recorded'));
    }

    public function completeMilestone(Request $request, string $slug, int $goal, int $milestone): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = Goal::query()->where('journal_id', $journal->id)->findOrFail($goal);
        $ms = GoalMilestone::query()->where('goal_id', $record->id)->findOrFail($milestone);

        ManageGoal::completeMilestone($ms);

        return back()->with('status', __('Milestone completed'));
    }

    public function updateStatus(Request $request, string $slug, int $goal): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = Goal::query()->where('journal_id', $journal->id)->findOrFail($goal);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', Goal::STATUSES)],
        ]);

        $record->status = $validated['status'];
        if ($validated['status'] === 'completed' && $record->completed_at === null) {
            $record->completed_at = now();
        }
        $record->save();

        return back()->with('status', __('Goal status updated'));
    }
}
