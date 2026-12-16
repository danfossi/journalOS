<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Modules\PeopleTags;

use App\Actions\ResetPeopleTagsData;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PeopleTagsResetController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $entry = $request->attributes->get('journal_entry');

        new ResetPeopleTagsData(
            user: Auth::user(),
            entry: $entry,
        )->execute();

        return to_route('journal.entry.edit', [
            'slug' => $entry->journal->slug,
            'year' => $entry->year,
            'month' => $entry->month,
            'day' => $entry->day,
        ])->with('status', __('Changes saved'));
    }
}
