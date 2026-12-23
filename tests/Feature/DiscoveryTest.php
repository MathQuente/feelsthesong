<?php

use App\Models\Song;
use App\Support\Discovery\AnimeSource;
use App\Support\Discovery\GameSource;
use App\Support\Discovery\GeneralSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
});

function catalogued(array $columns): Song
{
    return Song::create($columns + [
        'itunes_id' => random_int(1, 999999999), 'title' => 'T', 'artist' => 'A', 'album' => 'A', 'genre' => 'Rock',
        'length' => 200, 'release_date' => '1990-01-01', 'preview_url' => 'https://example.com/a', 'category' => 'geral',
    ]);
}

it('offers the well played songs of a catalogue artist and of one alike', function () {
    catalogued(['artist' => 'Skank']);
    $track = fn (string $title, int $rank) => ['title' => $title, 'rank' => $rank, 'album' => ['title' => 'Disco']];
    Http::fake([
        'api.deezer.com/search/artist*' => Http::response(['data' => [['id' => 1, 'name' => 'Skank']]]),
        'api.deezer.com/artist/1/related*' => Http::response(['data' => [['id' => 2, 'name' => 'Jota Quest']]]),
        'api.deezer.com/artist/1/top*' => Http::response(['data' => [$track('Famosa', 900_000), $track('Pouco Tocada', 10), $track('Famosa (Ao Vivo)', 800_000)]]),
        'api.deezer.com/artist/2/top*' => Http::response(['data' => [$track('Um', 300_000), $track('Dois', 300_000), $track('Três', 300_000)]]),
    ]);

    $batches = iterator_to_array((new GeneralSource)->batches(), false);

    expect($batches[0]['lines'])->toBe(['Skank - Famosa'])
        ->and($batches[1]['lines'])->toHaveCount(2)
        ->and($batches[1]['lines'][0])->toStartWith('Jota Quest - ');
});

it('skips an artist Deezer does not know by that name', function () {
    catalogued(['artist' => 'Skank']);
    Http::fake(['api.deezer.com/search/artist*' => Http::response(['data' => [['id' => 9, 'name' => 'Skank Cover Band']]])]);

    expect(iterator_to_array((new GeneralSource)->batches(), false))->toBe([]);
});

it('offers only the official soundtrack of the same game by its composers', function () {
    catalogued(['category' => 'games', 'work' => 'Hollow Knight', 'artist' => 'Christopher Larkin', 'details' => ['platform' => 'PC', 'opening' => 'x']]);
    $track = fn (string $name, string $artist, string $album) => ['trackName' => $name, 'artistName' => $artist, 'collectionName' => $album];
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [
        $track('Greenpath', 'Christopher Larkin', 'Hollow Knight (Original Soundtrack)'),
        $track('Lace', 'Christopher Larkin', 'Hollow Knight: Silksong (Original Soundtrack)'),
        $track('Hornet', 'Geek Music', 'Hollow Knight (Original Soundtrack)'),
        $track('Dirtmouth', 'Christopher Larkin', 'Hollow Knight Piano Collections'),
    ]])]);

    $batches = iterator_to_array((new GameSource)->batches(), false);

    expect($batches[0]['lines'])->toBe(['Christopher Larkin - Greenpath'])
        ->and($batches[0]['work']['work'])->toBe('Hollow Knight')
        ->and($batches[0]['work']['details'])->toBe(['platform' => 'PC']);
});

it('offers openings and endings of popular anime, keeping the catalogue name of a known one', function () {
    catalogued(['category' => 'animes', 'work' => 'Ataque dos Titãs', 'work_aliases' => ['Attack on Titan'], 'work_year' => 2013, 'details' => ['episodes' => '89', 'opening' => 'Abertura 1']]);
    // Known too, so only being a later season keeps it out.
    catalogued(['category' => 'animes', 'work' => 'Segunda Temporada']);
    $anime = fn (int $id, string $title, array $edges = []) => ['id' => $id, 'title' => ['english' => $title, 'romaji' => null], 'relations' => ['edges' => $edges]];
    $theme = fn (string $type, ?int $sequence, string $title) => ['type' => $type, 'sequence' => $sequence, 'song' => ['title' => ['romaji' => $title], 'performances' => [['artist' => ['name' => ['main' => 'Banda']]]]]];
    Http::fake([
        'graphql.anilist.co*' => Http::sequence()->push(['data' => ['Page' => ['media' => [
            $anime(1, 'Attack on Titan'),
            $anime(2, 'Segunda Temporada', [['relationType' => 'PREQUEL', 'node' => ['type' => 'ANIME', 'format' => 'TV']]]),
        ]]]])->whenEmpty(Http::response(['data' => ['Page' => ['media' => []]]])),
        'graphql.animethemes.moe*' => Http::response(['data' => ['findAnimeByExternalSite' => [['animethemes' => [$theme('OP', null, 'Um'), $theme('ED', 2, 'Dois')]]]]]),
    ]);

    $batches = iterator_to_array((new AnimeSource)->batches(), false);
    $openings = array_combine($batches[0]['lines'], $batches[0]['openings']);

    expect($batches)->toHaveCount(1)
        ->and($openings)->toEqual(['Banda - Um' => 'Abertura 1', 'Banda - Dois' => 'Encerramento 2'])
        ->and($batches[0]['work']['work'])->toBe('Ataque dos Titãs')
        ->and($batches[0]['work']['details'])->toBe(['episodes' => '89']);
});

it('waits when iTunes asks and goes on to the next game', function () {
    catalogued(['category' => 'games', 'work' => 'Hollow Knight', 'artist' => 'Christopher Larkin']);
    catalogued(['category' => 'games', 'work' => 'Celeste', 'artist' => 'Lena Raine']);
    Http::fake(['itunes.apple.com/*' => Http::sequence()
        ->push('', 429)
        ->push(['results' => [
            ['trackName' => 'A', 'artistName' => 'Christopher Larkin, Lena Raine', 'collectionName' => 'Hollow Knight (Original Soundtrack)'],
            ['trackName' => 'B', 'artistName' => 'Christopher Larkin, Lena Raine', 'collectionName' => 'Celeste (Original Soundtrack)'],
        ]]),
    ]);

    expect(iterator_to_array((new GameSource)->batches(), false))->toHaveCount(1);
    Sleep::assertSlept(fn ($time) => (int) $time->totalSeconds === 60, 1);
});

it('stops asking about games when iTunes keeps refusing', function () {
    foreach (range(1, 6) as $i) {
        catalogued(['category' => 'games', 'work' => "Jogo {$i}", 'artist' => 'A']);
    }
    Http::fake(['itunes.apple.com/*' => Http::response('', 403)]);

    expect(iterator_to_array((new GameSource)->batches(), false))->toBe([]);
    Http::assertSentCount(4);
});
