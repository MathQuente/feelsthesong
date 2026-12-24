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
    'radio edit' => 'Kiss Me More (Radio Edit)',
    'single version' => 'Kiss Me More - Single Version',
    'extended' => 'Kiss Me More (Extended Mix)',
    'live' => 'Kiss Me More (Live)',
    'live at' => 'Kiss Me More (Live at Wembley)',
    'ao vivo' => 'Kiss Me More (Ao Vivo)',
    'acoustic' => 'Kiss Me More [Acoustic]',
    'acustico' => 'Kiss Me More - Acústico',
    'demo' => 'Kiss Me More (Demo)',
    'session' => 'Kiss Me More (BBC Session)',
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

it('does not import songs from a live album', function (string $album) {
    $track = itunesTrack(2, 'Kiss Me More');
    $track['collectionName'] = $album;
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [itunesTrack(1, 'Say So'), $track]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::pluck('itunes_id')->all())->toBe([1]);
})->with(['Planet Her (Ao Vivo)', 'Seresta Ao Vivo Vol. 14', 'Planet Her - Live', 'Live at Wembley', 'En Vivo']);

it('keeps titles and albums that only mention these words', function () {
    $other = itunesTrack(2, 'Live and Let Die');
    $other['collectionName'] = 'Live Forever';
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [
        $other,
        itunesTrack(3, 'Single Ladies (Put a Ring on It)'),
        itunesTrack(4, 'Alive'),
        itunesTrack(5, 'Edit Me'),
    ]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::count())->toBe(4);
});

it('does not import again a song stored before "remastered" left the names', function () {
    Song::create([
        'itunes_id' => 1, 'title' => 'Say So (Remastered)', 'artist' => 'Doja Cat', 'album' => 'Planet Her', 'genre' => 'Pop',
        'length' => 200, 'release_date' => '2021-06-25', 'preview_url' => 'https://example.com/preview.m4a',
    ]);
    Http::fake(['itunes.apple.com/*' => Http::response(['results' => [itunesTrack(2, 'Say So (Remastered)')]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::count())->toBe(1);
});

it('knows a song that arrives written another way under another id', function () {
    Song::create([
        'itunes_id' => 1, 'title' => "Don't", 'artist' => 'Doja Cat', 'album' => 'Hot Pink', 'genre' => 'Pop',
        'length' => 200, 'release_date' => '2019-11-07',
        'preview_url' => 'https://example.com/preview.m4a', 'artwork_url' => 'https://example.com/cover.jpg',
    ]);
    Http::fake(['*' => Http::response(['results' => [[
        'trackId' => 2, 'trackName' => 'Don’t', 'artistName' => 'Doja Cat', 'collectionName' => 'Outro',
        'previewUrl' => 'https://example.com/other.m4a', 'releaseDate' => '2020-01-01T00:00:00Z',
        'trackTimeMillis' => 200000, 'primaryGenreName' => 'Pop', 'artworkUrl100' => 'https://example.com/100x100.jpg',
    ]]])]);

    $this->artisan('app:import-songs', ['artist' => 'Doja Cat'])->assertSuccessful();

    expect(Song::count())->toBe(1);
});
