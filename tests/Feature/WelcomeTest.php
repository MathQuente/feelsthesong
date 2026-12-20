<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function welcomeDay(int $id, string $date, string $category): void
{
    $song = Song::create([
        'itunes_id' => $id, 'title' => "Faixa {$id}", 'artist' => "Banda {$id}", 'album' => 'Disco', 'genre' => 'MPB',
        'length' => 200, 'release_date' => '2008-01-01', 'preview_url' => "https://example.com/{$id}.m4a",
        'artwork_url' => 'https://example.com/a.jpg', 'category' => $category, 'work' => $category === 'geral' ? null : 'Obra',
    ]);

    DailyChallenge::create(['song_id' => $song->id, 'date' => $date, 'category' => $category]);
}

it('counts only the released days of the general mode', function () {
    welcomeDay(1, today()->subDays(2)->toDateString(), 'geral');
    welcomeDay(2, today()->toDateString(), 'geral');
    welcomeDay(3, today()->addDay()->toDateString(), 'geral');
    welcomeDay(4, today()->subDay()->toDateString(), 'animes');

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('challengeCount', 2));
});

it('shows zero challenges when none is released', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('challengeCount', 0));
});
