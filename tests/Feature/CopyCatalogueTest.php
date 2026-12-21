<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->source = tempnam(sys_get_temp_dir(), 'catalogue');
    config(['database.connections.fixture' => ['driver' => 'sqlite', 'database' => $this->source]]);
    DB::purge('fixture');
    Artisan::call('migrate', ['--database' => 'fixture']);
});

afterEach(function () {
    DB::purge('fixture');
    unlink($this->source);
});

function sourceSong(int $id, array $attributes = []): void
{
    DB::connection('fixture')->table('songs')->insert($attributes + [
        'id' => $id,
        'itunes_id' => 1000 + $id,
        'title' => "Faixa {$id}",
        'artist' => 'Artista',
        'album' => 'Disco',
        'genre' => 'Pop',
        'length' => 100,
        'release_date' => '2010-01-01 00:00:00',
        'preview_url' => 'https://example.com/a.m4a',
    ]);
}

function sourceDay(int $id, int $song, string $date): void
{
    DB::connection('fixture')->table('daily_challenges')->insert(['id' => $id, 'song_id' => $song, 'date' => $date]);
}

it('copies the songs and their days keeping the ids', function () {
    sourceSong(7, ['category' => 'games', 'work' => 'Jogo', 'work_aliases' => '["Game"]', 'active' => 0]);
    sourceDay(40, 7, '2026-01-02 00:00:00');

    $this->artisan('app:copy-catalogue', ['path' => $this->source])
        ->expectsOutputToContain('1 songs and 1 daily challenges')
        ->assertSuccessful();

    $song = Song::sole();
    expect($song->id)->toBe(7)
        ->and($song->work_aliases)->toBe(['Game'])
        ->and($song->active)->toBeFalse()
        ->and(DailyChallenge::sole()->only(['id', 'song_id']))->toBe(['id' => 40, 'song_id' => 7])
        ->and(DailyChallenge::sole()->date->toDateString())->toBe('2026-01-02');
});

it('copies more than one batch and lets new songs follow the copied ids', function () {
    foreach (range(1, 501) as $id) {
        sourceSong($id);
    }

    $this->artisan('app:copy-catalogue', ['path' => $this->source])->assertSuccessful();

    expect(Song::count())->toBe(501);

    $added = Song::create(Song::findOrFail(1)->replicate(['itunes_id'])->getAttributes() + ['itunes_id' => 9999]);
    expect($added->id)->toBeGreaterThan(501);
});

it('succeeds with nothing to copy', function () {
    $this->artisan('app:copy-catalogue', ['path' => $this->source])
        ->expectsOutputToContain('0 songs and 0 daily challenges')
        ->assertSuccessful();
});

it('refuses to copy over songs already there', function () {
    sourceSong(1);
    $this->artisan('app:copy-catalogue', ['path' => $this->source])->assertSuccessful();
    sourceSong(2);

    $this->artisan('app:copy-catalogue', ['path' => $this->source])->assertFailed();

    expect(Song::count())->toBe(1);
});

it('keeps nothing when the copy fails halfway', function () {
    sourceSong(1);
    // The source allows a day without its song; the destination does not.
    DB::connection('fixture')->statement('PRAGMA foreign_keys = OFF');
    sourceDay(1, 999, '2026-01-02');

    expect(fn () => Artisan::call('app:copy-catalogue', ['path' => $this->source]))->toThrow(Exception::class);
    expect(Song::count())->toBe(0);
});

it('fails when the file does not exist', function () {
    $this->artisan('app:copy-catalogue', ['path' => '/nowhere/database.sqlite'])->assertFailed();
});

it('copies an artist credit longer than 255 characters', function () {
    // Compilations credit every performer, and SQLite never enforced the column size.
    $artist = str_repeat('a', 334);
    sourceSong(1, ['artist' => $artist]);

    $this->artisan('app:copy-catalogue', ['path' => $this->source])->assertSuccessful();

    expect(Song::sole()->artist)->toBe($artist);
});
