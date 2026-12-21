<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Replaces the catch-all genres iTunes gives to Brazilian and older catalogue music. */
class GenreResolver
{
    /** iTunes files songs it cannot place under these, e.g. Raul Seixas as Pop. */
    private const GENERIC = ['Brazilian', 'Pop'];

    public static function resolve(string $genre, string $artist): string
    {
        if (! in_array($genre, self::GENERIC, true)) {
            return $genre;
        }

        $artist = self::plain($artist);
        $found = $genre;
        $longest = 0;

        foreach (config('itunes.import_terms', []) as $configured => $terms) {
            foreach ($terms as $term) {
                $term = self::plain($term);

                // Whole words only, so "Iza" does not match "Luiza".
                if (strlen($term) > $longest && str_contains($artist, $term)) {
                    $found = $configured;
                    $longest = strlen($term);
                }
            }
        }

        return $found;
    }

    private static function plain(string $value): string
    {
        $words = preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value)));

        return ' '.trim((string) $words).' ';
    }
}
