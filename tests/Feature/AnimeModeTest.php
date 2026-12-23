<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function animeSong(int $id, string $anime, string $title = 'Sign', array $extra = []): Song
{
    return Song::create($extra + [
        'itunes_id' => $id,
        'title' => $title,
        'artist' => "Banda {$id}",
        'album' => 'Disco',
        'genre' => 'Anime',
        'length' => 200,
        'release_date' => '2008-01-01',
        'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg',
        'category' => 'animes',
        'work' => $anime,
        'work_year' => 2007,
        'work_genre' => 'Ação, Aventura',
        'details' => ['status' => 'Finalizado', 'episodes' => '500'],
    ]);
}

function round_(Song $song, string $date, string $category = 'animes'): DailyChallenge
{
    return DailyChallenge::create(['song_id' => $song->id, 'date' => $date, 'category' => $category]);
}

function guessing(DailyChallenge $challenge, array $guesses)
{
    return test()->getJson("/play/{$challenge->id}/state?".http_build_query(['guesses' => $guesses]));
}

it('accepts any opening of the right anime, its aliases and names with a colon', function (string $anime, string $guess) {
    $challenge = round_(animeSong(1, $anime, 'Redo', ['work_aliases' => ['Ataque dos Titãs']]), today()->toDateString());

    guessing($challenge, [$guess])->assertJson(['status' => 'won']);
})->with([
    ['Re:Zero', 'Re:Zero: Outra — Alguém'],
    ['Re:Zero', 're:zero'],
    ['Attack on Titan', 'ataque dos titãs'],
    ['Attack on Titan', 'Redo — Banda 1'],
]);

it('marks another series of the franchise, ahead of the artist', function () {
    $challenge = round_(animeSong(1, 'Naruto Shippuden', 'Sign', ['franchise' => 'Naruto']), today()->toDateString());
    animeSong(2, 'Naruto', 'GO!!!', ['franchise' => 'Naruto']);

    guessing($challenge, ['Naruto: GO!!! — Banda 1', 'Bleach: Hanabi — Banda 1', 'Bleach: D — Outra', ''])
        ->assertJsonPath('status', 'playing')
        ->assertJsonPath('near', ['franchise', 'artist', null, null]);
});

it('gives the five anime hints and reveals the anime only at the end', function () {
    $challenge = round_(animeSong(1, 'Naruto Shippuden', 'Sign', ['details' => ['opening' => 'Abertura 6']]), today()->toDateString());

    guessing($challenge, array_fill(0, 5, ''))
        ->assertJsonPath('hints.*.label', ['Data de lançamento', 'Gênero', 'Episódios', 'Status', 'Personagem principal'])
        ->assertJsonPath('song', null);
    guessing($challenge, array_fill(0, 6, ''))->assertJsonPath('song.work', 'Naruto Shippuden')->assertJsonPath('song.opening', 'Abertura 6');
});

it('keeps each category on its own days and numbering', function () {
    $general = animeSong(1, 'x', 'Geral', ['category' => 'geral', 'work' => null]);
    $old = round_(animeSong(2, 'Bleach'), today()->subDay()->toDateString());
    $today = round_(animeSong(3, 'Naruto'), today()->toDateString());
    $geral = round_($general, today()->toDateString(), 'geral');

    $this->get('/play/animes')->assertInertia(fn (Assert $page) => $page
        ->where('challenge.id', $today->id)->where('category', 'animes')
        ->where('number', 2)->where('previousNumber', 1));
    $this->get('/play')->assertInertia(fn (Assert $page) => $page
        ->where('challenge.id', $geral->id)->where('previousNumber', null));
});

it('opens the last released day when a category has none today', function () {
    $old = round_(animeSong(1, 'Bleach'), today()->subDays(3)->toDateString());

    $this->get('/play/animes')->assertInertia(fn (Assert $page) => $page->where('challenge.id', $old->id));
    $this->get('/play')->assertNotFound();
});

it('searches and schedules each category apart', function () {
    animeSong(1, 'Samurai X', 'Sobakasu', ['work_aliases' => ['Rurouni Kenshin', 'Kenshin, o Andarilho ã']]);
    animeSong(2, 'x', 'Sobakasu geral', ['category' => 'geral', 'work' => null]);

    $this->getJson('/songs/search?q=Sobakasu')->assertJsonPath('total', 1)->assertJsonPath('results.0.title', 'Sobakasu geral');
    $this->getJson('/songs/search?category=animes&q=kenshin')->assertJsonPath('results.0.work', 'Samurai X');
    $this->getJson('/songs/search?category=animes&q='.urlencode('ã'))->assertJsonPath('total', 1);

    $this->artisan('app:generate-daily-challenges')->assertSuccessful();
    $this->artisan('app:generate-daily-challenges', ['--category' => 'animes', '--start' => today()->subDays(7)->toDateString()])->assertSuccessful();

    expect(DailyChallenge::where('category', 'geral')->count())->toBe(1)
        ->and(DailyChallenge::where('category', 'animes')->count())->toBe(1);
});

it('never touches anime days when reordering', function () {
    $anime = round_(animeSong(1, 'Bleach'), today()->addDay()->toDateString());

    $this->artisan('app:reorder-daily-challenges')->assertSuccessful();

    expect($anime->fresh()?->song_id)->toBe($anime->song_id);
});

it('imports the openings once', function () {
    $openings = require database_path('data/anime_openings.php');
    Http::fake(fn () => Http::response(['results' => array_map(fn (array $opening) => [
        'trackId' => $opening['itunes_id'],
        'previewUrl' => 'https://example.com/a.m4a',
        'artworkUrl100' => 'https://example.com/100x100.jpg',
        'releaseDate' => '2008-01-01T00:00:00Z',
        'trackTimeMillis' => 90000,
        'collectionName' => 'Disco',
    ], $openings)]));

    $this->artisan('app:import-works', ['category' => 'animes'])->assertSuccessful();
    $this->artisan('app:import-works', ['category' => 'animes'])->assertSuccessful();

    expect(Song::playable('animes')->count())->toBe(count($openings));
});

it('lists the released days of the category', function () {
    $old = round_(animeSong(1, 'Bleach'), today()->subDay()->toDateString());
    $current = round_(animeSong(2, 'Naruto'), today()->toDateString());
    round_(animeSong(3, 'Gintama'), today()->addDay()->toDateString());

    $this->get('/play/animes/dias')->assertInertia(fn (Assert $page) => $page
        ->component('Days')->where('days', [
            ['id' => $old->id, 'number' => 1, 'date' => today()->subDay()->toDateString()],
            ['id' => $current->id, 'number' => 2, 'date' => today()->toDateString()],
        ]));
});

it('suggests each anime once and marks the artist from the name alone', function () {
    $challenge = round_(animeSong(1, 'Bleach'), today()->toDateString());
    animeSong(2, 'Naruto', 'GO!!!', ['artist' => 'Banda 1']);
    animeSong(3, 'Naruto', 'Sign');

    $this->getJson('/songs/search?category=animes&q=naru')
        ->assertJsonPath('total', 1)
        ->assertJsonPath('results.0.work', 'Naruto')
        ->assertJsonMissingPath('results.0.title');
    guessing($challenge, ['Naruto'])->assertJsonPath('near', ['artist']);
});
