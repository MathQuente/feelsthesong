<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreGroups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SongSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim($request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '');

        if ($query === '') {
            return response()->json(['total' => 0, 'results' => []]);
        }

        $category = $request->string('category')->value();
        $category = in_array($category, DailyChallenge::CATEGORIES, true) ? $category : DailyChallenge::GENERAL;
        // In animes and games only the work is guessed, so tracks are neither searched nor shown.
        $isWork = $category !== DailyChallenge::GENERAL;
        $columns = $isWork ? ['work', 'work_aliases'] : ['title', 'artist'];

        $matches = Song::guessable($category)
            ->inGroup(GenreGroups::from($request, $category))
            ->matching($columns, $query)
            ->select('id', 'title', 'artist', 'work');

        if ($isWork) {
            $works = $matches->orderBy('work')->get()->unique('work')->values();

            return response()->json([
                'total' => $works->count(),
                'results' => $works->take(50)->map->only(['id', 'work']),
            ]);
        }

        // The same song often comes on a few compilations: it is one answer.
        $songs = $matches->orderBy('title')->orderBy('id')->get()->unique(
            fn (Song $song) => Str::lower($song->title.'|'.$song->artist),
        )->values();

        return response()->json([
            'total' => $songs->count(),
            'results' => $songs->take(50),
        ]);
    }
}
