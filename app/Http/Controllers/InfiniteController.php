<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreGroups;
use App\Support\PageMeta;
use App\Support\RoundJudge;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Inertia\Response;

/** The endless game: random songs of a mode, one after another. */
class InfiniteController extends Controller
{
    /** How many of the last songs are not drawn again. */
    private const REMEMBERED = 50;

    private const TOKEN_PREFIX = 'infinite:';

    public function show(Request $request): Response
    {
        $category = (string) ($request->route()?->defaults['category'] ?? DailyChallenge::GENERAL);
        $genre = GenreGroups::from($request, $category);

        return inertia('Infinite', [
            'category' => $category,
            'genre' => $genre,
            'genres' => $category === DailyChallenge::GENERAL ? GenreGroups::options($genre) : [],
        ])->withViewData('meta', PageMeta::mode('Modo infinito', $category));
    }

    public function next(Request $request): JsonResponse
    {
        $category = $request->string('category')->value();
        $category = in_array($category, DailyChallenge::CATEGORIES, true) ? $category : DailyChallenge::GENERAL;

        $genre = GenreGroups::from($request, $category);
        // A dash, not a dot: a dot would nest the genre inside the list of the whole mode.
        $key = "infinite.{$category}".($genre ? "-{$genre}" : '');
        // A new run may hear any song again.
        $recent = $request->boolean('restart') ? [] : (array) $request->session()->get($key, []);
        $pool = Song::playable($category)->inGroup($genre);
        $count = $pool->count();
        // A small mode can only skip as many as leave one song to draw.
        $window = max(0, min(self::REMEMBERED, $count - 1));
        $skip = $window > 0 ? array_slice($recent, -$window) : [];

        $song = $pool->whereNotIn('id', $skip)->inRandomOrder()->first();

        if ($song === null) {
            return response()->json(['token' => null, 'preview_url' => null]);
        }

        $request->session()->put($key, array_slice([...$recent, $song->id], -self::REMEMBERED));

        return response()->json([
            // Encrypted: the search results carry ids next to titles, so a bare id would be the answer.
            'token' => Crypt::encryptString(self::TOKEN_PREFIX.$song->id),
            'preview_url' => $song->preview_url,
            'preview_start' => $song->previewStart(),
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        $guesses = $request->validate(RoundJudge::RULES)['guesses'] ?? [];

        try {
            $value = Crypt::decryptString($request->string('token')->value());
        } catch (DecryptException) {
            abort(404);
        }

        abort_unless(Str::startsWith($value, self::TOKEN_PREFIX), 404);

        return response()->json(RoundJudge::judge(Song::findOrFail((int) Str::after($value, self::TOKEN_PREFIX)), $guesses));
    }
}
