<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DailyChallengeStateController extends Controller
{
    private const MAX_ATTEMPTS = 6;

    /**
     * Stateless: the client sends every guess so far (empty for a skip) and
     * gets back only what those guesses unlock.
     */
    public function __invoke(Request $request, DailyChallenge $dailyChallenge): JsonResponse
    {
        abort_unless($dailyChallenge->isReleased(), 404);

        $guesses = $request->validate([
            'guesses' => ['array', 'max:'.self::MAX_ATTEMPTS],
            'guesses.*' => ['nullable', 'string', 'max:600'],
        ])['guesses'] ?? [];

        $song = $dailyChallenge->song;
        $attempts = 0;
        $near = [];
        $siblings = $song->franchiseSiblings();
        $status = 'playing';

        foreach (array_values($guesses) as $guess) {
            if ($song->isNamedBy((string) $guess)) {
                $status = 'won';
                break;
            }

            $near[] = match (true) {
                $siblings->contains(fn (Song $other) => $other->isFromAnime((string) $guess)) => 'franchise',
                $song->sharesArtistWith((string) $guess) => 'artist',
                default => null,
            };
            $attempts++;
        }

        if ($status === 'playing' && $attempts >= self::MAX_ATTEMPTS) {
            $status = 'lost';
        }

        return response()->json([
            'status' => $status,
            'attempts' => $attempts,
            'near' => $near,
            'hints' => array_slice($song->hints(), 0, $attempts),
            'song' => $status === 'playing' ? null : $this->reveal($song),
        ]);
    }

    /** @return array<string, mixed> */
    private function reveal(Song $song): array
    {
        $anime = $song->anime ? [
            'anime' => $song->anime,
            'genre' => $song->anime_genre,
            'year' => $song->anime_year,
            'status' => $song->anime_status,
            'episodes' => $song->anime_episodes,
            'opening' => $song->anime_opening,
        ] : [];

        return $anime + $song->only(['title', 'artist', 'artwork_url']) + [
            'album' => $song->albumName(),
            'genre' => GenreLabel::for($song->genre),
            'year' => $song->releaseYear(),
        ];
    }
}
