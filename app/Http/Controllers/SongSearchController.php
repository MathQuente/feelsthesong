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

        $category = $request->query('category') === DailyChallenge::ANIMES ? DailyChallenge::ANIMES : DailyChallenge::GENERAL;
        $columns = $category === DailyChallenge::ANIMES ? ['title', 'artist', 'anime', 'anime_aliases'] : ['title', 'artist'];

        $matches = Song::playable($category)
            ->whereAny($columns, 'like', "%{$query}%")
            ->select('id', 'title', 'artist', 'anime');

        return response()->json([
            'total' => $matches->count(),
            'results' => $matches->orderBy('anime')->orderBy('title')->limit(50)->get(),
        ]);
    }
}
