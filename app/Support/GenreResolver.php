<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Replaces the catch-all genre iTunes gives to Brazilian music. */
class GenreResolver
{
    private const GENERIC = 'Brazilian';

    public static function resolve(string $genre, string $artist): string
    {
        if ($genre !== self::GENERIC) {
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
