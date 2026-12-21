<?php

declare(strict_types=1);

use App\Http\Middleware\AuthenticateMobileDevice;
use App\Http\Middleware\CheckInstanceAdministrator;
use App\Http\Middleware\CheckJournal;
use App\Http\Middleware\CheckJournalAPI;
use App\Http\Middleware\CheckJournalEntry;
use App\Http\Middleware\CheckJournalEntryAPI;
use App\Http\Middleware\CheckJournalLlmAccess;
use App\Http\Middleware\CheckMarketing;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], __DIR__ . '/../routes/llm.php');
            Route::middleware('api')->group(__DIR__ . '/../routes/mobile_agent.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'set.locale' => SetLocale::class,
            'journal' => CheckJournal::class,
            'journal.api' => CheckJournalAPI::class,
            'journal.entry' => CheckJournalEntry::class,
            'journal.entry.api' => CheckJournalEntryAPI::class,
            'journal.llm' => CheckJournalLlmAccess::class,
            'mobile.device' => AuthenticateMobileDevice::class,
            'instance.admin' => CheckInstanceAdministrator::class,
            'subscription' => CheckSubscription::class,
            'marketing' => CheckMarketing::class,
        ]);

        $middleware->redirectUsersTo(fn() => route('journal.index'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e): bool {
            if ($request->is('api/*')) {
                return true;
            }
            if ($request->is('llm/*') && !$request->isMethod('GET')) {
                return true;
            }

            return $request->expectsJson();
        });
    })->create();
