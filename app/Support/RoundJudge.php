<?php

namespace App\Support;

use App\Models\Song;

/**
 * Judges a round from every guess so far (empty for a skip) and returns only what
 * those guesses unlock. Stateless, shared by the daily and the endless games.
 */
class RoundJudge
{
    public const MAX_ATTEMPTS = 6;

    public const RULES = [
        'guesses' => ['array', 'max:'.self::MAX_ATTEMPTS],
        'guesses.*' => ['nullable', 'string', 'max:600'],
    ];

    /**
     * @param  array<int|string, mixed>  $guesses
     * @return array<string, mixed>
     */
    public static function judge(Song $song, array $guesses): array
    {
        $attempts = 0;
        $near = [];
        // Loaded only on the first miss: a round won at once needs neither.
        $siblings = null;
        $tracks = null;
        $status = 'playing';

        foreach (array_values($guesses) as $guess) {
            // A round saved in a browser may carry a name as it was stored before.
            $guess = PlainText::clean((string) $guess);

            if ($song->isNamedBy($guess)) {
                $status = 'won';
                break;
            }

            $siblings ??= $song->franchiseSiblings();
            // A guess naming only the anime or game carries no artist, so it comes from its tracks.
            $tracks ??= $song->work
                ? Song::where('category', $song->category)->get(['title', 'artist', 'work', 'work_aliases'])
                : collect();

            $near[] = match (true) {
                $siblings->contains(fn (Song $other) => $other->isFromWork($guess)) => 'franchise',
                $song->sharesArtistWith($guess),
                $tracks->contains(fn (Song $other) => $other->isFromWork($guess)
                    && $song->sharesArtistWith("{$other->title} - {$other->artist}")) => 'artist',
                default => null,
            };
            $attempts++;
        }

        if ($status === 'playing' && $attempts >= self::MAX_ATTEMPTS) {
            $status = 'lost';
        }

        return [
            'status' => $status,
            'attempts' => $attempts,
            'near' => $near,
            'hints' => array_slice($song->hints(), 0, $attempts),
            'song' => $status === 'playing' ? null : self::reveal($song),
        ];
    }

    /** @return array<string, mixed> */
    public static function reveal(Song $song): array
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
            // Anime and game tracks come from the US store, and many are not sold in Brazil.
            'apple_url' => $song->itunes_id ? 'https://music.apple.com/'.($song->work ? 'us' : 'br')."/song/{$song->itunes_id}" : null,
        ];
    }
}
