<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\Book;
use App\Models\Journal;
use App\Models\MediaItem;

final class MediaIntelligenceService
{
    /**
     * Analyze cultural consumption across all media types (plus legacy Book rows) and track evolving interests over years.
     * `by_type` and `total_items` are ALWAYS computed on the unfiltered journal dataset so tab counters remain stable.
     *
     * @return array<string, mixed>
     */
    public function analyze(Journal $journal, ?string $mediaType = null, ?string $topic = null): array
    {
        $allItems = MediaItem::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('consumed_at')
            ->orderByDesc('id')
            ->get();

        $unfilteredByType = [];
        foreach ($allItems as $item) {
            $unfilteredByType[$item->media_type] = ($unfilteredByType[$item->media_type] ?? 0) + 1;
        }
        arsort($unfilteredByType);

        $normalizedType = ($mediaType !== null && mb_trim($mediaType) !== '' && mb_strtolower(mb_trim($mediaType)) !== 'all')
            ? mb_strtolower(mb_trim($mediaType))
            : null;
        $normalizedTopic = ($topic !== null && mb_trim($topic) !== '')
            ? mb_strtolower(mb_trim($topic))
            : null;

        $items = $allItems->filter(static function (MediaItem $item) use ($normalizedType, $normalizedTopic): bool {
            if ($normalizedType !== null && mb_strtolower($item->media_type) !== $normalizedType) {
                return false;
            }
            if ($normalizedTopic !== null) {
                $tags = array_merge((array) ($item->topics ?? []), (array) ($item->interests ?? []));
                $matched = false;
                foreach ($tags as $t) {
                    if (is_string($t) && str_contains(mb_strtolower($t), $normalizedTopic)) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    return false;
                }
            }

            return true;
        })->values();

        $byYear = [];
        $interestsByYear = [];
        $topTopics = [];
        $ratings = [];

        foreach ($items as $item) {
            $yr = $item->consumed_at?->format('Y') ?? $item->created_at->format('Y');
            $byYear[$yr][$item->media_type] = ($byYear[$yr][$item->media_type] ?? 0) + 1;

            if ($item->rating !== null) {
                $ratings[] = $item->rating;
            }

            foreach ((array) ($item->topics ?? []) as $t) {
                if (is_string($t) && $t !== '') {
                    $topTopics[$t] = ($topTopics[$t] ?? 0) + 1;
                }
            }

            foreach ((array) ($item->interests ?? []) as $interest) {
                if (is_string($interest) && $interest !== '') {
                    $interestsByYear[$yr][$interest] = ($interestsByYear[$yr][$interest] ?? 0) + 1;
                }
            }
        }

        arsort($topTopics);
        ksort($byYear);
        ksort($interestsByYear);

        $legacyBooksCount = Book::query()->where('journal_id', $journal->id)->count();

        return [
            'total_items' => $allItems->count(),
            'filtered_total' => $items->count(),
            'selected_type' => $normalizedType ?? 'all',
            'selected_topic' => $normalizedTopic,
            'legacy_books_count' => $legacyBooksCount,
            'average_rating' => $ratings !== [] ? round(array_sum($ratings) / count($ratings), 2) : null,
            'by_type' => $unfilteredByType,
            'by_year' => $byYear,
            'interests_evolution_by_year' => $interestsByYear,
            'top_topics' => array_slice($topTopics, 0, 20, true),
            'items' => $items,
        ];
    }
}
