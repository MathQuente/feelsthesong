<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\VersionPicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sleep::fake();
    $this->app->useStoragePath(sys_get_temp_dir().'/versions-'.uniqid());
    File::ensureDirectoryExists(storage_path('app'));
    File::ensureDirectoryExists(storage_path('framework/views'));
});

afterEach(fn () => File::deleteDirectory(storage_path()));

function versionSong(array $attributes = []): Song
{
    static $next = 100;

    return Song::create($attributes + [
        'itunes_id' => $next++, 'title' => 'Chão de Giz', 'artist' => 'Zé Ramalho', 'album' => 'Zé Ramalho', 'genre' => 'MPB',
        'length' => 285, 'release_date' => '1978-01-01', 'preview_url' => 'https://audio.itunes.apple.com/old',
        'artwork_url' => 'https://is1.mzstatic.com/old/300x300.jpg',
    ]);
}

function fakeStores(int $currentRank = 500_000): void
{
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => [
            ['title' => 'Chão de Giz', 'artist' => ['name' => 'Zé Ramalho'], 'album' => ['title' => 'Antologia Acústica'], 'duration' => 271, 'rank' => 700_000],
            ['title' => 'Chão de Giz', 'artist' => ['name' => 'Zé Ramalho'], 'album' => ['title' => 'Zé Ramalho'], 'duration' => 285, 'rank' => $currentRank],
        ]]),
        'itunes.apple.com/*' => Http::response(['results' => [[
            'trackId' => 999, 'trackName' => 'Chão de Giz', 'artistName' => 'Zé Ramalho', 'collectionName' => 'Antologia Acústica',
            'trackTimeMillis' => 271000, 'releaseDate' => '1997-05-01T07:00:00Z', 'previewUrl' => 'https://audio.itunes.apple.com/new',
            'artworkUrl100' => 'https://is1.mzstatic.com/new/100x100.jpg',
        ]]]),
    ]);
}

function approved(array $changes): string
{
    File::put($path = storage_path('app/aprovadas.json'), json_encode($changes));

    return $path;
}

function change(Song $song, array $attributes = []): array
{
    return $attributes + [
        'id' => $song->id, 'old_itunes_id' => $song->itunes_id, 'title' => $song->title, 'itunes_id' => 999,
        'album' => 'Antologia Acústica', 'length' => 271, 'release_date' => '1997-05-01',
        'preview_url' => 'https://audio.itunes.apple.com/new', 'artwork_url' => 'https://is1.mzstatic.com/new/300x300.jpg',
    ];
}

it('proposes the most played version without touching the song', function () {
    $song = versionSong();
    fakeStores();

    $this->artisan('app:review-versions')->assertSuccessful();

    $result = json_decode(File::get(storage_path('app/versions.json')), true)[$song->id];
    expect($result['status'])->toBe('proposed')
        ->and($result['change'])->toMatchArray(['itunes_id' => 999, 'album' => 'Antologia Acústica', 'release_date' => '1997-05-01'])
        ->and($song->fresh()->album)->toBe('Zé Ramalho')
        ->and(File::get(storage_path('app/versions.html')))->toContain('aprovadas.json');
});

it('tries a failed song again and does not ask twice about a checked one', function () {
    $song = versionSong();
    Http::fake(['api.deezer.com/*' => Http::response(['error' => ['code' => 4, 'message' => 'Quota limit exceeded']])]);
    $this->artisan('app:review-versions')->expectsOutputToContain('1 songs failed')->assertSuccessful();
    expect(File::exists(storage_path('app/versions.json')))->toBeFalse();

    Http::swap(new Factory);
    fakeStores();
    $this->artisan('app:review-versions')->assertSuccessful();
    $sent = count(Http::recorded());
    $this->artisan('app:review-versions')->assertSuccessful();

    expect(Http::recorded())->toHaveCount($sent)
        ->and(json_decode(File::get(storage_path('app/versions.json')), true))->toHaveKey($song->id);
});

it('changes the approved song in place and can put it back', function () {
    $song = versionSong();
    $path = approved([change($song)]);
    $undo = storage_path('app/undo.json');

    $this->artisan('app:apply-versions', ['file' => $path, '--undo' => $undo])->expectsConfirmation('Change them?', 'yes')->assertSuccessful();

    expect($song->fresh())->itunes_id->toBe(999)->album->toBe('Antologia Acústica')->genre->toBe('MPB');

    $this->artisan('app:apply-versions', ['file' => $undo])->expectsConfirmation('Change them?', 'yes')->assertSuccessful();

    expect($song->fresh())->itunes_id->toBe($song->itunes_id)->album->toBe('Zé Ramalho')->length->toBe(285)
        ->preview_url->toBe('https://audio.itunes.apple.com/old');
});

it('only says what it would do on a dry run', function () {
    $song = versionSong();

    $this->artisan('app:apply-versions', ['file' => approved([change($song)]), '--dry-run' => true])
        ->expectsOutput('1 songs to change.')->assertSuccessful();

    expect($song->fresh()->itunes_id)->toBe($song->itunes_id);
});

it('leaves alone what changed since the review, today and another song', function () {
    $moved = versionSong(['title' => 'Avôhai']);
    $today = versionSong(['title' => 'Beira Mar']);
    $clash = versionSong(['title' => 'Cajuína']);
    versionSong(['title' => 'Outra', 'itunes_id' => 999, 'active' => false]);
    DailyChallenge::create(['song_id' => $today->id, 'date' => today(), 'category' => DailyChallenge::GENERAL]);

    $path = approved([change($moved, ['old_itunes_id' => 5]), change($today, ['itunes_id' => 1000]), change($clash)]);

    $this->artisan('app:apply-versions', ['file' => $path])
        ->expectsOutput('0 songs to change.')
        ->expectsOutput("Skipped: 1 in today's challenges, 1 no longer as reviewed, 1 already another song.")
        ->assertSuccessful();
});

it('does not give two songs one recording in the same list', function () {
    $first = versionSong(['title' => 'Avôhai']);
    $second = versionSong(['title' => 'Beira Mar']);

    $this->artisan('app:apply-versions', ['file' => approved([change($first), change($second)]), '--dry-run' => true])
        ->expectsOutput('1 songs to change.')->assertSuccessful();
});

it('refuses a list pointing outside Apple', function () {
    $song = versionSong();

    $this->artisan('app:apply-versions', ['file' => approved([change($song, ['preview_url' => 'https://evil.example/a.m4a'])])])
        ->assertFailed();
});

it('does not let two renames of one list end up with one name', function () {
    $first = versionSong(['title' => 'Hey (Remastered)']);
    $second = versionSong(['title' => 'Hey - Remastered 2011']);
    $renames = array_map(fn (Song $song) => ['id' => $song->id, 'old_itunes_id' => $song->itunes_id, 'title' => 'Hey'], [$first, $second]);

    $this->artisan('app:apply-versions', ['file' => approved($renames), '--dry-run' => true])
        ->expectsOutput('1 songs to change.')->assertSuccessful();
});

it('forgets only the asked songs on a fresh check', function () {
    $first = versionSong(['title' => 'Avôhai']);
    $second = versionSong(['title' => 'Beira Mar']);
    fakeStores();
    $this->artisan('app:review-versions')->assertSuccessful();

    $this->artisan('app:review-versions', ['--fresh' => true, '--ids' => (string) $first->id])->assertSuccessful();

    expect(json_decode(File::get(storage_path('app/versions.json')), true))->toHaveKeys([$first->id, $second->id]);
});

it('does not even ask iTunes when the lead is small', function () {
    $song = versionSong();
    fakeStores(currentRank: 650_000);

    $this->artisan('app:review-versions')->assertSuccessful();

    expect(json_decode(File::get(storage_path('app/versions.json')), true)[$song->id]['status'])->toBe('same');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'itunes.apple.com'));
});

it('leaves unticked a newer take, a compilation and a crowd', function (string $album, string $date, array $doubts) {
    expect(VersionPicker::doubts(new Song(['title' => 'Chão de Giz', 'release_date' => '1986-05-01']), $album, $date))->toBe($doubts);
})->with([
    'the original album' => ['Alucinação', '1976-01-01', []],
    'same year' => ['Disco', '1986-12-31', []],
    'newer' => ['Capital Inicial 4.0', '2002-01-01', ['a nova é mais recente']],
    'greatest hits' => ['Mega Hits - Zé Ramalho', '1986-01-01', ['a nova é de coletânea ou trilha']],
    'collection' => ['The Immaculate Collection', '1984-01-01', ['a nova é de coletânea ou trilha']],
    'soundtrack' => ['Music From The Netflix Film', '1986-01-01', ['a nova é de coletânea ou trilha']],
    'crowd' => ['Acústico MTV', '1986-01-01', ['acústico que pode ter plateia']],
]);

it('applies a list made while the title still had its old spelling', function () {
    $song = versionSong(['title' => "Don't"]);

    $this->artisan('app:apply-versions', ['file' => approved([change($song, ['title' => 'Don’t'])])])
        ->expectsConfirmation('Change them?', 'yes')->assertSuccessful();

    expect($song->fresh()->itunes_id)->toBe(999);
});
