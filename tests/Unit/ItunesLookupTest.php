<?php

use App\Support\ItunesLookup;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

it('reads the track id and the store from a link or a bare id', function (string $input, ?array $expected) {
    expect(ItunesLookup::parse($input))->toBe($expected);
})->with([
    'track link' => ['https://music.apple.com/br/album/trilha/999?i=123', ['id' => 123, 'country' => 'br']],
    'japanese store' => ['https://music.apple.com/jp/album/x/999?i=456&uo=4', ['id' => 456, 'country' => 'jp']],
    'bare id' => ['  789 ', ['id' => 789, 'country' => 'us']],
    'album link has no track' => ['https://music.apple.com/us/album/trilha/999', null],
    'another site' => ['https://example.com/?i=1', null],
    'text' => ['abc', null],
]);

it('searches the stores by name, with the store of each result and latin titles first', function () {
    Http::swap(new Factory);
    Http::fake([
        'itunes.apple.com/search*country=us*' => Http::response(['results' => [
            ['trackId' => 1, 'trackName' => 'Greenpath', 'artistName' => 'Christopher Larkin', 'collectionName' => 'Hollow Knight', 'previewUrl' => 'https://x/1.m4a', 'artworkUrl60' => 'https://x/60x60.jpg'],
            ['trackId' => 2, 'trackName' => 'Sem áudio', 'artistName' => 'A', 'collectionName' => 'B'],
        ]]),
        'itunes.apple.com/search*country=jp*' => Http::response(['results' => [
            ['trackId' => 3, 'trackName' => '紅蓮の弓矢', 'artistName' => 'Linked Horizon', 'collectionName' => '進撃の巨人', 'previewUrl' => 'https://x/3.m4a'],
            ['trackId' => 1, 'trackName' => 'Greenpath', 'artistName' => 'Christopher Larkin', 'collectionName' => 'Hollow Knight', 'previewUrl' => 'https://x/1.m4a'],
            ['trackId' => 4, 'trackName' => 'Guren no Yumiya', 'artistName' => 'Linked Horizon', 'collectionName' => 'Single', 'previewUrl' => 'https://x/4.m4a'],
        ]]),
    ]);

    $results = ItunesLookup::search('x', ['us', 'jp']);

    expect(array_keys($results))->toBe(['us:1', 'jp:4', 'jp:3'])
        ->and($results['us:1'])->toBe(['title' => 'Greenpath', 'artist' => 'Christopher Larkin', 'album' => 'Hollow Knight', 'cover' => 'https://x/60x60.jpg', 'preview' => 'https://x/1.m4a', 'country' => 'us', 'explicit' => false, 'replaces' => []]);
});

it('answers a failed search with no results', function () {
    Http::swap(new Factory);
    Http::fake(['itunes.apple.com/*' => Http::response('', 500)]);

    expect(ItunesLookup::search('x', ['us']))->toBe([]);
});

it('stores the genre under the name the app groups by', function (string $store, string $genre) {
    expect(ItunesLookup::attributes(['trackId' => 1, 'primaryGenreName' => $store])['genre'])->toBe($genre);
})->with([
    ['Alternative and Latin Rock', 'Rock y Alternativo'],
    ['Latin Urban', 'Urbano latino'],
    ['Pop in Spanish', 'Pop Latino'],
    ['Regional Mexican', 'Música Mexicana'],
    ['Salsa and Tropical', 'Música tropical'],
    ['Rock', 'Rock'],
]);
