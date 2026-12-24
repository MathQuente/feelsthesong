<?php

namespace App\Support;

use App\Models\Song;
use Closure;
use Illuminate\Support\Collection;

/** Orders songs so that neighbouring days differ in genre and artist. */
class ScheduleSpacer
{
    public const GENRE_GAP = 3;

    public const ARTIST_GAP = 14;

    // iTunes names the same style in several ways.
    private const GROUPS = [
        'rap' => ['Rap', 'Hip-Hop/Rap', 'Hip-Hop'],
        'gospel' => ['Christian', 'Gospel', 'Christian & Gospel', 'Inspirational'],
        'latin' => ['Latin', 'Urbano latino', 'Pop Latino', 'Latin Urban'],
        'electronic' => ['Dance', 'Electronic', 'Electronica', 'House', 'Techno', 'Eletrônica'],
        'funk' => ['Funk', 'Baile Funk'],
        'rock' => ['Rock', 'Alternative', 'Hard Rock', 'Metal', 'Pop/Rock'],
        'samba' => ['Samba', 'Pagode'],
        'soul' => ['R&B/Soul', 'Soul'],
    ];

    public static function group(string $genre): string
    {
        foreach (self::GROUPS as $group => $genres) {
            if (in_array($genre, $genres, true)) {
                return $group;
            }
        }

        return $genre;
    }

    /**
     * @param  Collection<int, Song>  $songs
     * @param  (Closure(Song): string)|null  $groupBy  what neighbouring days must not repeat
     * @param  Collection<int, Song>|null  $previous  songs already on the days just before, the closest last
     * @return Collection<int, Song>
     */
    public static function order(Collection $songs, ?Closure $groupBy = null, ?Collection $previous = null): Collection
    {
        $groupBy ??= fn (Song $song) => self::group($song->genre);

        // Spread each genre evenly over the whole period before fixing neighbours.
        $queue = $songs->shuffle()
            ->groupBy($groupBy)
            ->flatMap(fn (Collection $group) => $group->values()->map(
                fn (Song $song, int $i) => [$song, ($i + mt_rand() / mt_getrandmax()) / $group->count()],
            ))
            ->sortBy(fn (array $entry) => $entry[1])
            ->map(fn (array $entry) => $entry[0])
            ->values()
            ->all();

        $ordered = [];
        $previous ??= collect();
        $genres = $previous->map($groupBy)->all();
        $artists = $previous->pluck('artist')->all();

        while ($queue !== []) {
            $recentGenres = array_slice($genres, -self::GENRE_GAP);
            $recentArtists = array_slice($artists, -self::ARTIST_GAP);
            $pick = null;
            $fallback = null;

            foreach ($queue as $index => $song) {
                if (in_array($groupBy($song), $recentGenres, true)) {
                    continue;
                }

                $fallback ??= $index;

                // A blank artist is unknown, not one artist.
                if ($song->artist === '' || ! in_array($song->artist, $recentArtists, true)) {
                    $pick = $index;
                    break;
                }
            }

            $song = array_splice($queue, $pick ?? $fallback ?? 0, 1)[0];
            $ordered[] = $song;
            $genres[] = $groupBy($song);
            $artists[] = $song->artist;
        }

        return collect($ordered);
    }
}
