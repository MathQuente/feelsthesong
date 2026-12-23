<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function statsDay(int $id, string $date, string $category = 'geral'): DailyChallenge
{
    $song = Song::create([
        'itunes_id' => $id, 'title' => "Faixa {$id}", 'artist' => "Banda {$id}", 'album' => 'Disco', 'genre' => 'MPB',
        'length' => 200, 'release_date' => '2008-01-01', 'preview_url' => "https://example.com/{$id}.m4a",
        'artwork_url' => 'https://example.com/a.jpg', 'category' => $category, 'work' => $category === 'geral' ? null : 'Obra',
    ]);

    return DailyChallenge::create(['song_id' => $song->id, 'date' => $date, 'category' => $category]);
}

it('tells the page the date of the day and what today is', function () {
    $day = statsDay(1, today()->subDay()->toDateString());

    $this->get("/play/{$day->id}")->assertInertia(fn (Assert $page) => $page
        ->where('challenge.date', today()->subDay()->toDateString())
        ->where('today', today()->toDateString()));
});

it('lists only the released days of the general mode', function () {
    $old = statsDay(1, today()->subDays(3)->toDateString());
    $now = statsDay(2, today()->toDateString());
    statsDay(3, today()->addDay()->toDateString());
    statsDay(4, today()->toDateString(), 'animes');

    $days = $this->getJson('/play/estatisticas/dias')->assertOk()->json('days');

    expect(array_column($days, 'id'))->toBe([$old->id, $now->id]);
});

it('lists only the released days of the mode asked for', function (string $category) {
    $mine = statsDay(1, today()->toDateString(), $category);
    statsDay(2, today()->addDay()->toDateString(), $category);
    statsDay(3, today()->subDay()->toDateString(), 'geral');

    $days = $this->getJson("/play/{$category}/estatisticas/dias")->assertOk()->json('days');

    expect(array_column($days, 'id'))->toBe([$mine->id]);
})->with(['animes', 'games']);
