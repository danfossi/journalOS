<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MobileDevice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Single-use, short-lived SSO bridge allowing the paired Android Mobile Agent app
 * to open JournalOS directly inside an authenticated in-app WebView without asking for passwords.
 */
final class MobileAgentSsoController extends Controller
{
    public function consume(Request $request, int $device): RedirectResponse
    {
        if (!$request->hasValidSignature(false)) {
            abort(403, 'Invalid or expired mobile SSO signature.');
        }

        $nonce = $request->query('nonce');
        if (!is_string($nonce) || mb_strlen($nonce) < 16) {
            abort(403, 'Missing mobile SSO nonce.');
        }

        $cacheKey = "mobile_sso:{$device}:{$nonce}";
        /** @var array{user_id: int, journal_id: int, section: string}|null $payload */
        $payload = Cache::pull($cacheKey);
        if (!is_array($payload)) {
            abort(403, 'Mobile SSO token already used or expired.');
        }

        $record = MobileDevice::query()
            ->with(['user', 'journal'])
            ->find($device);

        if (
            $record === null
            || $record->isRevoked()
            || $record->status !== MobileDevice::STATUS_ACTIVE
            || $record->user === null
            || $record->journal === null
            || (int) $record->user_id !== (int) $payload['user_id']
        ) {
            abort(403, 'Mobile device is no longer authorized.');
        }

        Auth::guard('web')->login($record->user);
        $request->session()->regenerate();

        $record->update(['last_activity_at' => now()]);

        return redirect()->to($this->resolveTargetUrl($record->journal, (string) ($payload['section'] ?? 'today')));
    }

    private function resolveTargetUrl(Journal $journal, string $section): string
    {
        $slug = $journal->slug;
        $now = now();

        return match ($section) {
            'syntheses' => route('journal.syntheses.index', ['slug' => $slug]),
            'timeline' => route('journal.timeline.index', ['slug' => $slug]),
            'analytics' => route('journal.analytics.index', ['slug' => $slug]),
            'intelligence' => route('journal.intelligence.index', ['slug' => $slug]),
            'search' => route('journal.search.index', ['slug' => $slug]),
            'graph' => route('journal.graph.index', ['slug' => $slug]),
            'reports' => route('journal.reports.index', ['slug' => $slug]),
            'goals' => route('journal.goals.index', ['slug' => $slug]),
            'decisions' => route('journal.decisions.index', ['slug' => $slug]),
            'finance' => route('journal.finance.index', ['slug' => $slug]),
            'media' => route('journal.media.index', ['slug' => $slug]),
            'settings' => route('journal.settings.mobile.index', ['slug' => $slug]),
            default => route('journal.entry.show', [
                'slug' => $slug,
                'year' => $now->year,
                'month' => $now->month,
                'day' => $now->day,
            ]),
        };
    }
}
