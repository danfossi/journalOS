<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\LifeEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates clean, human-readable, event-centric headlines for Timeline cards and
 * Knowledge Graph occurrence previews, and cleans up noisy auto-generated mobile rows.
 */
final class TimelineHeadlineService
{
    /** @var array<int, string> */
    private const array BOILERPLATE_PATTERNS = [
        '/^Giornata\s+[^\n.]+?\./iu',
        '/Al mattino\s+(?:prima attivita|prima attività|mi sono svegliato)[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Fuori(?:\s+a\s+[^\n.]+?)?\s+(?:tempo|cielo|pioggia|neve|condizioni)[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Mi sono spostato passando per[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Complessivamente ho percorso circa[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Conversazioni telefoniche significative con[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Dalle conversazioni del giorno:[^\n]*/iu',
        '/Al telefono ho sentito[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/In chat ho scambiato messaggi con[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Tra i passaggi più rilevanti delle conversazioni:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Tra i passaggi piu rilevanti delle conversazioni:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Scattate o salvate\s+\d+\s+foto[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Ho scattato o salvato\s+\d+\s+foto[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Tempo schermo smartphone:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Chiusura giornata:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/In agenda avevo:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Spese registrate:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Contenuti ascoltati\/guardati:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/Ho fatto attività fisica:[^\n]*?(?:\.(?!\d)|\n|$)/iu',
        '/\[Integrazione da nuove chat\]:?\s*/iu',
    ];

    /** @var array<int, string> */
    private const array NOISY_EXACT_TITLES = [
        'cena',
        'pranzo',
        'colazione',
        'aperitivo',
        'spesa',
        'uscita',
        'acquisto',
        'lavoro',
        'workday',
        'meeting',
    ];

    /**
     * Resolve normalized self-names for a journal owner so outgoing chat messages do not pollute contacts.
     *
     * @param  array<int, string>  $extraAliases
     * @return array<int, string>
     */
    public function ownerSelfNames(Journal $journal, array $extraAliases = []): array
    {
        $names = ['self', 'io', 'tu', 'me', 'you'];
        $user = $journal->relationLoaded('user')
            ? $journal->user
            : ($journal->user_id !== null ? User::query()->find($journal->user_id) : null);
        if ($user !== null) {
            $first = mb_trim((string) ($user->first_name ?? ''));
            $last = mb_trim((string) ($user->last_name ?? ''));
            $full = mb_trim($first . ' ' . $last);
            if ($first !== '') {
                $names[] = JournalPerson::normalizeName($first);
            }
            if ($full !== '') {
                $names[] = JournalPerson::normalizeName($full);
            }
        }
        foreach ($extraAliases as $alias) {
            $norm = JournalPerson::normalizeName($alias);
            if ($norm !== '') {
                $names[] = $norm;
            }
        }

        return array_values(array_unique($names));
    }

    public function isNoisyAutoEvent(LifeEvent $event): bool
    {
        $nameLower = mb_strtolower(mb_trim($event->name));
        if ($nameLower === '') {
            return true;
        }

        if (str_starts_with($nameLower, 'screen time:') || str_starts_with($nameLower, 'journal note (')) {
            return true;
        }

        $isAuto = in_array((string) ($event->extraction_method ?? ''), ['daily_life_synthesizer', 'mobile_agent'], true);
        if (!$isAuto) {
            return false;
        }

        if (in_array($nameLower, self::NOISY_EXACT_TITLES, true)) {
            return true;
        }

        if (str_starts_with($nameLower, 'camminata giornaliera (')) {
            return true;
        }

        return false;
    }

    /**
     * Strip Android Agent boilerplate paragraphs/sentences from raw notes text.
     */
    public function stripBoilerplateNotes(string $plainNotes): string
    {
        $clean = str_replace(["\r\n", "\r"], "\n", $plainNotes);
        $clean = (string) (preg_replace(self::BOILERPLATE_PATTERNS, ' ', $clean) ?? $clean);
        // Strip leading boilerplate/temperature fragments (e.g. "6°C). ") that might leak from decimals/degrees
        $clean = (string) (preg_replace('/^\s*(?:[-+]?\d+(?:[.,]\d+)?°?\s*C\)\.?|\d+\s+passi[^.]*\.)\s*/iu', ' ', $clean) ?? $clean);
        $clean = (string) (preg_replace('/\s+/u', ' ', $clean) ?? $clean);

        return mb_trim($clean);
    }

    /**
     * Extract a concise, meaningful headline describing the main real-world event of the day.
     *
     * @param  array<int, string>  $ownerSelfNames
     */
    public function extractEntryHeadline(
        JournalEntry $entry,
        string $plainNotes,
        array $ownerSelfNames = [],
    ): string {
        $humanNotes = $this->stripBoilerplateNotes($plainNotes);
        if ($humanNotes !== '') {
            $picked = $this->pickLeadSentence($humanNotes);
            if ($picked !== null && mb_strlen($picked) >= 12) {
                return $this->trimHeadline($picked, 108);
            }
        }

        // Fall back to a concrete synthesized headline from structured day context + places + people.
        $people = [];
        if ($entry->relationLoaded('people')) {
            foreach ($entry->people as $person) {
                $norm = JournalPerson::normalizeName($person->name);
                if (!in_array($norm, $ownerSelfNames, true) && mb_trim($person->name) !== '') {
                    $people[] = $person->name;
                }
            }
        }
        $people = array_values(array_unique($people));

        $tags = [];
        if ($entry->relationLoaded('tags')) {
            foreach ($entry->tags as $tag) {
                $tags[$tag->normalized_name] = $tag->name;
            }
        }

        $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
        $md = sprintf('%02d-%02d', $entry->month, $entry->day);
        $place = $this->extractPrimaryPlace($plainNotes, array_keys($tags));
        $primaryEvent = null;

        // Holiday / major calendar anchor
        $holidayLabel = match ($md) {
            '12-24' => 'Vigilia di Natale',
            '12-25' => 'Giorno di Natale',
            '12-26' => 'Santo Stefano',
            '12-31' => 'San Silvestro / Capodanno',
            '01-01' => 'Capodanno',
            '12-08' => 'Immacolata',
            '08-15' => 'Ferragosto',
            default => null,
        };

        $work = $entry->relationLoaded('moduleWork') ? $entry->moduleWork : null;
        $pa = $entry->relationLoaded('modulePhysicalActivity') ? $entry->modulePhysicalActivity : null;
        $hobbies = $entry->relationLoaded('moduleHobbies') ? $entry->moduleHobbies : null;
        $travel = $entry->relationLoaded('moduleTravel') ? $entry->moduleTravel : null;

        if ($holidayLabel !== null) {
            $primaryEvent = $holidayLabel . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['concerto'])) {
            $primaryEvent = 'Concerto' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['pista'])) {
            $primaryEvent = 'Giornata in pista' . ($place !== null ? " ({$place})" : '');
        } elseif (isset($tags['sala-prove'])) {
            $primaryEvent = 'Sessione in sala prove' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['compleanno'])) {
            $primaryEvent = 'Festeggiamenti di compleanno' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['viaggio']) || ($travel?->has_traveled_today === 'yes' && $place !== null)) {
            $primaryEvent = 'Spostamenti / viaggio' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['cena-fuori'])) {
            $primaryEvent = 'Cena fuori' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['aperitivo'])) {
            $primaryEvent = 'Aperitivo' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['pranzo-fuori'])) {
            $primaryEvent = 'Pranzo fuori' . ($place !== null ? " a {$place}" : '');
        } elseif (isset($tags['emergenza-server'])) {
            $primaryEvent = 'Emergenza server / intervento tecnico';
        } elseif ($pa?->has_done_physical_activity === 'yes') {
            $paTypes = array_values(array_filter(
                $pa->resolvedActivityTypes(),
                static fn(string $t): bool => $t !== 'walking',
            ));
            if ($paTypes !== []) {
                $primaryEvent = 'Allenamento (' . implode(', ', $paTypes) . ')';
            }
        }

        if ($primaryEvent === null && $work?->worked === 'yes') {
            $modeLabel = match ($work->work_mode) {
                'on-site' => $place !== null ? "Ufficio a {$place}" : 'Giornata in ufficio',
                'hybrid' => $place !== null ? "Lavoro ibrido a {$place}" : 'Giornata di lavoro ibrido',
                'remote' => 'Giornata in smart working',
                default => $place !== null ? "Giornata di lavoro a {$place}" : 'Giornata di lavoro',
            };
            $primaryEvent = $modeLabel;
        }

        if ($primaryEvent === null && $hobbies?->did_hobbies === 'yes' && is_array($hobbies->hobby_types) && $hobbies->hobby_types !== []) {
            $primaryEvent = 'Tempo libero: ' . str_replace('_', ' ', implode(', ', array_slice($hobbies->hobby_types, 0, 2)));
        }

        if ($primaryEvent === null && $place !== null) {
            $primaryEvent = "Giornata a {$place}";
        }

        if ($primaryEvent === null && $people !== []) {
            $primaryEvent = 'Incontri e contatti con ' . implode(', ', array_slice($people, 0, 3));
            $people = [];
        }

        if ($primaryEvent === null) {
            $meaningfulTags = array_values(array_filter(
                array_values($tags),
                static fn(string $t): bool => !in_array(mb_strtolower($t), ['fotografie', 'camminata', 'contatti', 'spese', 'musica', 'festivita'], true),
            ));
            $primaryEvent = $meaningfulTags !== []
                ? ucfirst(str_replace('-', ' ', implode(' · ', array_slice($meaningfulTags, 0, 3))))
                : 'Aggiornamento del ' . $dateStr;
        }

        if ($people !== [] && !str_contains(mb_strtolower($primaryEvent), mb_strtolower($people[0]))) {
            $peopleSummary = implode(', ', array_slice($people, 0, 2));
            if (count($people) > 2) {
                $peopleSummary .= sprintf(' (+%d)', count($people) - 2);
            }
            $primaryEvent .= " con {$peopleSummary}";
        }

        return $this->trimHeadline($primaryEvent, 108);
    }

    /**
     * Build a compact human-readable excerpt from notes, preferring non-boilerplate content.
     */
    public function extractCleanExcerpt(string $plainNotes, int $maxLength = 240): ?string
    {
        $human = $this->stripBoilerplateNotes($plainNotes);
        $source = $human !== '' ? $human : mb_trim((string) (preg_replace('/\s+/u', ' ', $plainNotes) ?? $plainNotes));
        if ($source === '') {
            return null;
        }

        return Str::limit($source, $maxLength);
    }

    /**
     * Retroactively delete noisy auto-generated mobile events (e.g. bare "Cena", "Camminata giornaliera (...)",
     * duplicate same-day holiday rows) and clean self-person links from journal entries.
     *
     * @return array{deleted_events: int, deduplicated_events: int, detached_self_people: int}
     */
    public function cleanupNoisyJournalData(Journal $journal): array
    {
        $deletedEvents = 0;
        $deduplicatedEvents = 0;
        $detachedSelf = 0;

        DB::transaction(function () use ($journal, &$deletedEvents, &$deduplicatedEvents, &$detachedSelf): void {
            $autoEvents = LifeEvent::query()
                ->where('journal_id', $journal->id)
                ->whereNull('merged_into_event_id')
                ->orderBy('id')
                ->get();

            $seenAutoKeys = [];
            foreach ($autoEvents as $event) {
                if ($this->isNoisyAutoEvent($event)) {
                    $event->delete();
                    $deletedEvents++;

                    continue;
                }

                if ($event->extraction_method === 'daily_life_synthesizer') {
                    $dKey = ($event->event_date?->format('Y-m-d') ?? 'none') . '|' . mb_strtolower(mb_trim($event->name));
                    if (isset($seenAutoKeys[$dKey])) {
                        $event->delete();
                        $deduplicatedEvents++;

                        continue;
                    }
                    $seenAutoKeys[$dKey] = true;
                }
            }

            $ownerNames = $this->ownerSelfNames($journal);
            $selfPeople = JournalPerson::query()
                ->where('journal_id', $journal->id)
                ->whereIn('normalized_name', $ownerNames)
                ->get();

            foreach ($selfPeople as $selfPerson) {
                $detachedSelf += $selfPerson->entries()->detach();
                $selfPerson->delete();
            }
        });

        return [
            'deleted_events' => $deletedEvents,
            'deduplicated_events' => $deduplicatedEvents,
            'detached_self_people' => $detachedSelf,
        ];
    }

    private function pickLeadSentence(string $humanNotes): ?string
    {
        $sentences = preg_split('/(?<=[.!?])\s+/u', $humanNotes) ?: [$humanNotes];
        $chosen = [];

        foreach ($sentences as $raw) {
            $s = mb_trim($raw);
            if ($s === '') {
                continue;
            }
            $sNoDot = mb_rtrim($s, '.');
            // Skip tiny weather/mood-only opener like "Venerdi intenso e piovoso" if another sentence follows.
            if (count($sentences) > 1 && mb_strlen($sNoDot) <= 32 && !preg_match('/[A-Z][a-z]+/', mb_substr($sNoDot, 1))) {
                continue;
            }
            $chosen[] = $sNoDot;
            break;
        }

        if ($chosen === []) {
            $chosen[] = mb_rtrim(mb_trim($sentences[0]), '.');
        }

        $lead = $chosen[0];
        // Clean redundant time prefixes while preserving factual action/place/people
        $lead = (string) (preg_replace('/^(?:In mattinata|Nel pomeriggio|In serata|All\'ora di pranzo)\s*\([^)]*\)\s*/iu', '', $lead) ?? $lead);
        $lead = mb_trim($lead);

        return $lead !== '' ? mb_strtoupper(mb_substr($lead, 0, 1)) . mb_substr($lead, 1) : null;
    }

    /**
     * @param  array<int, string>  $tagSlugs
     */
    private function extractPrimaryPlace(string $plainNotes, array $tagSlugs): ?string
    {
        if (preg_match('/Mi sono spostato passando per\s+([^.\n]+)/iu', $plainNotes, $m) === 1) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $m[1]))));
            // Prefer non-home municipality if present
            foreach ($parts as $p) {
                $pLower = mb_strtolower($p);
                if (!in_array($pLower, ['nichelino', 'via', 'corso', 'strada'], true) && !preg_match('/^(via|corso|strada|piazza|viale)\s/iu', $p)) {
                    return $p;
                }
            }
            if ($parts !== []) {
                return $parts[0];
            }
        }

        if (preg_match('/Fuori a\s+([A-ZÀ-Ý][a-zà-ÿA-Z\s\'-]+?)\s+(?:pioggia|tempo|cielo|neve|condizioni)/u', $plainNotes, $m) === 1) {
            return mb_trim($m[1]);
        }

        $knownPlaceTags = [
            'la-loggia' => 'La Loggia',
            'moncalieri' => 'Moncalieri',
            'torino' => 'Torino',
            'nichelino' => 'Nichelino',
            'trofarello' => 'Trofarello',
            'area-12' => 'Area 12',
            'milano' => 'Milano',
        ];
        foreach ($knownPlaceTags as $slug => $label) {
            if (in_array($slug, $tagSlugs, true) && $slug !== 'nichelino') {
                return $label;
            }
        }
        if (in_array('nichelino', $tagSlugs, true)) {
            return 'Nichelino';
        }

        return null;
    }

    private function trimHeadline(string $text, int $maxLength): string
    {
        $clean = (string) (preg_replace('/\s+/u', ' ', mb_trim($text)) ?? mb_trim($text));
        if (mb_strlen($clean) <= $maxLength) {
            return $clean;
        }

        $cut = mb_substr($clean, 0, $maxLength - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace >= (int) ($maxLength * 0.55)) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return mb_rtrim($cut, " ,;:-·") . '…';
    }
}
