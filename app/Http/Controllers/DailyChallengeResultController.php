<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Support\DailyResults;
use App\Support\RoundJudge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Told once by the browser when a round of the daily game ends. */
class DailyChallengeResultController extends Controller
{
    public function __invoke(Request $request, DailyChallenge $dailyChallenge): JsonResponse
    {
        abort_unless($dailyChallenge->isReleased(), 404);

        $guesses = $request->validate(RoundJudge::RULES)['guesses'] ?? [];
        $state = RoundJudge::judge($dailyChallenge->song, $guesses);

        abort_if($state['status'] === 'playing', 422);

        // Whoever is signed in runs the panel, and testing the game must not count.
        $counted = $request->user() === null;

        if ($counted) {
            // The judge counts the misses before the right guess.
            DailyResults::record($dailyChallenge, $state['status'] === 'won' ? $state['attempts'] + 1 : DailyResults::LOST);
        }

        return response()->json(['counted' => $counted]);
    }
}
