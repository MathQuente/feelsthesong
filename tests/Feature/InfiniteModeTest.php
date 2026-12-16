<?php

use App\Models\Song;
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
        ->and(array_keys($round))->toBe(['token', 'preview_url'])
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
