<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing\Features;

use App\Helpers\ModuleCatalog;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

final class FeaturesController extends Controller
{
    public function index(): View
    {
        return view('marketing.features.modules', [
            'categories' => ModuleCatalog::categories(),
            'modules' => ModuleCatalog::catalogWithSchema(),
        ]);
    }
}
