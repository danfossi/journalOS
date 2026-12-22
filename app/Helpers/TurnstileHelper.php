<?php

declare(strict_types = 1);

namespace App\Helpers;

final class TurnstileHelper
{
    public static function isActive(): bool
    {
        return (bool) config('app.show_marketing_site')
            && (bool) config('turnstile.enabled')
            && filled(config('turnstile.sitekey'))
            && filled(config('turnstile.secretkey'));
    }
}
