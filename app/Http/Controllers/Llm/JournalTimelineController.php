<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalTimelineController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $minConf = $request->input('min_confidence');

        $result = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: is_string($request->input('horizon')) ? $request->input('horizon') : 'month',
            anchorDate: $this->nullableString($request->input('anchor')),
            from: $this->nullableString($request->input('from')),
            to: $this->nullableString($request->input('to')),
            eventType: $this->nullableString($request->input('event_type')),
            module: $this->nullableString($request->input('module')),
            person: $this->nullableString($request->input('person')),
            tag: $this->nullableString($request->input('tag')),
            sourceType: $this->nullableString($request->input('source_type')),
            minConfidence: is_numeric($minConf) ? (float) $minConf : null,
            inferenceLevel: $this->nullableString($request->input('inference_level')),
            status: $this->nullableString($request->input('status')),
            query: $this->nullableString($request->input('q')),
            groupBy: is_string($request->input('group_by')) ? $request->input('group_by') : 'day',
            sort: $request->input('sort') === 'oldest' ? 'oldest' : 'newest',
            includeModuleItems: $request->input('include_modules', '1') !== '0',
            limit: max(1, min(500, (int) $request->input('limit', 200))),
        )->execute();

        $wantsMarkdown = $request->input('format') === 'markdown'
            || str_contains((string) $request->header('Accept', ''), 'text/markdown');

        if ($wantsMarkdown) {
            return response($this->toMarkdown($journal, $result), 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ]);
        }

        return response()->json($result, 200);
    }

    /**
     * @param  array<string, mixed>  $timeline
     */
    private function toMarkdown(Journal $journal, array $timeline): string
    {
        $lines = [
            sprintf('# Unified Life Timeline — %s (%s to %s)', $journal->name, $timeline['from'], $timeline['to']),
            sprintf(
                '- Total items: %d (structured events: %d, module items: %d, multi-source: %d, uncertain: %d)',
                $timeline['total_items'],
                $timeline['structured_event_count'],
                $timeline['module_item_count'],
                $timeline['multi_source_event_count'],
                $timeline['uncertain_event_count'],
            ),
            '',
        ];

        foreach ($timeline['groups'] as $group) {
            $lines[] = '## ' . $group['label'];
            foreach ($group['items'] as $item) {
                $meta = array_filter([
                    $item['event_type'],
                    $item['time'],
                    $item['inference_level'],
                    $item['confidence'] !== null ? 'conf=' . $item['confidence'] : null,
                    $item['source_count'] > 1 ? $item['source_count'] . ' sources' : null,
                    $item['date_uncertainty'] !== null ? 'uncertainty: ' . $item['date_uncertainty'] : null,
                ]);
                $lines[] = sprintf('- **%s** (%s)', $item['title'], implode(', ', $meta));
                if (is_string($item['description']) && $item['description'] !== '') {
                    $lines[] = '  ' . $item['description'];
                }
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = mb_trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
