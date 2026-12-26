<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\JournalPerson;

/**
 * Identifies automated senders, apps, dating platforms, banks, couriers, OTP codes,
 * businesses, and legal entities that should never pollute People Intelligence or the
 * personal Knowledge Graph.
 */
final class ContactNoiseFilter
{
    /** @var array<int, string> */
    private const array BLOCKED_EXACT = [
        'uber',
        'uber eats',
        'ubereats',
        'tinder',
        'meetic',
        'bumble',
        'hinge',
        'badoo',
        'grindr',
        'just eat',
        'justeat',
        'deliveroo',
        'glovo',
        'paypal',
        'unicredit',
        'intesa',
        'intesa sanpaolo',
        'sanpaolo',
        'fineco',
        'revolut',
        'n26',
        'nexi',
        'satispay',
        'poste',
        'poste italiane',
        'posteid',
        'sinchverify',
        'verify',
        'otp',
        'auth',
        'noreply',
        'no-reply',
        'no reply',
        'info',
        'support',
        'supporto',
        'assistenza',
        'amazon',
        'ebay',
        'zalando',
        'subito',
        'vinted',
        'gls',
        'brt',
        'dhl',
        'ups',
        'fedex',
        'sda',
        'inps',
        'inail',
        'agenzia entrate',
        'tim',
        'vodafone',
        'windtre',
        'wind',
        'iliad',
        'fastweb',
        'enel',
        'eni',
        'iren',
        'a2a',
        'ryanair',
        'easyjet',
        'trenitalia',
        'italo',
        'booking',
        'airbnb',
        'google',
        'apple',
        'meta',
        'whatsapp',
        'telegram',
        'instagram',
        'facebook',
        'linkedin',
        'netflix',
        'spotify',
        'disney',
        'dazn',
        'sky',
        'steam',
        'playstation',
        'xbox',
        'apriporta',
        'citofono',
        'cancello',
        'vittoriaspa',
        'hyblos',
        'punto azzurro marmi parco',
        'techno service',
        'alfa motori',
    ];

    public static function isNonHumanContact(string $rawName): bool
    {
        $trimmed = mb_trim($rawName);
        if ($trimmed === '') {
            return true;
        }

        // Pure or formatted phone numbers
        if (preg_match('/^\+?\d[\d\s\-\(\)\.]{5,}$/', $trimmed) === 1) {
            return true;
        }

        $norm = JournalPerson::normalizeName($trimmed);
        if ($norm === '' || mb_strlen($norm) < 2) {
            return true;
        }

        if (in_array($norm, self::BLOCKED_EXACT, true)) {
            return true;
        }

        // Legal entity suffixes (S.r.l., S.p.A., Inc., LLC, Ltd, GmbH, etc.)
        if (preg_match('/\b(s\.?\s*r\.?\s*l\.?|s\.?\s*p\.?\s*a\.?|s\.?\s*n\.?\s*c\.?|s\.?\s*a\.?\s*s\.?|inc\.?|llc|ltd|gmbh)\b/iu', $trimmed) === 1) {
            return true;
        }

        // Commercial place prefixes
        if (preg_match('/^(pizzeria|ristorante|hotel|farmacia|officina|carrozzeria|concessionaria|assicurazioni|banca|posta|corriere|servizio)\b/iu', $trimmed) === 1) {
            return true;
        }

        // Automated SMS / OTP / verification senders
        if (preg_match('/^(sms|alert|notif|verify|sinch|auth|security|noreply|no[\s\-]?reply|info|support)/i', $trimmed) === 1) {
            return true;
        }

        return false;
    }
}
