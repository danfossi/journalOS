<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\GetJournalEntryMarkdownForLLM;
use App\Actions\LogJournalLlmAccess;
use App\Actions\UpdateJournalEntryForLLM;
use App\Enums\LlmAccessAction;
use App\Helpers\LlmModuleSchema;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\Journal;
use App\Models\JournalEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalEntryModuleController extends Controller
{
    public function update(
        Request $request,
        string $accessKey,
        string $year,
        string $month,
        string $day,
        string $module,
    ): Response|JsonResponse {
        $this->ensureValidDate($year, $month, $day);

        if (!LlmModuleSchema::isValidModuleKey($module)) {
            abort(404);
        }

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $normalizedModule = LlmModuleSchema::normalizeModuleKey($module);

        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            modules: [
                $normalizedModule => $request->all(),
            ],
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return $this->respond($request, $journal, $entry, (int) $year, (int) $month, (int) $day);
    }

    public function destroy(
        Request $request,
        string $accessKey,
        string $year,
        string $month,
        string $day,
        string $module,
    ): Response|JsonResponse {
        $this->ensureValidDate($year, $month, $day);

        if (!LlmModuleSchema::isValidModuleKey($module)) {
            abort(404);
        }

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $normalizedModule = LlmModuleSchema::normalizeModuleKey($module);

        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            resetModules: [$normalizedModule],
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return $this->respond($request, $journal, $entry, (int) $year, (int) $month, (int) $day);
    }

    private function respond(
        Request $request,
        Journal $journal,
        JournalEntry $entry,
        int $year,
        int $month,
        int $day,
    ): Response|JsonResponse {
        $markdown = new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();

        $accept = mb_strtolower((string) $request->header('Accept', ''));
        if (str_contains($accept, 'text/markdown') && !str_contains($accept, 'application/json')) {
            return response($markdown, 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ]);
        }

        return response()->json([
            'data' => new JournalEntryResource($entry),
            'markdown' => $markdown,
        ], 200);
    }

    private function ensureValidDate(string $year, string $month, string $day): void
    {
        if (
            $year === ''
            || !ctype_digit($year)
            || $month === ''
            || !ctype_digit($month)
            || $day === ''
            || !ctype_digit($day)
        ) {
            abort(404);
        }

        if (!checkdate((int) $month, (int) $day, (int) $year)) {
            abort(404);
        }
    }
}
