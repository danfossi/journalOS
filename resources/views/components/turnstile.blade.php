@if (\App\Helpers\TurnstileHelper::isActive())
  <div class="cf-turnstile" data-sitekey="{{ config('turnstile.sitekey') }}" {{ $attributes }}></div>
@endif
