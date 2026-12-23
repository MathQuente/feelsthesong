<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Deezer is only asked how played a recording is; it provides no audio to the game. */
class Deezer
{
    /**
     * One attempt: whoever calls decides about pacing and retries.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(string $term): array
    {
        $response = Http::timeout(10)->get('https://api.deezer.com/search', ['q' => $term, 'limit' => 50])->throw();
        // Over the quota it answers 200 with an error inside.
        $error = $response->json('error');

        if ($error) {
            throw new RuntimeException('Deezer: '.($error['message'] ?? 'error'));
        }

        return (array) $response->json('data', []);
    }
}
