<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing\Docs\Modules;

use App\Helpers\ModuleCatalog;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

final class ModulesController extends Controller
{
    public function index(): View
    {
        return view('marketing.docs.modules.index', [
            'categories' => ModuleCatalog::categories(),
            'modules' => ModuleCatalog::catalogWithSchema(),
        ]);
    }
}
