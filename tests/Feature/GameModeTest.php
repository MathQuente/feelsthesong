<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function gameSong(int $id, string $work, string $composer = 'Jeremy Soule', ?string $franchise = null): Song
{
    return Song::create([
        'itunes_id' => $id,
        'title' => "Faixa {$id}",
        'artist' => $composer,
        'album' => 'Trilha',
        'genre' => 'Soundtrack',
        'length' => 120,
        'release_date' => '2011-01-01',
        'preview_url' => 'https://example.com/g.m4a',
        'artwork_url' => 'https://example.com/g.jpg',
        'category' => 'games',
        'work' => $work,
        'franchise' => $franchise,
        'work_aliases' => ['Skyrim'],
        'work_year' => 2011,
        'work_genre' => 'RPG de ação',
        'details' => ['platforms' => 'PC, Xbox', 'developer' => 'Bethesda'],
    ]);
}

function gameRound(Song $song): DailyChallenge
{
    return DailyChallenge::create(['song_id' => $song->id, 'date' => today(), 'category' => 'games']);
}

it('wins with any track of the game and marks franchise and composer', function () {
    $challenge = gameRound(gameSong(1, 'The Elder Scrolls V: Skyrim', franchise: 'The Elder Scrolls'));
    gameSong(2, 'Oblivion', 'Outro', 'The Elder Scrolls');
    $query = http_build_query(['guesses' => ['Oblivion: X — Outro', 'Guild Wars: Y — Jeremy Soule', 'skyrim']]);

    $this->getJson("/play/{$challenge->id}/state?{$query}")
        ->assertJsonPath('status', 'won')
        ->assertJsonPath('near', ['franchise', 'artist'])
        ->assertJsonPath('song.work', 'The Elder Scrolls V: Skyrim')
        ->assertJsonPath('song.platforms', 'PC, Xbox');
});

it('gives the five game hints', function () {
    $hints = gameSong(1, 'Skyrim')->hints();

    expect(array_column($hints, 'label'))->toBe(['Data de lançamento', 'Gênero', 'Plataformas', 'Compositor', 'Desenvolvedora']);
});

it('has its own page, days and search', function () {
    $challenge = gameRound(gameSong(1, 'Skyrim'));

    $this->get('/play/games')->assertInertia(fn (Assert $page) => $page->where('challenge.id', $challenge->id)->where('number', 1));
    $this->get('/play/games/dias')->assertInertia(fn (Assert $page) => $page->where('category', 'games'));
    $this->getJson('/songs/search?category=games&q=sky')->assertJsonPath('total', 1)->assertJsonPath('results.0.work', 'Skyrim')->assertJsonMissingPath('results.0.title');
    $this->getJson('/songs/search?category=animes&q=sky')->assertJsonPath('total', 0);
    $this->getJson('/songs/search?q=sky')->assertJsonPath('total', 0);
});

it('lists only complete tracks in the data file', function () {
    $tracks = require database_path('data/game_tracks.php');

    expect($tracks)->not->toBeEmpty();

    foreach ($tracks as $track) {
        expect($track['work_year'])->toBeGreaterThan(1970)
            ->and($track['work_genre'])->not->toBe('')
            ->and($track['details']['platforms'])->not->toBe('')
            ->and($track['details']['developer'])->not->toBe('');
    }
});

it('suggests each game once and marks the composer from the name alone', function () {
    $challenge = gameRound(gameSong(1, 'Skyrim'));
    gameSong(2, 'Oblivion');
    gameSong(3, 'Oblivion');

    $this->getJson('/songs/search?category=games&q=obliv')->assertJsonPath('total', 1);
    $this->getJson("/play/{$challenge->id}/state?".http_build_query(['guesses' => ['Oblivion', 'Outro Jogo']]))
        ->assertJsonPath('near', ['artist', null]);
});

it('still suggests a deactivated song that was the answer of a released day', function () {
    $released = gameSong(1, 'Horizon');
    $never = gameSong(2, 'Horizon Zero');
    gameRound($released);
    DailyChallenge::create(['song_id' => $never->id, 'date' => today()->addDay(), 'category' => 'games']);
    $released->update(['active' => false]);
    $never->update(['active' => false]);

    $this->getJson('/songs/search?category=games&q=horizon')
        ->assertJsonPath('total', 1)
        ->assertJsonPath('results.0.work', 'Horizon');
    expect(Song::playable('games')->count())->toBe(0);
});
