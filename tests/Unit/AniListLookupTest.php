<?php

use App\Support\AniListLookup;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

function aniMedia(array $overrides = []): array
{
    return $overrides + [
        'id' => 1, 'format' => 'TV', 'status' => 'FINISHED', 'episodes' => 12, 'genres' => ['Action', 'Fantasy', 'Slice of Life', 'Ecchi'],
        'startDate' => ['year' => 2019], 'nextAiringEpisode' => null,
        'title' => ['romaji' => 'Shingeki no Kyojin', 'english' => 'Attack on Titan', 'native' => '進撃の巨人'],
        'relations' => ['edges' => []],
    ];
}

it('finds an anime and adds up its seasons', function () {
    Http::swap(new Factory);
    Http::fake(fn ($request) => Http::response(['data' => ['Media' => $request['variables']['id'] ?? null
        ? aniMedia(['id' => 2, 'episodes' => 25, 'status' => 'RELEASING', 'episodes' => null, 'nextAiringEpisode' => ['episode' => 4], 'startDate' => ['year' => 2021], 'title' => ['romaji' => 'Part 2', 'english' => null, 'native' => null]])
        : aniMedia(['relations' => ['edges' => [['relationType' => 'SEQUEL', 'node' => ['id' => 2, 'type' => 'ANIME', 'format' => 'TV']], ['relationType' => 'SIDE_STORY', 'node' => ['id' => 9, 'type' => 'ANIME', 'format' => 'TV']]]]])]]));

    expect(AniListLookup::find('Attack on Titan'))->toBe([
        'year' => 2019,
        'genres' => 'Ação, Fantasia, Cotidiano',
        'status' => 'Em exibição',
        'episodes' => '15 até agora',
        'aliases' => ['Shingeki no Kyojin', 'Attack on Titan', '進撃の巨人'],
    ]);
});

it('says nothing when the anime is unknown or the service is down', function () {
    Http::swap(new Factory);
    Http::fake(['graphql.anilist.co' => Http::response(['data' => ['Media' => null]])]);
    expect(AniListLookup::find('xyz'))->toBeNull();

    Http::swap(new Factory);
    Http::fake(['graphql.anilist.co' => Http::response('', 500)]);
    expect(AniListLookup::find('xyz'))->toBeNull();
});
