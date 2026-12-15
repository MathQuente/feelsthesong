<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SongSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if ($query === '') {
            return response()->json(['total' => 0, 'results' => []]);
        }

        $category = $request->string('category')->value();
        $category = in_array($category, DailyChallenge::CATEGORIES, true) ? $category : DailyChallenge::GENERAL;
        // In games only the game is guessed, so tracks are neither searched nor shown.
        $columns = match ($category) {
            DailyChallenge::GENERAL => ['title', 'artist'],
            DailyChallenge::GAMES => ['work', 'work_aliases'],
            default => ['title', 'artist', 'work', 'work_aliases'],
        };

        $matches = Song::playable($category)
            ->whereAny($columns, 'like', "%{$query}%")
            ->select('id', 'title', 'artist', 'work');

        if ($category === DailyChallenge::GAMES) {
            $games = $matches->orderBy('work')->get()->unique('work')->values();

            return response()->json([
                'total' => $games->count(),
                'results' => $games->take(50)->map->only(['id', 'work']),
            ]);
        }

        return response()->json([
            'total' => $matches->count(),
            'results' => $matches->orderBy('work')->orderBy('title')->limit(50)->get(),
        ]);
    }
}
