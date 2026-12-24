<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Support\PageMeta;
use Illuminate\Http\Request;
use Inertia\Response;

class DailyChallengeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Read by name: the category default is a route parameter too, and would fill an argument.
        $asked = $request->route('number');
        $category = (string) ($request->route('category') ?? DailyChallenge::GENERAL);
        $days = fn () => DailyChallenge::where('category', $category)->released();

        // Today's, or the last one released when the category has run out of songs.
        $total = $days()->count();
        $number = is_string($asked) ? (int) $asked : $total;

        $challenge = $days()->orderBy('date')->skip($number - 1)->firstOrFail();

        $was = DailyChallenge::formerIds($category, $days()->where('song_id', $challenge->song_id)->orderBy('date')->get());

        return inertia('Game', [
            // The song itself stays on the server until the round ends.
            'challenge' => [
                'id' => $challenge->id,
                'preview_url' => $challenge->song->preview_url,
                'preview_start' => $challenge->song->previewStart(),
                'date' => $challenge->date->toDateString(),
                'was' => $was[$challenge->id] ?? [],
            ],
            'today' => today()->toDateString(),
            'category' => $category,
            'number' => $number,
            'previousNumber' => $number > 1 ? $number - 1 : null,
            'nextNumber' => $number < $total ? $number + 1 : null,
            'nextResetAt' => today()->addDay()->toIso8601String(),
        ])->withViewData('meta', $asked !== null
            ? PageMeta::day($category, $number)
            : PageMeta::mode('Desafio do dia', $category));
    }
}
