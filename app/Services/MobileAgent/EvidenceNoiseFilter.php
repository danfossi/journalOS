<?php

declare(strict_types=1);

namespace App\Services\MobileAgent;

use App\Actions\Intelligence\InvalidateSourceRecord;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\MobileEvidenceItem;
use App\Models\SocialInteraction;
use App\Models\SourceRecord;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic Zero-Junk pre-filter discarding OTP/2FA codes, telecom/marketing spam,
 * system notifications, and unanswered/sub-5-second calls from unresolved numbers.
 */
final class EvidenceNoiseFilter
{
    private const array AUTOMATED_SENDERS = [
        'vodafone',
        'tim',
        'windtre',
        'iliad',
        'fastweb',
        'verymobile',
        'homobile',
        'ho.mobile',
        'kena',
        'posteinfo',
        'poste',
        'nexi',
        'findomestic',
        'agos',
        'compass',
        'brt',
        'gls',
        'dhl',
        'sda',
        'ups',
        'fedex',
        'amazon',
        'noreply',
        'no-reply',
        'infosms',
        'verify',
        'authmsg',
        'google',
        'microsoft',
        'apple',
        'meta',
        '190',
        '159',
        '119',
        '404',
        '40916',
        '4033',
    ];

    private const string OTP_REGEX = '/(^<#>|\b(otp|2fa|codice\s+(di\s+)?(verifica|sicurezza|accesso|conferma|autenticazione)|il\s+tuo\s+codice(\s+[a-z0-9]+){0,2}\s*(:|è|e\x{0027})\s*\d{4,8}|verification\s+code|security\s+code|one[- ]time\s+password|pin\s+temporaneo|non\s+condividere\s+(questo\s+)?codice|non\s+condividerlo\s+mai|auth\s+code|g-\d{5,8})\b)/iu';

    private const string CARRIER_PROMO_REGEX = '/\b(giga\s+residui|rinnovo\s+della\s+tua\s+offerta|traffico\s+insufficiente|ti\s+ho\s+cercato|ho\s+chiamato\s+alle\s+\d{1,2}:\d{2}|per\s+essere\s+sempre\s+raggiungibile|lo\s+sai\s+di\s+tim|chiamami\s+ora|segreteria\s+telefonica|hai\s+un\s+nuovo\s+messaggio\s+in\s+segreteria|disiscriviti|unsubscribe|pacco\s+in\s+consegna|spedizione\s+affidata)\b/iu';

    private const string SYSTEM_NOTIFICATION_REGEX = '/^(controllo\s+nuovi\s+messaggi.*|checking\s+for\s+new\s+messages.*|backup\s+(dei\s+messaggi\s+)?in\s+corso.*|whatsapp\s+web\s+è\s+attivo.*|chiamata\s+(vocale|video)\s+in\s+corso.*|questo\s+messaggio\s+è\s+stato\s+eliminato|this\s+message\s+was\s+deleted|\d+\s+(nuovi\s+)?messaggi(\s+da\s+\d+\s+chat)?)$/iu';

    /**
     * Decide whether an incoming mobile evidence record is low-value noise and must be discarded immediately.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function shouldDiscard(string $collectorId, array $payload): bool
    {
        if (in_array($collectorId, ['sms_messages', 'whatsapp_communications', 'messaging_notifications'], true)) {
            return self::isNoisyMessage($collectorId, $payload);
        }

        if ($collectorId === 'call_logs') {
            return self::isNoisyCall($payload);
        }

        return false;
    }

    /**
     * Return true when a candidate participant name is an unresolved raw phone number or generic placeholder
     * that must never pollute JournalPerson / KnowledgeGraph entities.
     */
    public static function isUnresolvedPhoneOrGenericName(string $name): bool
    {
        $clean = mb_trim($name);
        if ($clean === '') {
            return true;
        }

        $lower = mb_strtolower($clean);
        if (in_array($lower, ['unknown', 'sconosciuto', 'private number', 'numero privato', 'contact', 'me', 'self', 'io', 'tu', 'you', 'moi', 'voi'], true)) {
            return true;
        }

        if (in_array($lower, self::AUTOMATED_SENDERS, true)) {
            return true;
        }

        // Raw phone numbers / shortcodes (+39 348..., 011..., 40916, etc.)
        if (preg_match('/^[+\d\s().-]{3,}$/', $clean) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Retroactively purge already-stored noisy mobile evidence items and bogus raw-phone entities from a journal.
     *
     * @return array{purged_evidence: int, purged_people: int}
     */
    public static function purgeExistingNoise(Journal $journal): array
    {
        $purgedEvidence = 0;
        $purgedPeople = 0;

        DB::transaction(function () use ($journal, &$purgedEvidence, &$purgedPeople): void {
            $items = MobileEvidenceItem::query()
                ->where('journal_id', $journal->id)
                ->whereIn('collector_id', ['sms_messages', 'whatsapp_communications', 'messaging_notifications', 'call_logs'])
                ->get();

            foreach ($items as $item) {
                $payload = is_array($item->payload) ? $item->payload : [];
                if (! self::shouldDiscard($item->collector_id, $payload)) {
                    continue;
                }

                if ($item->source_record_id !== null) {
                    SocialInteraction::query()
                        ->where('journal_id', $journal->id)
                        ->where('source_record_id', $item->source_record_id)
                        ->delete();

                    $sr = SourceRecord::query()->where('journal_id', $journal->id)->find($item->source_record_id);
                    if ($sr !== null && ! $sr->is_deleted) {
                        new InvalidateSourceRecord(sourceRecord: $sr, reason: 'Discarded by Zero-Junk noise filter')->execute();
                    }
                }

                $item->delete();
                $purgedEvidence++;
            }

            // Clean up any bogus JournalPerson / JournalEntity / KnowledgeGraphEdge entries created from raw phone numbers
            $people = JournalPerson::query()->where('journal_id', $journal->id)->get();
            foreach ($people as $person) {
                if (! self::isUnresolvedPhoneOrGenericName($person->name)) {
                    continue;
                }

                DB::table('journal_entry_person')->where('journal_person_id', $person->id)->delete();
                SocialInteraction::query()
                    ->where('journal_id', $journal->id)
                    ->where('journal_person_id', $person->id)
                    ->update(['journal_person_id' => null]);

                KnowledgeGraphEdge::query()
                    ->where('journal_id', $journal->id)
                    ->where(static function ($q) use ($person): void {
                        $q->where('source_label', $person->name)->orWhere('target_label', $person->name);
                    })
                    ->delete();

                JournalEntity::query()
                    ->where('journal_id', $journal->id)
                    ->where('entity_type', 'person')
                    ->where('canonical_name', $person->name)
                    ->delete();

                $person->delete();
                $purgedPeople++;
            }
        });

        return [
            'purged_evidence' => $purgedEvidence,
            'purged_people' => $purgedPeople,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function isNoisyMessage(string $collectorId, array $payload): bool
    {
        $sender = mb_trim((string) ($payload['contact_name'] ?? $payload['sender'] ?? $payload['address'] ?? ''));
        $body = mb_trim((string) ($payload['message_excerpt'] ?? $payload['summary'] ?? ''));

        if ($body === '') {
            return true;
        }

        if (preg_match(self::SYSTEM_NOTIFICATION_REGEX, $body) === 1) {
            return true;
        }

        if (preg_match(self::OTP_REGEX, $body) === 1) {
            return true;
        }

        if (preg_match(self::CARRIER_PROMO_REGEX, $body) === 1) {
            return true;
        }

        $senderNorm = mb_strtolower(preg_replace('/[\s._-]+/', '', $sender) ?? '');
        if ($collectorId === 'sms_messages') {
            foreach (self::AUTOMATED_SENDERS as $auto) {
                $autoClean = str_replace('.', '', $auto);
                if ($senderNorm === $autoClean || ($autoClean !== '' && mb_strlen($autoClean) >= 4 && str_contains($senderNorm, $autoClean))) {
                    return true;
                }
            }
            // Shortcode SMS (3 to 6 digits like 40916, 488388)
            if (preg_match('/^\d{3,6}$/', $sender) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function isNoisyCall(array $payload): bool
    {
        $duration = isset($payload['duration_seconds']) && is_numeric($payload['duration_seconds'])
            ? (int) $payload['duration_seconds']
            : 0;
        $direction = mb_strtolower((string) ($payload['direction'] ?? 'incoming'));
        $contact = mb_trim((string) ($payload['contact_name'] ?? ''));
        $isUnknownContact = self::isUnresolvedPhoneOrGenericName($contact);

        // Discard all missed/unanswered/sub-5-second calls from unknown/unsaved numbers (call centers, spam)
        if ($isUnknownContact && ($duration < 5 || $direction === 'missed')) {
            return true;
        }

        // Even for known contacts, 0-second instantaneously cancelled dials are noise unless missed incoming from known contact
        if ($direction === 'outgoing' && $duration < 3) {
            return true;
        }

        return false;
    }
}
