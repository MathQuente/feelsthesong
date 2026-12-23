<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatsDaysController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $category = (string) ($request->route()?->defaults['category'] ?? DailyChallenge::GENERAL);

        return response()->json(['days' => DailyChallenge::released($category)]);
    }
}
