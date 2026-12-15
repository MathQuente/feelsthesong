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
        // A game guess carries no composer, so it comes from the guessed game's tracks.
        $games = $song->category === DailyChallenge::GAMES
            ? Song::where('category', $song->category)->get()
            : collect();
        $status = 'playing';

        foreach (array_values($guesses) as $guess) {
            if ($song->isNamedBy((string) $guess)) {
                $status = 'won';
                break;
            }

            $near[] = match (true) {
                $siblings->contains(fn (Song $other) => $other->isFromWork((string) $guess)) => 'franchise',
                $song->sharesArtistWith((string) $guess),
                $games->contains(fn (Song $other) => $other->isFromWork((string) $guess)
                    && $song->sharesArtistWith("{$other->title} — {$other->artist}")) => 'artist',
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
        $work = $song->work ? [
            'category' => $song->category,
            'work' => $song->work,
            'genre' => $song->work_genre,
            'year' => $song->work_year,
        ] + ($song->details ?? []) : [];

        return $work + $song->only(['title', 'artist', 'artwork_url']) + [
            'album' => $song->albumName(),
            'genre' => GenreLabel::for($song->genre),
            'year' => $song->releaseYear(),
        ];
    }
}
