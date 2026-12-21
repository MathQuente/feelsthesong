<?php

use App\Models\Song;
use App\Support\GenreGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function endlessSong(int $id, array $extra = []): Song
{
    return Song::create($extra + [
        'itunes_id' => $id, 'title' => "Faixa {$id}", 'artist' => "Banda {$id}", 'album' => 'Disco', 'genre' => 'MPB',
        'length' => 200, 'release_date' => '2008-01-01', 'preview_url' => "https://example.com/{$id}.m4a", 'artwork_url' => 'https://example.com/a.jpg',
    ]);
}

it('has an endless page for each mode', function (string $path, string $category) {
    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Infinite')->where('category', $category));
})->with([['/play/infinito', 'geral'], ['/play/animes/infinito', 'animes'], ['/play/games/infinito', 'games']]);

it('draws a playable song of the mode behind a token that hides it', function () {
    endlessSong(1);
    endlessSong(2, ['active' => false]);
    endlessSong(3, ['category' => 'games', 'work' => 'Jogo']);

    $round = $this->getJson('/infinite/next?category=geral')->assertOk()->json();

    expect($round['preview_url'])->toBe('https://example.com/1.m4a')
        ->and(array_keys($round))->toBe(['token', 'preview_url', 'preview_start'])
        ->and(strlen($round['token']))->toBeGreaterThan(40);
});

it('does not repeat songs until the others were played', function () {
    foreach (range(1, 4) as $id) {
        endlessSong($id);
    }

    $seen = collect(range(1, 4))->map(fn () => $this->getJson('/infinite/next?category=geral')->json('preview_url'));
    expect($seen->unique())->toHaveCount(4);

    // With every song heard, it keeps going without repeating the last one.
    expect($this->getJson('/infinite/next?category=geral')->json('preview_url'))->not->toBe($seen->last());
});

it('judges a round like the daily game', function () {
    endlessSong(1);
    $token = $this->getJson('/infinite/next?category=geral')->json('token');
    $state = fn (array $guesses) => $this->getJson('/infinite/state?'.http_build_query(['token' => $token, 'guesses' => $guesses]));

    $state(['errada'])->assertJson(['status' => 'playing', 'attempts' => 1, 'song' => null])->assertJsonCount(1, 'hints');
    $state(['errada', 'Faixa 1 — Banda 1'])->assertJson(['status' => 'won'])->assertJsonPath('song.title', 'Faixa 1')
        ->assertJsonPath('song.apple_url', 'https://music.apple.com/br/song/1');
    $state(['', '', '', '', '', ''])->assertJson(['status' => 'lost']);
});

it('answers an empty mode and refuses a forged token', function () {
    $this->getJson('/infinite/next?category=games')->assertOk()->assertExactJson(['token' => null, 'preview_url' => null]);
    $this->getJson('/infinite/state?token=123')->assertNotFound();
    $this->getJson('/infinite/state')->assertNotFound();
});

it('forgets the songs already heard when the player starts over', function () {
    endlessSong(1);
    endlessSong(2);

    $this->getJson('/infinite/next?category=geral');
    $this->getJson('/infinite/next?category=geral');
    $this->getJson('/infinite/next?category=geral&restart=1')->assertOk();

    expect(session('infinite.geral'))->toHaveCount(1);
});

it('draws only songs of the chosen genre group', function () {
    endlessSong(1, ['genre' => 'K-Pop']);
    endlessSong(2, ['genre' => 'MPB']);
    endlessSong(3, ['genre' => 'Bossa Nova']);

    foreach (range(1, 6) as $ignored) {
        expect($this->getJson('/infinite/next?category=geral&genero=kpop')->json('preview_url'))->toBe('https://example.com/1.m4a');
        expect($this->getJson('/infinite/next?category=geral&genero=mpb')->json('preview_url'))->not->toBe('https://example.com/1.m4a');
    }
});

it('remembers the recent songs of each genre apart', function () {
    endlessSong(1, ['genre' => 'K-Pop']);
    endlessSong(2, ['genre' => 'K-Pop']);
    endlessSong(3, ['genre' => 'MPB']);

    $draw = fn (string $query) => $this->getJson("/infinite/next?category=geral{$query}")->json('preview_url');

    $first = $draw('&genero=kpop');
    $draw('&genero=mpb');
    $draw('');

    expect($draw('&genero=kpop'))->not->toBe($first);
});

it('always suggests the drawn song when searching its genre, and nothing outside it', function () {
    endlessSong(1, ['genre' => 'Hard Rock']);
    endlessSong(2, ['genre' => 'MPB']);

    expect($this->getJson('/infinite/next?category=geral&genero=rock')->json('preview_url'))->toBe('https://example.com/1.m4a');

    $titles = $this->getJson('/songs/search?category=geral&genero=rock&q=Faixa')->assertOk()->json('results');

    expect(array_column($titles, 'title'))->toBe(['Faixa 1']);
});

it('never puts an iTunes genre in two groups', function () {
    $genres = array_merge(...array_column(GenreGroups::ALL, 'genres'));

    expect($genres)->toBe(array_values(array_unique($genres)));
});

it('offers only the genres with enough songs, plus the chosen one', function () {
    foreach (range(1, GenreGroups::MINIMUM) as $id) {
        endlessSong($id, ['genre' => 'K-Pop']);
    }
    foreach (range(100, 100 + GenreGroups::MINIMUM - 2) as $id) {
        endlessSong($id, ['genre' => 'MPB']);
    }

    $this->get('/play/infinito')->assertInertia(fn (Assert $page) => $page
        ->where('genre', null)
        ->where('genres', [['key' => 'kpop', 'label' => 'K-Pop']]));

    $this->get('/play/infinito?genero=funk')->assertInertia(fn (Assert $page) => $page
        ->where('genre', 'funk')
        ->where('genres', [['key' => 'kpop', 'label' => 'K-Pop'], ['key' => 'funk', 'label' => 'Funk']]));
});

it('treats an unknown genre as all songs, and ignores genres outside the general mode', function () {
    endlessSong(1);
    endlessSong(2, ['category' => 'games', 'work' => 'Jogo']);

    $this->get('/play/infinito?genero=nada')->assertInertia(fn (Assert $page) => $page->where('genre', null));
    $this->get('/play/games/infinito?genero=kpop')->assertInertia(fn (Assert $page) => $page->where('genre', null)->where('genres', []));
    expect($this->getJson('/infinite/next?category=geral&genero=nada')->json('token'))->not->toBeNull()
        ->and($this->getJson('/infinite/next?category=games&genero=kpop')->json('token'))->not->toBeNull()
        ->and($this->getJson('/songs/search?category=games&genero=kpop&q=Jogo')->json('total'))->toBe(1)
        ->and($this->getJson('/infinite/next?category=geral&genero[]=kpop')->json('token'))->not->toBeNull();
});
