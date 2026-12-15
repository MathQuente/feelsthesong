<?php

namespace App\Http\Controllers;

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

        $matches = Song::playable()
            ->where(fn ($songs) => $songs
                ->where('title', 'like', "%{$query}%")
                ->orWhere('artist', 'like', "%{$query}%"))
            ->select('id', 'title', 'artist');

        return response()->json([
            'total' => $matches->count(),
            'results' => $matches->orderBy('title')->limit(50)->get(),
        ]);
    }
}
