<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Support\RoundJudge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DailyChallengeStateController extends Controller
{
    public function __invoke(Request $request, DailyChallenge $dailyChallenge): JsonResponse
    {
        abort_unless($dailyChallenge->isReleased(), 404);

        $guesses = $request->validate(RoundJudge::RULES)['guesses'] ?? [];

        return response()->json(RoundJudge::judge($dailyChallenge->song, $guesses));
    }
}
