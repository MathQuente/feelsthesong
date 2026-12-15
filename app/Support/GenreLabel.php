<?php

namespace App\Support;

/**
 * Portuguese names for display. The database keeps the iTunes names, which the
 * import and the schedule grouping rely on. Unlisted genres are already used as
 * they are in Portuguese (Pop, Rock, Rap, K-Pop, Funk...).
 */
class GenreLabel
{
    private const LABELS = [
        'Alternative' => 'Alternativo',
        'African' => 'Africana',
        'Adult Contemporary' => 'Adulto contemporâneo',
        'Anime' => 'Animê',
        'Brazilian' => 'Brasileira',
        'Children\'s Music' => 'Infantil',
        'Christian' => 'Cristã',
        'CCM' => 'Cristã contemporânea',
        'Christmas: Classic' => 'Natal: clássicos',
        'Christmas: Pop' => 'Natal: pop',
        'Classical' => 'Clássica',
        'Classical Crossover' => 'Crossover clássico',
        'Contemporary Latin' => 'Latina contemporânea',
        'Contemporary R&B' => 'R&B contemporâneo',
        'Electronic' => 'Eletrônica',
        'Electronica' => 'Eletrônica',
        'Holiday' => 'Natalina',
        'Indian Pop' => 'Pop indiano',
        'Inspirational' => 'Inspiracional',
        'Islamic' => 'Islâmica',
        'Korean Hip-Hop' => 'Hip-hop coreano',
        'Latin' => 'Latina',
        'Latin Jazz' => 'Jazz latino',
        'Latin Rap' => 'Rap latino',
        'Música Mexicana' => 'Música mexicana',
        'Pop Latino' => 'Pop latino',
        'Praise & Worship' => 'Louvor e adoração',
        'Regional Indian' => 'Regional indiana',
        'Rock y Alternativo' => 'Rock e alternativo',
        'Singer/Songwriter' => 'Cantor e compositor',
        'Soundtrack' => 'Trilha sonora',
        'Spoken Word' => 'Poesia falada',
        'Traditional Folk' => 'Folk tradicional',
        'UK Hip-Hop' => 'Hip-hop britânico',
        'Worldbeat' => 'Música do mundo',
        'Worldwide' => 'Música do mundo',
    ];

    public static function for(string $genre): string
    {
        return self::LABELS[$genre] ?? $genre;
    }
}
