<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Support\PageMeta;
use Illuminate\Http\Request;
use Inertia\Response;

class DailyChallengeController extends Controller
{
    public function __invoke(Request $request, ?DailyChallenge $dailyChallenge = null): Response
    {
        $category = $dailyChallenge->category
            ?? (string) ($request->route()?->defaults['category'] ?? DailyChallenge::GENERAL);
        $days = fn () => DailyChallenge::where('category', $category);

        // Today's, or the last one released when the category has run out of songs.
        $challenge = $dailyChallenge
            ?? $days()->whereDate('date', '<=', today())->orderByDesc('date')->firstOrFail();

        abort_unless($challenge->isReleased(), 404);

        $date = $challenge->date->toDateString();

        $previous = $days()->whereDate('date', '<', $date)->orderByDesc('date')->first();
        $next = $days()->whereDate('date', '>', $date)->whereDate('date', '<=', today())->orderBy('date')->first();
        $number = $days()->whereDate('date', '<=', $date)->count();

        return inertia('Game', [
            // The song itself stays on the server until the round ends.
            'challenge' => [
                'id' => $challenge->id,
                'preview_url' => $challenge->song->preview_url,
                'preview_start' => $challenge->song->previewStart(),
                'date' => $date,
            ],
            'today' => today()->toDateString(),
            'category' => $category,
            'number' => $number,
            'previousId' => $previous?->id,
            'nextId' => $next?->id,
            'nextResetAt' => today()->addDay()->toIso8601String(),
        ])->withViewData('meta', $dailyChallenge
            ? PageMeta::day($category, $number)
            : PageMeta::mode('Desafio do dia', $category));
    }
}
