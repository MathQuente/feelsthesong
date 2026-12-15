<?php

namespace App\Support;

use Illuminate\Support\Str;

class ArtistMatcher
{
    /**
     * Checks whether a track's artist name plausibly matches the search term
     * that was used to find it (guards against iTunes returning an unrelated
     * track just because its title/keywords match the term).
     */
    public static function matches(string $term, string $artistName): bool
    {
        $normalizedTerm = self::normalize($term);
        $normalizedArtist = self::normalize($artistName);

        if ($normalizedTerm === '' || $normalizedArtist === '') {
            return false;
        }

        if (str_contains($normalizedArtist, $normalizedTerm) || str_contains($normalizedTerm, $normalizedArtist)) {
            return true;
        }

        similar_text($normalizedTerm, $normalizedArtist, $percent);

        return $percent >= 60.0;
    }

    private static function normalize(string $value): string
    {
        $value = strtolower(Str::ascii($value));
        $value = preg_replace('/[^a-z0-9\s]/', ' ', $value);
        $value = preg_replace('/\s+/', ' ', $value);

        $words = array_filter(explode(' ', trim($value)), fn (string $word) => ! in_array($word, ['', 'e', 'and', '&'], true));

        return implode(' ', $words);
    }
}
