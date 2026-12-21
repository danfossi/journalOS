<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\Book;
use App\Models\Journal;
use App\Models\MediaItem;

final class MediaIntelligenceService
{
    /**
     * Analyze cultural consumption across all 11 media types (plus legacy Book rows) and track evolving interests over years.
     *
     * @return array<string, mixed>
     */
    public function analyze(Journal $journal, ?string $mediaType = null): array
    {
        $query = MediaItem::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('consumed_at')
            ->orderByDesc('id');

        if ($mediaType !== null && $mediaType !== '' && $mediaType !== 'all') {
            $query->where('media_type', $mediaType);
        }

        $items = $query->get();

        $byType = [];
        $byYear = [];
        $interestsByYear = [];
        $topTopics = [];
        $ratings = [];

        foreach ($items as $item) {
            $byType[$item->media_type] = ($byType[$item->media_type] ?? 0) + 1;
            $yr = $item->consumed_at?->format('Y') ?? $item->created_at->format('Y');
            $byYear[$yr][$item->media_type] = ($byYear[$yr][$item->media_type] ?? 0) + 1;

            if ($item->rating !== null) {
                $ratings[] = $item->rating;
            }

            foreach ((array) ($item->topics ?? []) as $topic) {
                if (is_string($topic) && $topic !== '') {
                    $topTopics[$topic] = ($topTopics[$topic] ?? 0) + 1;
                }
            }

            foreach ((array) ($item->interests ?? []) as $interest) {
                if (is_string($interest) && $interest !== '') {
                    $interestsByYear[$yr][$interest] = ($interestsByYear[$yr][$interest] ?? 0) + 1;
                }
            }
        }

        arsort($byType);
        arsort($topTopics);
        ksort($byYear);
        ksort($interestsByYear);

        $legacyBooksCount = Book::query()->where('journal_id', $journal->id)->count();

        return [
            'total_items' => $items->count(),
            'legacy_books_count' => $legacyBooksCount,
            'average_rating' => $ratings !== [] ? round(array_sum($ratings) / count($ratings), 2) : null,
            'by_type' => $byType,
            'by_year' => $byYear,
            'interests_evolution_by_year' => $interestsByYear,
            'top_topics' => array_slice($topTopics, 0, 20, true),
            'items' => $items,
        ];
    }
}
