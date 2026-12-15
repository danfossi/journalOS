<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing\Docs;

use App\Enums\BookStatus;
use App\Helpers\LlmModuleSchema;
use App\Helpers\ModuleCatalog;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

final class LlmController extends Controller
{
    public function index(): View
    {
        $modules = [];

        foreach (LlmModuleSchema::definitions() as $key => $definition) {
            $modules[$key] = [
                'label' => ModuleCatalog::labelFor($key),
                'required' => $definition['required'],
                'aliases' => $definition['aliases'],
                'fields' => $definition['fields'],
            ];
        }

        return view('marketing.docs.llm', [
            'modules' => $modules,
            'bookStatuses' => array_map(
                static fn(BookStatus $status): string => $status->value,
                BookStatus::cases(),
            ),
        ]);
    }
}
