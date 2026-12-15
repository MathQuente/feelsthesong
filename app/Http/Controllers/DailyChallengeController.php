<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use Inertia\Response;

class DailyChallengeController extends Controller
{
    public function __invoke(?DailyChallenge $dailyChallenge = null): Response
    {
        $challenge = $dailyChallenge
            ?? DailyChallenge::whereDate('date', today())->firstOrFail();

        abort_unless($challenge->isReleased(), 404);

        $date = $challenge->date->toDateString();

        $previous = DailyChallenge::whereDate('date', '<', $date)->orderByDesc('date')->first();
        $next = DailyChallenge::whereDate('date', '>', $date)->whereDate('date', '<=', today())->orderBy('date')->first();

        return inertia('Game', [
            // The song itself stays on the server until the round ends.
            'challenge' => [
                'id' => $challenge->id,
                'preview_url' => $challenge->song->preview_url,
            ],
            'previousId' => $previous?->id,
            'nextId' => $next?->id,
            'nextResetAt' => today()->addDay()->toIso8601String(),
        ]);
    }
}
