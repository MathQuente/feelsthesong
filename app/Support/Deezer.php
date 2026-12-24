<?php

namespace App\Support;

use App\Models\Song;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Deezer says how played a recording is and who sounds alike; it provides no audio to the game. */
class Deezer
{
    /**
     * One attempt: whoever calls decides about pacing and retries.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(string $term): array
    {
        return self::data('search', ['q' => $term, 'limit' => 50]);
    }

    /**
     * Only an artist of that very name: a similar one would bring someone else's songs.
     *
     * @return array<string, mixed>|null
     */
    public static function artist(string $name): ?array
    {
        return array_find(
            self::data('search/artist', ['q' => $name, 'limit' => 5]),
            fn (array $artist) => VersionPicker::fold($artist['name']) === VersionPicker::fold($name),
        );
    }

    /** @return array<int, array<string, mixed>> */
    public static function related(int $artist): array
    {
        return self::data("artist/{$artist}/related", ['limit' => 20]);
    }

    /**
     * The most played tracks of the artist, without live takes, remixes and the like.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function top(int $artist, int $limit = 10): array
    {
        return array_values(array_filter(
            self::data("artist/{$artist}/top", ['limit' => $limit]),
            fn (array $track) => ! Song::isAlternateVersion($track['title'], $track['album']['title'] ?? '', true),
        ));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    private static function data(string $path, array $query): array
    {
        $response = Http::timeout(10)->get("https://api.deezer.com/{$path}", $query)->throw();
        // Over the quota it answers 200 with an error inside.
        $error = $response->json('error');

        if ($error) {
            throw new RuntimeException('Deezer: '.($error['message'] ?? 'error'));
        }

        return (array) $response->json('data', []);
    }
}
