<?php

namespace App\Support;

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

    /** @return array<string, mixed>|null the first artist by that name */
    public static function artist(string $name): ?array
    {
        return self::data('search/artist', ['q' => $name, 'limit' => 1])[0] ?? null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function related(int $artist): array
    {
        return self::data("artist/{$artist}/related", ['limit' => 20]);
    }

    /** @return array<int, array<string, mixed>> the most played tracks of the artist */
    public static function top(int $artist): array
    {
        return self::data("artist/{$artist}/top", ['limit' => 10]);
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
