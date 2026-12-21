<?php

use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function itunesTrack(int $id, string $title): array
{
    return [
        'trackId' => $id,
        'trackName' => $title,
        'artistName' => 'Doja Cat',
        'collectionName' => 'Planet Her',
        'primaryGenreName' => 'Pop',
        'trackTimeMillis' => 200000,
        'releaseDate' => '2021-06-25T07:00:00Z',
        'previewUrl' => 'https://example.com/preview.m4a',
        'artworkUrl100' => 'https://example.com/100x100bb.jpg',
    ];
}

it('does not import instrumental, karaoke or remixed versions', function (string $title) {
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [
        itunesTrack(1, 'Kiss Me More (feat. SZA)'),
        itunesTrack(2, $title),
    ]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::pluck('itunes_id')->all())->toBe([1]);
})->with([
    'instrumental' => 'Kiss Me More (Instrumental)',
    'karaoke' => 'Kiss Me More (Karaoke Version)',
    'remix' => 'Kiss Me More (Remix)',
    'remixed' => 'Kiss Me More - Remixed',
    'rmx' => 'Kiss Me More (Dj Joe RMX)',
    'sped up' => 'Kiss Me More (Sped Up)',
    'slowed' => 'Kiss Me More (Slowed + Reverb)',
    'playback' => 'Kiss Me More (Playback)',
    'playback with dash' => 'Kiss Me More - Playback',
]);

it('keeps titles that only look similar', function () {
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [
        itunesTrack(1, 'Mixed Emotions'),
        itunesTrack(2, 'Slow Motion'),
        itunesTrack(3, 'Preinstrumental Blues'),
    ]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::count())->toBe(3);
});

it('does not import the same song again from another album', function () {
    Song::create([
        'itunes_id' => 1, 'title' => 'Kiss Me More', 'artist' => 'Doja Cat', 'album' => 'Planet Her', 'genre' => 'Pop',
        'length' => 200, 'release_date' => '2021-06-25', 'preview_url' => 'https://example.com/preview.m4a',
    ]);

    $again = itunesTrack(2, 'Kiss Me More');
    $again['collectionName'] = 'Greatest Hits';
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [$again, itunesTrack(3, 'Say So')]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::pluck('itunes_id')->sort()->values()->all())->toBe([1, 3]);
});
