<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Helpers\LlmModuleSchema;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalSchemaController extends Controller
{
    public function show(Request $request): Response|JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $baseUrl = url('/');

        if ($request->expectsJson()) {
            return response()->json([
                'data' => LlmModuleSchema::describeForJournal($journal, $baseUrl),
            ], 200);
        }

        return response(LlmModuleSchema::toMarkdown($journal, $baseUrl), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
        ]);
    }
}
