<?php

declare(strict_types=1);

use App\Http\Controllers\Llm;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:60,1', 'journal.llm'])->group(function (): void {
    Route::match(['get', 'post', 'delete'], 'llm/{accessKey}/mcp', [Llm\McpController::class, 'handle'])
        ->name('llm.mcp');

    Route::get('llm/{accessKey}/search', [Llm\JournalSearchController::class, 'index'])
        ->name('llm.journal.search');
    Route::get('llm/{accessKey}/stats', [Llm\JournalStatsController::class, 'show'])
        ->name('llm.journal.stats');

    Route::get('llm/{accessKey}', [Llm\JournalSchemaController::class, 'show'])
        ->name('llm.journal.schema');

    Route::get('llm/{accessKey}/{year}/{month}/{day}', [Llm\JournalEntryController::class, 'show'])
        ->whereNumber(['year', 'month', 'day'])
        ->name('llm.journal.entry.show');
    Route::get('llm/{accessKey}/{year}/{month}', [Llm\JournalEntryMonthController::class, 'index'])
        ->whereNumber(['year', 'month'])
        ->name('llm.journal.month.show');
    Route::get('llm/{accessKey}/{year}', [Llm\JournalEntryYearController::class, 'index'])
        ->whereNumber('year')
        ->name('llm.journal.year.show');
});

Route::middleware(['throttle:60,1', 'journal.llm:write'])->group(function (): void {
    Route::post('llm/{accessKey}/bulk', [Llm\JournalBulkController::class, 'store'])
        ->name('llm.journal.bulk');

    Route::match(['put', 'post'], 'llm/{accessKey}/{year}/{month}/{day}', [Llm\JournalEntryController::class, 'update'])
        ->whereNumber(['year', 'month', 'day'])
        ->name('llm.journal.entry.update');

    Route::match(['put', 'post'], 'llm/{accessKey}/{year}/{month}/{day}/notes', [Llm\JournalEntryNotesController::class, 'update'])
        ->name('llm.journal.entry.notes.update');
    Route::delete('llm/{accessKey}/{year}/{month}/{day}/notes', [Llm\JournalEntryNotesController::class, 'destroy'])
        ->name('llm.journal.entry.notes.destroy');

    Route::match(['put', 'post'], 'llm/{accessKey}/{year}/{month}/{day}/modules/{module}', [Llm\JournalEntryModuleController::class, 'update'])
        ->name('llm.journal.entry.module.update');
    Route::delete('llm/{accessKey}/{year}/{month}/{day}/modules/{module}', [Llm\JournalEntryModuleController::class, 'destroy'])
        ->name('llm.journal.entry.module.destroy');
});
