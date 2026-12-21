<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Support\PageMeta;
use Illuminate\Http\Request;
use Inertia\Response;

class DailyChallengeDaysController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $category = (string) ($request->route()?->defaults['category'] ?? DailyChallenge::GENERAL);

        return inertia('Days', [
            'category' => $category,
            'days' => DailyChallenge::released($category)->all(),
        ])->withViewData('meta', PageMeta::mode('Dias anteriores', $category));
    }
}
