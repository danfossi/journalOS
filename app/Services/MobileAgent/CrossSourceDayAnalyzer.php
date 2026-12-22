<?php

declare(strict_types=1);

namespace App\Services\MobileAgent;

use App\Models\Journal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Throwable;

/**
 * Deterministic cross-source intelligence analyzer correlating all 16 mobile collectors
 * (routine/screen unlock wake & bedtime, Open-Meteo weather & daylight, steps/distance/workouts,
 * GPS places & Bluetooth car transport, calendar appointments, calls, WhatsApp/SMS/messaging threads,
 * payments, app usage, media playback, and photos) into cohesive 1st-person Italian diary narratives,
 * structured module values, normalized people & semantic tags, fused life events, decisions, and media.
 */
final class CrossSourceDayAnalyzer
{
    /** @var array<int, string> */
    private const array ITALIAN_PUBLIC_HOLIDAYS = [
        '01-01', // Capodanno
        '01-06', // Epifania
        '04-25', // Liberazione
        '05-01', // Lavoro
        '06-02', // Repubblica
        '08-15', // Ferragosto
        '11-01', // Ognissanti
        '12-08', // Immacolata
        '12-25', // Natale
        '12-26', // Santo Stefano
    ];

    /** @var array<string, array<int, string>> */
    private const array TOPIC_LEXICONS = [
        'lavoro' => ['lavoro', 'ufficio', 'riunione', 'meeting', 'call di lavoro', 'deploy', 'cliente', 'progetto', 'scadenza', 'collega', 'ticket', 'preventivo', 'fattura', 'smart working', 'remoto'],
        'smart-working' => ['smart working', 'da casa', 'lavoro da casa', 'remote', 'wfh'],
        'ufficio' => ['in ufficio', 'in sede', 'dal cliente', 'ufficio'],
        'riunioni' => ['riunione', 'meeting', 'standup', 'all hands', 'sync con'],
        'homelab' => ['server', 'docker', 'proxmox', 'homelab', 'nas', 'backup', 'firewall', 'linux', 'container', 'vm', 'ssh', 'git'],
        'emergenza-server' => ['down', 'errore', 'crash', 'emergenza', 'outage', 'incidente', 'riavvio', 'fix urgente'],
        'palestra' => ['palestra', 'gym', 'allenamento', 'allenarmi', 'petto', 'gambe', 'spalle', 'schiena', 'scheda', 'ghisa'],
        'pesi' => ['pesi', 'panca', 'squat', 'stacco', 'weights', 'bilanciere', 'manubri'],
        'corsa' => ['corsa', 'correre', 'running', 'jogging', 'km di corsa'],
        'pista' => ['pista', 'track day', 'circuito', 'monza', 'moncalieri', 'gomme', 'moto', 'motorsport', 'kart', 'autodromo'],
        'cena-fuori' => ['cena', 'cenare', 'ristorante', 'pizzeria', 'trattoria', 'sushi', 'osteria', 'pizza', 'cena insieme', 'a cena'],
        'pranzo-fuori' => ['pranzo', 'pranzare', 'a pranzo', 'pausa pranzo', 'menù'],
        'aperitivo' => ['aperitivo', 'spritz', 'birra', 'pub', 'drink', 'cocktails', 'bar '],
        'famiglia' => ['mamma', 'papà', 'papa', 'sorella', 'fratello', 'nonna', 'nonno', 'genitori', 'famiglia', 'parenti', 'figli', 'zio', 'zia'],
        'amici' => ['amici', 'uscita', 'serata', 'compagnia', 'vederci', 'beccarci', 'uscire insieme'],
        'spesa' => ['spesa', 'supermercato', 'esselunga', 'coop', 'conad', 'lidl', 'carrefour', 'pam', 'eurospin'],
        'shopping' => ['acquistato', 'comprato', 'ordine', 'amazon', 'pacco', 'corriere', 'consegna', 'negozio'],
        'viaggio' => ['viaggio', 'volo', 'aeroporto', 'treno', 'stazione', 'hotel', 'valigia', 'partenza', 'trasferta', 'vacanza', 'ferie'],
        'concerto' => ['concerto', 'live', 'palazzetto', 'biglietti', 'festival', 'dj set'],
        'musica' => ['canzone', 'album', 'playlist', 'spotify', 'chitarra', 'suonare', 'musica', 'podcast'],
        'gaming' => ['giocato', 'partita', 'steam', 'playstation', 'ps5', 'xbox', 'nintendo', 'gaming'],
        'film-serie' => ['film', 'cinema', 'serie', 'netflix', 'prime video', 'episodio', 'stagione', 'documentario'],
        'lettura' => ['libro', 'letto', 'capitolo', 'articolo', 'lettura', 'kindle'],
        'salute' => ['visita', 'medico', 'dottore', 'dentista', 'farmacia', 'analisi', 'febbre', 'mal di testa', 'dolore', 'influenza', 'raffreddore', 'malato'],
        'finanze' => ['bonifico', 'pagamento', 'bolletta', 'stipendio', 'spese', 'banca', 'carta', 'assicurazione', 'tasse', 'f24'],
        'compleanno' => ['compleanno', 'auguri', 'festa', 'regalo', 'torta'],
        'festa' => ['natale', 'vigilia', 'capodanno', 'pasqua', 'ferragosto', 'festeggiare', 'brindisi'],
    ];

    /**
     * @param  array<string, mixed>  $dossier
     * @return array<string, mixed>
     */
    public function analyze(Journal $journal, array $dossier): array
    {
        $dateStr = (string) ($dossier['date'] ?? now()->toDateString());
        $dayObj = Date::parse($dateStr)->startOfDay();
        $md = $dayObj->format('m-d');
        $isWeekend = $dayObj->isWeekend();
        $isHoliday = in_array($md, self::ITALIAN_PUBLIC_HOLIDAYS, true);

        $signals = is_array($dossier['signals'] ?? null) ? $dossier['signals'] : [];
        $knownPeople = is_array($dossier['known_people_in_journal'] ?? null) ? $dossier['known_people_in_journal'] : [];

        // Buckets & accumulators
        $peopleMap = []; // canonical -> ['calls_count', 'call_minutes', 'messages_count', 'channels', 'excerpts', 'topics']
        $places = [];
        $gpsCoords = null;
        $totalDistanceKm = 0.0;
        $inCar = false;
        $usedBike = false;
        $usedTrain = false;
        $usedPlane = false;

        $steps = 0;
        $walkingDistanceKm = 0.0;
        $activeMinutes = 0;
        $workouts = [];

        $explicitWake = null;
        $explicitBed = null;
        $routineWake = null;
        $routineBed = null;
        $earliestInteractive = null;
        $latestInteractive = null;
        $unlockCount = null;
        $screenTimeMins = 0;
        $gamingMins = 0;
        $videoMins = 0;
        $musicMins = 0;
        $workAppsMins = 0;
        $readingMins = 0;
        $navMins = 0;

        $weatherPayload = null;
        $calendarEvents = [];
        $photoCount = 0;
        $photoLocations = [];
        $payments = [];
        $mediaItems = [];
        $decisions = [];
        $allTextBlobs = [];
        $detectedTags = [];
        $temporalBuckets = ['mattino' => [], 'pomeriggio' => [], 'sera' => []];
        $hasVacationKeyword = false;
        $hasSickKeyword = false;
        $positiveSentiment = 0;
        $negativeSentiment = 0;
        $stressSentiment = 0;

        foreach ($signals as $sig) {
            $cid = (string) ($sig['collector_id'] ?? '');
            $p = is_array($sig['payload'] ?? null) ? $sig['payload'] : [];
            $ts = $this->parseSignalTime($sig['occurred_at'] ?? null);

            if ($ts !== null) {
                $hhMm = $ts->format('H:i');
                $isInteractive = in_array($cid, ['whatsapp_communications', 'sms_messages', 'call_logs', 'personal_media', 'gps_location', 'wifi_and_bluetooth_context'], true)
                    && (($p['direction'] ?? '') !== 'missed');
                if ($isInteractive) {
                    $hour = $ts->hour;
                    if ($hour >= 5 && $hour <= 12 && ($earliestInteractive === null || $hhMm < $earliestInteractive)) {
                        $earliestInteractive = $hhMm;
                    }
                    if (($hour >= 20 || $hour <= 3) && $this->isLaterEveningTimestamp($hhMm, $latestInteractive)) {
                        $latestInteractive = $hhMm;
                    }
                }
            }

            $bucket = $this->timeBucket($ts);

            switch ($cid) {
                case 'health_connect':
                    $kind = mb_strtolower((string) ($p['record_type'] ?? $p['kind'] ?? ''));
                    if ($kind === 'sleep') {
                        if (is_string($p['wake_up_time'] ?? null) && $this->isHhMm($p['wake_up_time'])) {
                            $explicitWake = $p['wake_up_time'];
                        }
                        if (is_string($p['bedtime'] ?? null) && $this->isHhMm($p['bedtime'])) {
                            $explicitBed = $p['bedtime'];
                        }
                    } elseif ($kind === 'exercise') {
                        $aType = mb_strtolower((string) ($p['activity_type'] ?? 'other'));
                        $dur = isset($p['duration_minutes']) && is_numeric($p['duration_minutes']) ? (int) $p['duration_minutes'] : null;
                        $workouts[] = [
                            'type' => $aType,
                            'title' => is_string($p['title'] ?? null) ? $p['title'] : ucfirst($aType),
                            'duration' => $dur,
                        ];
                        $detectedTags['allenamento'] = true;
                        $temporalBuckets[$bucket][] = 'allenamento ' . $aType;
                    } else {
                        $mType = mb_strtolower((string) ($p['metric_type'] ?? ''));
                        $val = isset($p['value']) && is_numeric($p['value']) ? (float) $p['value'] : 0.0;
                        if ($mType === 'steps') {
                            $steps = max($steps, (int) $val);
                        } elseif (in_array($mType, ['distance', 'walking_distance'], true)) {
                            $walkingDistanceKm = max($walkingDistanceKm, $val);
                        }
                    }
                    break;

                case 'steps_and_pedometer':
                    if (isset($p['steps']) && is_numeric($p['steps'])) {
                        $steps = max($steps, (int) $p['steps']);
                    }
                    if (isset($p['distance_km']) && is_numeric($p['distance_km'])) {
                        $walkingDistanceKm = max($walkingDistanceKm, (float) $p['distance_km']);
                    }
                    if (isset($p['active_minutes']) && is_numeric($p['active_minutes'])) {
                        $activeMinutes = max($activeMinutes, (int) $p['active_minutes']);
                    }
                    break;

                case 'device_routine':
                    if (is_string($p['wake_up_time'] ?? null) && $this->isHhMm($p['wake_up_time'])) {
                        $routineWake = $p['wake_up_time'];
                    }
                    if (is_string($p['bedtime'] ?? null) && $this->isHhMm($p['bedtime'])) {
                        $routineBed = $p['bedtime'];
                    }
                    if (isset($p['unlock_count']) && is_numeric($p['unlock_count'])) {
                        $unlockCount = max($unlockCount ?? 0, (int) $p['unlock_count']);
                    }
                    break;

                case 'app_usage':
                    $screenTimeMins = max($screenTimeMins, (int) ($p['screen_time_minutes'] ?? 0));
                    $gamingMins = max($gamingMins, (int) ($p['gaming_minutes'] ?? 0));
                    $videoMins = max($videoMins, (int) ($p['video_minutes'] ?? 0));
                    $musicMins = max($musicMins, (int) ($p['music_minutes'] ?? 0));
                    $workAppsMins = max($workAppsMins, (int) ($p['work_apps_minutes'] ?? 0));
                    $readingMins = max($readingMins, (int) ($p['reading_apps_minutes'] ?? 0));
                    $navMins = max($navMins, (int) ($p['navigation_minutes'] ?? 0));
                    if (is_string($p['wake_up_time'] ?? null) && $this->isHhMm($p['wake_up_time'])) {
                        $routineWake ??= $p['wake_up_time'];
                    }
                    if (is_string($p['bedtime'] ?? null) && $this->isHhMm($p['bedtime'])) {
                        $routineBed ??= $p['bedtime'];
                    }
                    if (isset($p['unlock_count']) && is_numeric($p['unlock_count'])) {
                        $unlockCount = max($unlockCount ?? 0, (int) $p['unlock_count']);
                    }
                    break;

                case 'weather_context':
                    $weatherPayload = $p;
                    break;

                case 'gps_location':
                    $place = is_string($p['place_name'] ?? null) ? mb_trim($p['place_name']) : '';
                    if ($place !== '') {
                        $places[$place] = true;
                        $citySlug = Str::slug(explode(',', $place)[0]);
                        if ($citySlug !== '' && mb_strlen($citySlug) >= 3) {
                            $detectedTags[$citySlug] = true;
                        }
                    }
                    if ($gpsCoords === null && isset($p['latitude'], $p['longitude']) && is_numeric($p['latitude']) && is_numeric($p['longitude'])) {
                        $gpsCoords = [(float) $p['latitude'], (float) $p['longitude'], $place !== '' ? $place : null];
                    }
                    if (isset($p['distance_km']) && is_numeric($p['distance_km'])) {
                        $totalDistanceKm += (float) $p['distance_km'];
                    }
                    break;

                case 'activity_recognition':
                    $aMode = mb_strtolower((string) ($p['activity_type'] ?? $p['travel_mode'] ?? ''));
                    if (in_array($aMode, ['in_vehicle', 'car'], true)) {
                        $inCar = true;
                    } elseif (in_array($aMode, ['on_bicycle', 'cycling', 'bike'], true)) {
                        $usedBike = true;
                    } elseif (in_array($aMode, ['train', 'rail'], true)) {
                        $usedTrain = true;
                    } elseif (in_array($aMode, ['plane', 'flight'], true)) {
                        $usedPlane = true;
                    }
                    break;

                case 'wifi_and_bluetooth_context':
                    if (($p['in_car_bluetooth'] ?? false) === true) {
                        $inCar = true;
                        $detectedTags['auto'] = true;
                    }
                    break;

                case 'calendar_events':
                    $title = mb_trim((string) ($p['title'] ?? ''));
                    if ($title !== '') {
                        $desc = is_string($p['description'] ?? null) ? mb_trim($p['description']) : '';
                        $loc = is_string($p['location'] ?? null) ? mb_trim($p['location']) : '';
                        $dur = isset($p['duration_minutes']) && is_numeric($p['duration_minutes']) ? (int) $p['duration_minutes'] : null;
                        $attendees = is_array($p['attendees'] ?? null) ? $p['attendees'] : [];
                        $cleanAttendees = [];
                        foreach ($attendees as $att) {
                            if (is_string($att) && !EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($att)) {
                                $canon = $this->canonicalizePersonName($att, $knownPeople);
                                $cleanAttendees[] = $canon;
                                $this->ensurePersonBucket($peopleMap, $canon);
                            }
                        }
                        if ($loc !== '') {
                            $places[$loc] = true;
                        }
                        $calendarEvents[] = [
                            'title' => $title,
                            'description' => $desc,
                            'location' => $loc,
                            'duration_minutes' => $dur,
                            'attendees' => array_values(array_unique($cleanAttendees)),
                            'time' => $ts?->format('H:i'),
                            'bucket' => $bucket,
                        ];
                        $allTextBlobs[] = $title . ' ' . $desc . ' ' . $loc;
                        $detectedTags['appuntamento'] = true;
                        $temporalBuckets[$bucket][] = "appuntamento: {$title}";
                    }
                    break;

                case 'call_logs':
                    $rawWho = mb_trim((string) ($p['contact_name'] ?? ''));
                    $sec = (int) ($p['duration_seconds'] ?? 0);
                    $dir = mb_strtolower((string) ($p['direction'] ?? 'incoming'));
                    if ($rawWho !== '' && !EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($rawWho) && $sec >= 15) {
                        $canon = $this->canonicalizePersonName($rawWho, $knownPeople);
                        $this->ensurePersonBucket($peopleMap, $canon);
                        $peopleMap[$canon]['calls_count']++;
                        $peopleMap[$canon]['call_minutes'] += max(1, (int) round($sec / 60.0));
                        $peopleMap[$canon]['channels']['chiamata'] = true;
                        $temporalBuckets[$bucket][] = "telefonata con {$canon}";
                    }
                    break;

                case 'whatsapp_communications':
                case 'sms_messages':
                case 'messaging_notifications':
                    $rawWho = mb_trim((string) ($p['contact_name'] ?? $p['sender'] ?? ''));
                    $txt = mb_trim((string) ($p['message_excerpt'] ?? ''));
                    $dir = mb_strtolower((string) ($p['direction'] ?? 'incoming'));
                    $isSelf = in_array($rawWho, ['Self', 'Io', 'Tu', 'Me', 'You'], true);
                    $channel = match ($cid) {
                        'whatsapp_communications' => 'WhatsApp',
                        'sms_messages' => 'SMS',
                        default => ucfirst((string) ($p['app_name'] ?? 'chat')),
                    };

                    if ($rawWho !== '' && !$isSelf && !EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($rawWho)) {
                        $canon = $this->canonicalizePersonName($rawWho, $knownPeople);
                        $this->ensurePersonBucket($peopleMap, $canon);
                        $peopleMap[$canon]['messages_count']++;
                        $peopleMap[$canon]['channels'][$channel] = true;
                        if ($txt !== '' && !$this->isTrivialMicroMessage($txt)) {
                            $peopleMap[$canon]['excerpts'][] = $txt;
                        }
                    }

                    if ($txt !== '' && !$this->isTrivialMicroMessage($txt)) {
                        $allTextBlobs[] = $txt;
                        $this->scoreSentiment($txt, $positiveSentiment, $negativeSentiment, $stressSentiment);
                        $lowerTxt = mb_strtolower($txt);
                        if (str_contains($lowerTxt, 'in ferie') || str_contains($lowerTxt, 'sono in vacanza')) {
                            $hasVacationKeyword = true;
                        }
                        if (str_contains($lowerTxt, 'ho la febbre') || str_contains($lowerTxt, 'sto male') || str_contains($lowerTxt, 'influenza') || str_contains($lowerTxt, 'malato')) {
                            $hasSickKeyword = true;
                        }
                        if ($this->looksLikeDecision($txt) && count($decisions) < 3) {
                            $decisions[] = [
                                'title' => Str::limit($txt, 90),
                                'domain' => $this->guessDecisionDomain($txt),
                                'context' => "Emerge da {$channel}" . ($rawWho !== '' && !$isSelf ? " con {$rawWho}" : ''),
                                'selected_option' => Str::limit($txt, 140),
                                'reasoning' => 'Estratto automaticamente dalle conversazioni della giornata.',
                            ];
                        }
                    }
                    break;

                case 'financial_notifications':
                    $amount = isset($p['amount']) && is_numeric($p['amount']) ? (float) $p['amount'] : null;
                    $merchant = mb_trim((string) ($p['merchant'] ?? $p['description'] ?? ''));
                    if ($amount !== null && $amount > 0) {
                        $payments[] = [
                            'amount' => round($amount, 2),
                            'currency' => (string) ($p['currency'] ?? 'EUR'),
                            'merchant' => $merchant !== '' ? $merchant : 'Spesa',
                            'description' => (string) ($p['description'] ?? ''),
                        ];
                        $allTextBlobs[] = $merchant . ' ' . (string) ($p['description'] ?? '');
                        $detectedTags['spese'] = true;
                    }
                    break;

                case 'media_playback_notifications':
                    $mTitle = mb_trim((string) ($p['title'] ?? ''));
                    if ($mTitle !== '') {
                        $mType = mb_strtolower((string) ($p['media_type'] ?? 'music'));
                        $key = $mType . ':' . mb_strtolower($mTitle);
                        if (!isset($mediaItems[$key]) && count($mediaItems) < 8) {
                            $mediaItems[$key] = [
                                'media_type' => $mType,
                                'title' => $mTitle,
                                'creator' => is_string($p['creator'] ?? null) ? $p['creator'] : null,
                            ];
                        }
                    }
                    break;

                case 'personal_media':
                    $photoCount++;
                    if (isset($p['latitude'], $p['longitude']) && is_numeric($p['latitude']) && is_numeric($p['longitude'])) {
                        $photoLocations[] = [(float) $p['latitude'], (float) $p['longitude']];
                        if ($gpsCoords === null) {
                            $gpsCoords = [(float) $p['latitude'], (float) $p['longitude'], null];
                        }
                    }
                    break;
            }
        }

        // Cross-source topic & tag extraction
        $fullText = mb_strtolower(implode(' ', $allTextBlobs));
        foreach (self::TOPIC_LEXICONS as $tag => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($fullText, $kw)) {
                    $detectedTags[$tag] = true;
                    break;
                }
            }
        }

        // Weather enrichment (device weather_context first, otherwise WeatherEnrichmentService)
        $weather = null;
        if (is_array($weatherPayload) && isset($weatherPayload['condition'])) {
            $weather = [
                'condition' => (string) $weatherPayload['condition'],
                'temperature_range' => (string) ($weatherPayload['temperature_range'] ?? 'mild'),
                'precipitation' => (string) ($weatherPayload['precipitation'] ?? 'none'),
                'daylight' => (string) ($weatherPayload['daylight'] ?? 'normal'),
                'temp_min_c' => $weatherPayload['temp_min_c'] ?? null,
                'temp_max_c' => $weatherPayload['temp_max_c'] ?? null,
                'city' => (string) ($weatherPayload['city'] ?? WeatherEnrichmentService::DEFAULT_CITY),
                'source' => 'device_weather_context',
            ];
        } else {
            $wx = (new WeatherEnrichmentService())->resolveForDate(
                dateStr: $dateStr,
                lat: $gpsCoords[0] ?? null,
                lon: $gpsCoords[1] ?? null,
                placeName: $gpsCoords[2] ?? null,
                journal: $journal,
            );
            $weather = $wx;
        }

        // Circadian wake/bedtime resolution
        $wakeUpTime = $explicitWake ?? $routineWake ?? $earliestInteractive;
        $bedtime = $explicitBed ?? $routineBed ?? $latestInteractive;
        $sleepSource = match (true) {
            $explicitWake !== null || $explicitBed !== null => 'health_connect',
            $routineWake !== null || $routineBed !== null => 'device_routine',
            $earliestInteractive !== null || $latestInteractive !== null => 'first_last_interaction',
            default => null,
        };

        // Steps & walking distance fusion
        if ($steps > 0 && $walkingDistanceKm <= 0.0) {
            $walkingDistanceKm = round($steps * 0.000762, 2);
        }
        if ($steps >= 10000) {
            $detectedTags['10k-passi'] = true;
        }
        if ($steps >= 4500 || $walkingDistanceKm >= 3.0) {
            $detectedTags['camminata'] = true;
        }

        // Travel mode synthesis
        $travelModes = [];
        if ($inCar || $navMins >= 10 || $totalDistanceKm >= 8.0 || str_contains($fullText, 'in macchina') || str_contains($fullText, 'in auto')) {
            $travelModes[] = 'car';
        }
        if ($usedBike || str_contains($fullText, 'in bici')) {
            $travelModes[] = 'bike';
        }
        if ($usedTrain || str_contains($fullText, 'treno') || str_contains($fullText, 'frecciarossa') || str_contains($fullText, 'italo')) {
            $travelModes[] = 'train';
            $detectedTags['treno'] = true;
        }
        if ($usedPlane || str_contains($fullText, 'volo') || str_contains($fullText, 'aeroporto') || str_contains($fullText, 'aereo')) {
            $travelModes[] = 'plane';
            $detectedTags['viaggio'] = true;
        }
        if ($walkingDistanceKm >= 3.0) {
            $travelModes[] = 'walk';
        }

        if ($photoCount > 0) {
            $detectedTags['fotografie'] = true;
        }
        if ($isHoliday) {
            $detectedTags['festivita'] = true;
        }

        // Determine day_type & work signals
        $hasWorkKeywords = isset($detectedTags['lavoro']) || isset($detectedTags['riunioni']) || isset($detectedTags['smart-working']) || isset($detectedTags['ufficio']) || $workAppsMins >= 30;
        $hasWorkCalendar = false;
        foreach ($calendarEvents as $ce) {
            $cLower = mb_strtolower($ce['title'] . ' ' . $ce['description']);
            if (str_contains($cLower, 'ferie') || str_contains($cLower, 'vacanza')) {
                $hasVacationKeyword = true;
            }
            if (str_contains($cLower, 'meeting') || str_contains($cLower, 'call') || str_contains($cLower, 'sync') || str_contains($cLower, 'standup') || str_contains($cLower, 'lavoro')) {
                $hasWorkCalendar = true;
            }
        }

        $dayType = match (true) {
            $hasSickKeyword => 'sick day',
            $hasVacationKeyword => 'vacation',
            $isHoliday && !$hasWorkKeywords => 'day off',
            $isWeekend && !$hasWorkCalendar => 'weekend',
            default => 'workday',
        };

        // Rank people by interaction richness
        uasort($peopleMap, static function (array $a, array $b): int {
            $scoreA = ($a['call_minutes'] * 3) + ($a['calls_count'] * 5) + $a['messages_count'];
            $scoreB = ($b['call_minutes'] * 3) + ($b['calls_count'] * 5) + $b['messages_count'];

            return $scoreB <=> $scoreA;
        });

        $canonicalPeople = array_slice(array_keys($peopleMap), 0, 20);

        // Derive modules strictly within LlmModuleSchema enums
        $modules = [
            'day_type' => ['day_type' => $dayType],
            'hygiene' => [
                'showered' => 'yes',
                'brushed_teeth' => 'both',
            ],
        ];

        $modules['primary_obligation'] = [
            'primary_obligation' => match (true) {
                $hasSickKeyword => 'health',
                $hasVacationKeyword || $usedPlane => 'travel',
                isset($detectedTags['famiglia']) && ($isWeekend || $isHoliday) => 'family',
                $dayType === 'workday' => 'work',
                default => 'personal',
            },
        ];

        if ($wakeUpTime !== null || $bedtime !== null) {
            $sleepMod = [];
            if ($bedtime !== null) {
                $sleepMod['bedtime'] = $bedtime;
            }
            if ($wakeUpTime !== null) {
                $sleepMod['wake_up_time'] = $wakeUpTime;
            }
            $modules['sleep'] = $sleepMod;
        }

        $weatherMod = ['daylight' => (string) ($weather['daylight'] ?? 'normal')];
        if (isset($weather['condition'])) {
            $weatherMod['condition'] = (string) $weather['condition'];
        }
        if (isset($weather['temperature_range'])) {
            $weatherMod['temperature_range'] = (string) $weather['temperature_range'];
        }
        if (isset($weather['precipitation'])) {
            $weatherMod['precipitation'] = (string) $weather['precipitation'];
        }
        $modules['weather'] = $weatherMod;

        if ($dayType === 'workday' || $hasWorkKeywords || $hasWorkCalendar) {
            $workMode = match (true) {
                isset($detectedTags['ufficio']) && isset($detectedTags['smart-working']) => 'hybrid',
                isset($detectedTags['ufficio']) => 'on-site',
                isset($detectedTags['smart-working']) => 'remote',
                default => null,
            };
            $workMod = ['worked' => 'yes'];
            if ($workMode !== null) {
                $workMod['work_mode'] = $workMode;
            }
            $meetingCount = count(array_filter($calendarEvents, static fn(array $e): bool => str_contains(mb_strtolower($e['title']), 'call') || str_contains(mb_strtolower($e['title']), 'meeting') || str_contains(mb_strtolower($e['title']), 'riunione')));
            if ($meetingCount > 0) {
                $workMod['meetings_count'] = min(50, $meetingCount);
            }
            if (isset($detectedTags['emergenza-server']) || $stressSentiment >= 2 || $meetingCount >= 4) {
                $workMod['work_load'] = 'heavy';
            } elseif ($meetingCount >= 1 || $hasWorkKeywords) {
                $workMod['work_load'] = 'medium';
            }
            $modules['work'] = $workMod;
        } elseif ($isWeekend || $isHoliday) {
            $modules['work'] = ['worked' => 'no'];
        }

        // Physical activity from workouts or steps/distance
        $paTypes = [];
        $paDuration = 0;
        foreach ($workouts as $w) {
            $mapped = match ($w['type']) {
                'running', 'cycling', 'swimming', 'gym', 'walking', 'weights', 'martial_arts', 'motorsport', 'calisthenics', 'stretching' => $w['type'],
                default => 'other',
            };
            $paTypes[] = $mapped;
            $paDuration += (int) ($w['duration'] ?? 45);
        }
        if ($steps >= 4500 || $walkingDistanceKm >= 3.0) {
            $paTypes[] = 'walking';
            $paDuration = max($paDuration, $activeMinutes > 0 ? $activeMinutes : (int) round($steps / 100.0));
        }
        if ($paTypes !== []) {
            $modules['physical_activity'] = [
                'has_done_physical_activity' => 'yes',
                'activity_types' => array_values(array_unique($paTypes)),
                'activity_intensity' => match (true) {
                    $workouts !== [] && $steps >= 10000 => 'intense',
                    $steps >= 12000 || $walkingDistanceKm >= 9.0 => 'intense',
                    $steps >= 7500 || $workouts !== [] => 'moderate',
                    default => 'light',
                },
                'duration_minutes' => min(1440, max(10, $paDuration)),
            ];
        }

        if ($travelModes !== [] || count($places) >= 2 || $totalDistanceKm >= 3.0) {
            $travelMod = ['has_traveled' => 'yes'];
            if ($travelModes !== []) {
                $travelMod['travel_modes'] = array_values(array_unique($travelModes));
            }
            $modules['travel'] = $travelMod;
        }

        // Hobbies inference
        $hobbyTypes = [];
        if ($gamingMins >= 20 || isset($detectedTags['gaming'])) {
            $hobbyTypes[] = 'gaming';
        }
        if ($videoMins >= 30 || isset($detectedTags['film-serie'])) {
            $hobbyTypes[] = 'movies_tv';
        }
        if (isset($detectedTags['concerto'])) {
            $hobbyTypes[] = 'concerts_live';
        }
        if (isset($detectedTags['pista'])) {
            $hobbyTypes[] = 'motorsport';
        }
        if (isset($detectedTags['homelab'])) {
            $hobbyTypes[] = 'tech_homelab';
        }
        if ($musicMins >= 30 || count(array_filter($mediaItems, static fn(array $m): bool => $m['media_type'] === 'music')) >= 1) {
            $hobbyTypes[] = 'music_instrument';
        }
        if ($hobbyTypes !== []) {
            $modules['hobbies'] = [
                'did_hobbies' => 'yes',
                'hobby_types' => array_values(array_unique($hobbyTypes)),
            ];
        }

        // Shopping inference from payments or text
        $shoppingTypes = [];
        $hasDiningPayment = false;
        $hasTakeoutPayment = false;
        foreach ($payments as $pay) {
            $mLower = mb_strtolower($pay['merchant'] . ' ' . $pay['description']);
            if (str_contains($mLower, 'glovo') || str_contains($mLower, 'deliveroo') || str_contains($mLower, 'justeat') || str_contains($mLower, 'just eat')) {
                $hasTakeoutPayment = true;
            } elseif (str_contains($mLower, 'ristorante') || str_contains($mLower, 'pizzeria') || str_contains($mLower, 'trattoria') || str_contains($mLower, 'sushi') || str_contains($mLower, 'osteria') || str_contains($mLower, 'pub')) {
                $hasDiningPayment = true;
            } elseif (str_contains($mLower, 'esselunga') || str_contains($mLower, 'coop') || str_contains($mLower, 'conad') || str_contains($mLower, 'lidl') || str_contains($mLower, 'carrefour') || str_contains($mLower, 'pam') || str_contains($mLower, 'eurospin')) {
                $shoppingTypes[] = 'groceries';
            } elseif (str_contains($mLower, 'amazon') || str_contains($mLower, 'ebay') || str_contains($mLower, 'paypal')) {
                $shoppingTypes[] = 'online_shopping';
            } elseif (str_contains($mLower, 'mediaworld') || str_contains($mLower, 'unieuro') || str_contains($mLower, 'apple')) {
                $shoppingTypes[] = 'electronics_tech';
            } else {
                $shoppingTypes[] = 'other';
            }
        }
        if (isset($detectedTags['spesa'])) {
            $shoppingTypes[] = 'groceries';
        }
        if ($shoppingTypes !== []) {
            $modules['shopping'] = [
                'has_shopped' => 'yes',
                'shopping_types' => array_values(array_unique($shoppingTypes)),
            ];
        }

        // Meals inference when clearly evidenced
        $mealPresence = [];
        if (isset($detectedTags['pranzo-fuori'])) {
            $mealPresence[] = 'lunch';
        }
        if (isset($detectedTags['cena-fuori']) || $hasDiningPayment || $hasTakeoutPayment) {
            $mealPresence[] = 'dinner';
        }
        if ($mealPresence !== [] || $hasDiningPayment || $hasTakeoutPayment) {
            $mealsMod = [];
            if ($mealPresence !== []) {
                $mealsMod['meal_presence'] = array_values(array_unique($mealPresence));
            }
            if ($hasTakeoutPayment) {
                $mealsMod['meal_type'] = 'takeout';
            } elseif ($hasDiningPayment || isset($detectedTags['cena-fuori']) || isset($detectedTags['pranzo-fuori'])) {
                $mealsMod['meal_type'] = 'restaurant';
            }
            if (isset($detectedTags['famiglia'])) {
                $mealsMod['social_context'] = 'family';
            } elseif (isset($detectedTags['amici'])) {
                $mealsMod['social_context'] = 'friends';
            }
            if ($mealsMod !== []) {
                $modules['meals'] = $mealsMod;
            }
        }

        // Social density & events
        $peopleCount = count($canonicalPeople);
        if ($peopleCount >= 6 || isset($detectedTags['concerto']) || isset($detectedTags['festa'])) {
            $modules['social_density'] = ['social_density' => 'crowd'];
        } elseif ($peopleCount >= 1) {
            $modules['social_density'] = ['social_density' => 'few people'];
        } elseif ($signals !== []) {
            $modules['social_density'] = ['social_density' => 'alone'];
        }

        if (isset($detectedTags['cena-fuori']) || isset($detectedTags['aperitivo']) || isset($detectedTags['compleanno']) || isset($detectedTags['festa'])) {
            $modules['social_events'] = [
                'event_type' => isset($detectedTags['famiglia']) ? 'family' : 'friends',
                'tone' => $negativeSentiment > $positiveSentiment + 1 ? 'draining' : 'positive',
                'duration' => isset($detectedTags['cena-fuori']) || isset($detectedTags['festa']) ? 'long' : 'medium',
            ];
        }

        // Sentiment / cognitive load inference only when explicit signals exist
        if ($positiveSentiment >= 2 && $negativeSentiment === 0) {
            $modules['mood'] = ['mood' => $positiveSentiment >= 4 ? 'great' : 'good'];
        } elseif ($negativeSentiment >= 2 && $positiveSentiment === 0) {
            $modules['mood'] = ['mood' => $negativeSentiment >= 4 ? 'bad' : 'okay'];
        }

        if ($stressSentiment >= 2 || isset($detectedTags['emergenza-server'])) {
            $modules['cognitive_load'] = [
                'cognitive_load' => 'high',
                'primary_source' => $hasWorkKeywords ? 'work' : 'mixed',
                'load_quality' => 'mixed',
            ];
        }

        if ($readingMins >= 15 || isset($detectedTags['lettura'])) {
            $modules['reading'] = ['did_read_today' => 'yes'];
        }

        // Final tags list (keep meaningful, unique kebab-case tags)
        if ($detectedTags === [] && $canonicalPeople !== []) {
            $detectedTags['contatti'] = true;
        }
        $finalTags = array_slice(array_keys($detectedTags), 0, 12);

        if ($canonicalPeople !== [] || $finalTags !== []) {
            $pt = [];
            if ($canonicalPeople !== []) {
                $pt['people'] = $canonicalPeople;
            }
            if ($finalTags !== []) {
                $pt['tags'] = $finalTags;
            }
            $modules['people_tags'] = $pt;
        }

        // Cross-source fused Life Events
        $events = $this->buildFusedEvents($calendarEvents, $workouts, $places, $payments, $canonicalPeople, $detectedTags, $steps, $walkingDistanceKm);

        // Build vivid, cohesive 1st-person Italian diary narrative
        $notes = $this->composeItalianNarrative(
            dayObj: $dayObj,
            isHoliday: $isHoliday,
            dayType: $dayType,
            wakeUpTime: $wakeUpTime,
            bedtime: $bedtime,
            sleepSource: $sleepSource,
            weather: $weather,
            places: array_keys($places),
            calendarEvents: $calendarEvents,
            peopleMap: $peopleMap,
            steps: $steps,
            walkingDistanceKm: $walkingDistanceKm,
            workouts: $workouts,
            payments: $payments,
            mediaItems: array_values($mediaItems),
            photoCount: $photoCount,
            screenTimeMins: $screenTimeMins,
            unlockCount: $unlockCount,
            detectedTags: $finalTags,
        );

        return [
            'notes' => $notes,
            'confidence' => $signals === [] ? 0.5 : (count($dossier['by_collector'] ?? []) >= 3 ? 0.88 : 0.78),
            'modules' => $modules,
            'events' => $events,
            'decisions' => $decisions,
            'media' => array_values($mediaItems),
            'assertions' => $this->buildAssertions($steps, $walkingDistanceKm, $weather, $wakeUpTime, $bedtime, $sleepSource),
            'telemetry_summary' => [
                'wake_up_time' => $wakeUpTime,
                'bedtime' => $bedtime,
                'sleep_source' => $sleepSource,
                'steps' => $steps,
                'walking_distance_km' => $walkingDistanceKm,
                'screen_time_minutes' => $screenTimeMins,
                'unlock_count' => $unlockCount,
                'weather' => $weather,
                'places' => array_keys($places),
                'tags' => $finalTags,
                'people' => $canonicalPeople,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $calendarEvents
     * @param  array<int, array<string, mixed>>  $workouts
     * @param  array<string, bool>  $places
     * @param  array<int, array<string, mixed>>  $payments
     * @param  array<int, string>  $canonicalPeople
     * @param  array<string, bool>  $detectedTags
     * @return array<int, array<string, mixed>>
     */
    private function buildFusedEvents(
        array $calendarEvents,
        array $workouts,
        array $places,
        array $payments,
        array $canonicalPeople,
        array $detectedTags,
        int $steps,
        float $walkingDistanceKm,
    ): array {
        $events = [];
        $placeList = array_keys($places);

        foreach ($calendarEvents as $ce) {
            $locList = $ce['location'] !== '' ? [$ce['location']] : array_slice($placeList, 0, 1);
            $peopleForEvent = $ce['attendees'] !== [] ? $ce['attendees'] : array_slice($canonicalPeople, 0, 3);
            $events[] = [
                'event_type' => $this->inferEventTypeFromText($ce['title']),
                'name' => $ce['title'],
                'description' => $ce['description'] !== '' ? $ce['description'] : 'Appuntamento confermato da calendario e correlato con le evidenze della giornata.',
                'duration_minutes' => $ce['duration_minutes'],
                'people' => $peopleForEvent,
                'locations' => $locList,
            ];
        }

        foreach ($workouts as $w) {
            $events[] = [
                'event_type' => 'workout',
                'name' => $w['title'],
                'description' => 'Sessione di allenamento rilevata dal dispositivo.',
                'duration_minutes' => $w['duration'],
                'people' => [],
                'locations' => [],
            ];
        }

        if ($workouts === [] && $steps >= 6000) {
            $events[] = [
                'event_type' => 'workout',
                'name' => sprintf('Camminata giornaliera (%s passi / %.1f km)', number_format($steps, 0, ',', '.'), $walkingDistanceKm),
                'description' => 'Dati rilevati dal contapassi / sensori di movimento dello smartphone.',
                'duration_minutes' => (int) round($steps / 100.0),
                'people' => [],
                'locations' => array_slice($placeList, 0, 2),
            ];
        }

        if (isset($detectedTags['cena-fuori']) && count($events) < 8) {
            $events[] = [
                'event_type' => 'dinner',
                'name' => 'Cena' . ($placeList !== [] ? ' a ' . explode(',', $placeList[0])[0] : ''),
                'description' => 'Evento sociale ricostruito incrociando messaggi, pagamenti e luoghi.',
                'people' => array_slice($canonicalPeople, 0, 5),
                'locations' => array_slice($placeList, 0, 1),
            ];
        }

        foreach (array_slice($payments, 0, 3) as $pay) {
            $events[] = [
                'event_type' => 'purchase',
                'name' => sprintf('Acquisto %s (%.2f %s)', $pay['merchant'], $pay['amount'], $pay['currency']),
                'description' => $pay['description'] !== '' ? $pay['description'] : 'Transazione rilevata da notifica di pagamento.',
                'people' => [],
                'locations' => [],
            ];
        }

        return array_slice($events, 0, 12);
    }

    /**
     * @param  array<string, mixed>  $weather
     * @param  array<int, string>  $places
     * @param  array<int, array<string, mixed>>  $calendarEvents
     * @param  array<string, array{calls_count: int, call_minutes: int, messages_count: int, channels: array<string, bool>, excerpts: array<int, string>}>  $peopleMap
     * @param  array<int, array<string, mixed>>  $workouts
     * @param  array<int, array<string, mixed>>  $payments
     * @param  array<int, array<string, mixed>>  $mediaItems
     * @param  array<int, string>  $detectedTags
     */
    private function composeItalianNarrative(
        Carbon $dayObj,
        bool $isHoliday,
        string $dayType,
        ?string $wakeUpTime,
        ?string $bedtime,
        ?string $sleepSource,
        array $weather,
        array $places,
        array $calendarEvents,
        array $peopleMap,
        int $steps,
        float $walkingDistanceKm,
        array $workouts,
        array $payments,
        array $mediaItems,
        int $photoCount,
        int $screenTimeMins,
        ?int $unlockCount,
        array $detectedTags,
    ): string {
        $paragraphs = [];

        // Opening paragraph: weekday/date/holiday, wake-up time, weather & places
        $dayLabel = mb_strtolower($dayObj->locale('it')->isoFormat('dddd D MMMM YYYY'));
        $openingParts = [];
        $openingParts[] = match (true) {
            $isHoliday && $dayObj->format('m-d') === '12-25' => "Giornata di Natale ({$dayLabel}).",
            $isHoliday && $dayObj->format('m-d') === '12-26' => "Giornata di Santo Stefano ({$dayLabel}).",
            $isHoliday => "Giornata festiva ({$dayLabel}).",
            $dayType === 'weekend' => "Giornata di fine settimana ({$dayLabel}).",
            $dayType === 'vacation' => "Giornata di vacanza ({$dayLabel}).",
            default => "Giornata {$dayLabel}.",
        };

        if ($wakeUpTime !== null) {
            $wakeHint = $sleepSource === 'health_connect' ? 'mi sono svegliato intorno alle' : 'prima attività sullo smartphone intorno alle';
            $openingParts[] = "Al mattino {$wakeHint} {$wakeUpTime}.";
        }

        if (isset($weather['condition'])) {
            $condIt = match ($weather['condition']) {
                'sunny' => 'tempo sereno',
                'cloudy' => 'cielo nuvoloso',
                'rain' => 'pioggia',
                'snow' => 'neve',
                'mixed' => 'tempo variabile',
                default => 'condizioni meteo variabili',
            };
            $tempInfo = '';
            if (isset($weather['temp_min_c'], $weather['temp_max_c']) && is_numeric($weather['temp_min_c']) && is_numeric($weather['temp_max_c'])) {
                $tempInfo = sprintf(' (%.0f°–%.0f°C)', (float) $weather['temp_min_c'], (float) $weather['temp_max_c']);
            }
            $cityLabel = is_string($weather['city'] ?? null) && $weather['city'] !== '' ? " a {$weather['city']}" : '';
            $openingParts[] = "Fuori{$cityLabel} {$condIt}{$tempInfo}.";
        }

        if ($places !== []) {
            $openingParts[] = 'Mi sono spostato passando per ' . implode(', ', array_slice($places, 0, 5)) . '.';
        }
        $paragraphs[] = implode(' ', $openingParts);

        // Calendar & Activity paragraph
        $activityParts = [];
        if ($calendarEvents !== []) {
            $evStrings = array_map(static function (array $e): string {
                $timePrefix = is_string($e['time']) ? "alle {$e['time']} " : '';
                $locSuffix = $e['location'] !== '' ? " ({$e['location']})" : '';

                return "{$timePrefix}{$e['title']}{$locSuffix}";
            }, array_slice($calendarEvents, 0, 5));
            $activityParts[] = 'In agenda avevo: ' . implode(', ', $evStrings) . '.';
        }

        if ($workouts !== []) {
            $wDesc = array_map(static fn(array $w): string => $w['title'] . ($w['duration'] ? " ({$w['duration']} min)" : ''), $workouts);
            $activityParts[] = 'Ho fatto attività fisica: ' . implode(', ', $wDesc) . '.';
        }

        if ($steps > 0) {
            $activityParts[] = sprintf(
                'Complessivamente ho percorso circa %s passi (%.1f km).',
                number_format($steps, 0, ',', '.'),
                $walkingDistanceKm,
            );
        }

        if ($activityParts !== []) {
            $paragraphs[] = implode(' ', $activityParts);
        }

        // Social interactions paragraph (cohesive synthesis instead of raw "Name: snippet | Name: snippet")
        if ($peopleMap !== []) {
            $callBits = [];
            $chatBits = [];
            $topicNotes = [];

            foreach (array_slice($peopleMap, 0, 6, true) as $name => $info) {
                if ($info['calls_count'] > 0) {
                    $callBits[] = "{$name} ({$info['calls_count']} " . ($info['calls_count'] === 1 ? 'chiamata' : 'chiamate') . ", ~{$info['call_minutes']} min)";
                }
                if ($info['messages_count'] > 0) {
                    $chLabel = implode('/', array_keys($info['channels']));
                    $chatBits[] = "{$name} ({$info['messages_count']} msg su {$chLabel})";
                }
                if ($info['excerpts'] !== [] && count($topicNotes) < 4) {
                    $bestExcerpt = $this->pickMostInformativeExcerpt($info['excerpts']);
                    if ($bestExcerpt !== null) {
                        $topicNotes[] = "con {$name} si è parlato di «" . Str::limit($bestExcerpt, 120) . '»';
                    }
                }
            }

            $socialSentences = [];
            if ($callBits !== []) {
                $socialSentences[] = 'Al telefono ho sentito ' . implode(', ', $callBits) . '.';
            }
            if ($chatBits !== []) {
                $socialSentences[] = 'In chat ho scambiato messaggi con ' . implode(', ', $chatBits) . '.';
            }
            if ($topicNotes !== []) {
                $socialSentences[] = 'Tra i passaggi più rilevanti delle conversazioni: ' . implode('; ', $topicNotes) . '.';
            }
            $paragraphs[] = implode(' ', $socialSentences);
        }

        // Evening / consumption / finances / digital context paragraph
        $wrapParts = [];
        if ($payments !== []) {
            $payList = array_map(static fn(array $p): string => sprintf('%s (%.2f %s)', $p['merchant'], $p['amount'], $p['currency']), array_slice($payments, 0, 4));
            $wrapParts[] = 'Spese registrate: ' . implode(', ', $payList) . '.';
        }
        if ($mediaItems !== []) {
            $mList = array_map(static fn(array $m): string => $m['title'], array_slice($mediaItems, 0, 4));
            $wrapParts[] = 'Contenuti ascoltati/guardati: ' . implode(', ', $mList) . '.';
        }
        if ($photoCount > 0) {
            $wrapParts[] = "Ho scattato o salvato {$photoCount} " . ($photoCount === 1 ? 'foto' : 'foto/media') . '.';
        }
        if ($screenTimeMins >= 30) {
            $hours = intdiv($screenTimeMins, 60);
            $mins = $screenTimeMins % 60;
            $stFormatted = $hours > 0 ? "{$hours}h {$mins}m" : "{$mins} min";
            $unlockStr = $unlockCount !== null && $unlockCount > 0 ? " con {$unlockCount} sblocchi" : '';
            $wrapParts[] = "Tempo schermo smartphone: {$stFormatted}{$unlockStr}.";
        }
        if ($bedtime !== null) {
            $bedHint = $sleepSource === 'health_connect' ? 'sono andato a dormire intorno alle' : 'ultima interazione col telefono intorno alle';
            $wrapParts[] = "Chiusura giornata: {$bedHint} {$bedtime}.";
        }
        if ($wrapParts !== []) {
            $paragraphs[] = implode(' ', $wrapParts);
        }

        return implode("\n\n", $paragraphs);
    }

    /**
     * @param  array<string, mixed>  $weather
     * @return array<int, array<string, mixed>>
     */
    private function buildAssertions(
        int $steps,
        float $walkingDistanceKm,
        array $weather,
        ?string $wakeUpTime,
        ?string $bedtime,
        ?string $sleepSource,
    ): array {
        $assertions = [];
        if ($steps > 0) {
            $assertions[] = [
                'domain' => 'health',
                'attribute_key' => 'daily_steps',
                'value' => $steps,
                'unit' => 'steps',
            ];
            $assertions[] = [
                'domain' => 'health',
                'attribute_key' => 'walking_distance_km',
                'value' => $walkingDistanceKm,
                'unit' => 'km',
            ];
        }
        if ($wakeUpTime !== null) {
            $assertions[] = [
                'domain' => 'sleep',
                'attribute_key' => 'wake_up_time',
                'value' => $wakeUpTime,
            ];
        }
        if ($bedtime !== null) {
            $assertions[] = [
                'domain' => 'sleep',
                'attribute_key' => 'bedtime',
                'value' => $bedtime,
            ];
        }
        if ($sleepSource !== null) {
            $assertions[] = [
                'domain' => 'sleep',
                'attribute_key' => 'sleep_proxy_source',
                'value' => $sleepSource,
            ];
        }
        if (isset($weather['temp_max_c'])) {
            $assertions[] = [
                'domain' => 'environment',
                'attribute_key' => 'weather_summary',
                'value' => sprintf('%s (%s..%s°C)', (string) ($weather['condition'] ?? ''), (string) ($weather['temp_min_c'] ?? ''), (string) $weather['temp_max_c']),
            ];
        }

        return $assertions;
    }

    /**
     * @param  array<string, array{calls_count: int, call_minutes: int, messages_count: int, channels: array<string, bool>, excerpts: array<int, string>}>  $peopleMap
     */
    private function ensurePersonBucket(array &$peopleMap, string $name): void
    {
        if (!isset($peopleMap[$name])) {
            $peopleMap[$name] = [
                'calls_count' => 0,
                'call_minutes' => 0,
                'messages_count' => 0,
                'channels' => [],
                'excerpts' => [],
            ];
        }
    }

    /**
     * @param  array<int, string>  $knownPeople
     */
    private function canonicalizePersonName(string $raw, array $knownPeople): string
    {
        $clean = mb_trim($raw);
        $lower = mb_strtolower($clean);
        foreach ($knownPeople as $known) {
            $kLower = mb_strtolower($known);
            if ($kLower === $lower || (mb_strlen($clean) >= 4 && str_starts_with($kLower, $lower))) {
                return $known;
            }
        }

        return $clean;
    }

    /**
     * @param  array<int, string>  $excerpts
     */
    private function pickMostInformativeExcerpt(array $excerpts): ?string
    {
        $candidates = array_filter($excerpts, static fn(string $s): bool => mb_strlen($s) >= 22);
        if ($candidates === []) {
            return null;
        }
        usort($candidates, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return str_replace(["\r", "\n"], ' ', $candidates[0]);
    }

    private function isTrivialMicroMessage(string $text): bool
    {
        $clean = mb_strtolower(mb_trim($text));
        if (mb_strlen($clean) <= 5) {
            return true;
        }

        return preg_match('/^(ok|okay|va bene|perfetto|grazie|prego|ciao|buongiorno|buonasera|buonanotte|a dopo|a presto|arrivo|sono arrivato|eccomi|sì|no|boh|lol|haha|ahaha|👍|❤️|🙏|😂)[\s!?.]*$/u', $clean) === 1;
    }

    private function scoreSentiment(string $text, int &$pos, int &$neg, int &$stress): void
    {
        $lower = mb_strtolower($text);
        foreach (['ottimo', 'fantastico', 'contento', 'felice', 'bella giornata', 'grandissimo', 'top', 'divertito', 'sereno', 'rilassato', 'festa', 'amore'] as $w) {
            if (str_contains($lower, $w)) {
                $pos++;
            }
        }
        foreach (['triste', 'deluso', 'arrabbiato', 'pessimo', 'che palle', 'non ne posso più', 'demotivato', 'sbagliato', 'litigato', 'male'] as $w) {
            if (str_contains($lower, $w)) {
                $neg++;
            }
        }
        foreach (['stress', 'ansia', 'panico', 'urgente', 'emergenza', 'burnout', 'distrutto', 'esausto', 'overwhelmed', 'casini'] as $w) {
            if (str_contains($lower, $w)) {
                $stress++;
            }
        }
    }

    private function looksLikeDecision(string $text): bool
    {
        $lower = mb_strtolower($text);

        return str_contains($lower, 'ho deciso')
            || str_contains($lower, 'abbiamo deciso')
            || str_contains($lower, 'prenotato ')
            || str_contains($lower, 'disdetto ')
            || str_contains($lower, 'compro ')
            || str_contains($lower, 'accetto ');
    }

    private function guessDecisionDomain(string $text): string
    {
        $lower = mb_strtolower($text);

        return match (true) {
            str_contains($lower, 'lavoro') || str_contains($lower, 'contratto') || str_contains($lower, 'progetto') => 'career',
            str_contains($lower, 'compro') || str_contains($lower, 'euro') || str_contains($lower, '€') || str_contains($lower, 'assicurazione') => 'finance',
            str_contains($lower, 'medico') || str_contains($lower, 'visita') || str_contains($lower, 'palestra') => 'health',
            default => 'personal',
        };
    }

    private function inferEventTypeFromText(string $title): string
    {
        $lower = mb_strtolower($title);

        return match (true) {
            str_contains($lower, 'cena') || str_contains($lower, 'pranzo') || str_contains($lower, 'aperitivo') => 'dinner',
            str_contains($lower, 'palestra') || str_contains($lower, 'corsa') || str_contains($lower, 'allenamento') => 'workout',
            str_contains($lower, 'volo') || str_contains($lower, 'treno') || str_contains($lower, 'viaggio') => 'trip',
            str_contains($lower, 'concerto') || str_contains($lower, 'compleanno') || str_contains($lower, 'festa') => 'social',
            default => 'meeting',
        };
    }

    private function parseSignalTime(mixed $raw): ?Carbon
    {
        if (!is_string($raw) || mb_trim($raw) === '') {
            return null;
        }
        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    private function timeBucket(?Carbon $ts): string
    {
        if ($ts === null) {
            return 'pomeriggio';
        }
        if ($ts->hour < 12) {
            return 'mattino';
        }
        if ($ts->hour < 18) {
            return 'pomeriggio';
        }

        return 'sera';
    }

    private function isHhMm(string $val): bool
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $val) === 1;
    }

    private function isLaterEveningTimestamp(string $candidate, ?string $current): bool
    {
        if ($current === null) {
            return true;
        }
        $norm = static fn(string $t): int => ((int) mb_substr($t, 0, 2) < 5 ? (int) mb_substr($t, 0, 2) + 24 : (int) mb_substr($t, 0, 2)) * 60 + (int) mb_substr($t, 3, 2);

        return $norm($candidate) > $norm($current);
    }
}
