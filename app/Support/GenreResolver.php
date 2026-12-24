<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Replaces the catch-all genres iTunes gives to Brazilian and older catalogue music. */
class GenreResolver
{
    /** iTunes files songs it cannot place under these, e.g. Raul Seixas as Pop. */
    private const GENERIC = ['Brazilian', 'Pop'];

    /** "World music" says nothing about how a song sounds. */
    public const WORLD = ['Worldwide', 'Worldbeat', 'World', 'World Music', 'Música do mundo'];

    /** The artists iTunes files under it, with what they play. */
    public const WORLD_ARTISTS = [
        'Os Paralamas do Sucesso' => 'Rock', 'Charlie Brown Jr.' => 'Rock', 'Legião Urbana' => 'Rock', 'Titãs' => 'Rock', 'Jota Quest & Maria Gadú' => 'Rock',
        'Trio Nordestino' => 'Forró', 'Elba Ramalho' => 'Forró', 'Jackson do Pandeiro' => 'Forró', 'Limão Com Mel' => 'Forró',
        'Clara Nunes' => 'Samba', 'Benito Di Paula' => 'Samba',
        'Almir Guineto' => 'Pagode', 'Hits do Pagode' => 'Pagode',
        'Michel Teló' => 'Sertanejo',
        'Ara Ketu' => 'Axé',
        'Miguel Xavier' => 'Fado', 'Fernanda Maria' => 'Fado',
        'Tz da Coronel, MC Ryan SP & Kayblack' => 'Funk',
    ];

    /** A world music genre replaced by the artist's own, when it is known. */
    public static function ofWorld(string $genre, string $artist): string
    {
        return in_array($genre, self::WORLD, true) ? self::WORLD_ARTISTS[$artist] ?? $genre : $genre;
    }

    public static function resolve(string $genre, string $artist): string
    {
        $genre = self::ofWorld($genre, $artist);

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
