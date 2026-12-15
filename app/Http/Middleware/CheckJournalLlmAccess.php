<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Journal;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CheckJournalLlmAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission = 'read'): Response
    {
        $accessKey = (string) $request->route()->parameter('accessKey');

        if ($accessKey === '') {
            abort(404);
        }

        try {
            $journal = Journal::query()
                ->where('has_llm_access', true)
                ->where('llm_access_key', $accessKey)
                ->firstOrFail();
        } catch (ModelNotFoundException) {
            abort(404);
        }

        if (!$journal->canLlmRead()) {
            abort(404);
        }

        if ($permission === 'write' && !$journal->canLlmWrite()) {
            abort(403, 'LLM write access is not enabled for this journal.');
        }

        $request->attributes->add(['journal' => $journal]);

        return $next($request);
    }
}
