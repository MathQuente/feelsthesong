<?php

use App\Filament\Resources\DailyChallenges\Games\ListGameDailyChallenges;
use App\Filament\Resources\DailyChallenges\Schemas\DailyChallengeForm;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
});

function airedSong(string $work = 'Jogo'): Song
{
    static $next = 5000;

    return Song::create([
        'itunes_id' => $next++, 'title' => "Faixa {$next}", 'artist' => "Artista {$next}", 'album' => 'Disco', 'genre' => 'Soundtrack',
        'length' => 100, 'release_date' => '2010-01-01', 'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg', 'category' => 'games', 'work' => $work,
    ]);
}

function dayOf(Song $song, int $offset): DailyChallenge
{
    return DailyChallenge::create(['song_id' => $song->id, 'date' => today()->addDays($offset)->toDateString(), 'category' => 'games']);
}

function songOn(int $offset): ?int
{
    return DailyChallenge::where('category', 'games')->whereDate('date', today()->addDays($offset))->value('song_id');
}

function createDay(int $offset, Song $song)
{
    return Livewire::test(ListGameDailyChallenges::class)
        ->callAction('create', ['date' => today()->addDays($offset)->toDateString(), 'song_id' => $song->id]);
}

function editDay(DailyChallenge $day, array $data)
{
    return Livewire::test(ListGameDailyChallenges::class)->callTableAction('edit', $day, $data);
}

it('creates a day long gone', function () {
    $song = airedSong();

    createDay(-1500, $song)->assertHasNoActionErrors();

    expect(songOn(-1500))->toBe($song->id);
});

it('refuses a date already taken', function () {
    dayOf(airedSong(), -3);

    createDay(-3, airedSong())->assertHasActionErrors(['date']);
});

it('swaps the song of a day on air under a new id and the same date', function (int $offset) {
    $old = airedSong();
    $new = airedSong();
    $day = dayOf($old, $offset);

    editDay($day, ['song_id' => $new->id])->assertHasNoTableActionErrors();

    expect(DailyChallenge::find($day->id))->toBeNull()
        ->and(songOn($offset))->toBe($new->id)
        ->and(DailyChallenge::count())->toBe(1);
})->with(['today' => 0, 'past' => -5]);

it('leaves the day alone when the song is the same, even a deactivated one', function () {
    $song = airedSong();
    $day = dayOf($song, -5);
    Song::whereKey($song->id)->update(['active' => false]);

    editDay($day, ['song_id' => $song->id])->assertHasNoTableActionErrors();

    expect(DailyChallenge::find($day->id))->not->toBeNull();
});

it('does not move a day still to come into the past', function () {
    $day = dayOf(airedSong(), 4);

    editDay($day, ['date' => today()->subDay()->toDateString()])->assertHasTableActionErrors(['date']);

    expect($day->fresh()->date->toDateString())->toBe(today()->addDays(4)->toDateString());
});

it('gives the date a moved song leaves to a song waiting for one', function () {
    $moved = airedSong();
    $waiting = airedSong();
    dayOf($moved, 3);
    dayOf(airedSong(), 4);

    createDay(-10, $moved)->assertHasNoActionErrors();

    expect(songOn(3))->toBe($waiting->id)
        ->and(DailyChallenge::where('song_id', $moved->id)->count())->toBe(1);
});

it('gives it the song of the last day when none is waiting, and drops that day', function () {
    $moved = airedSong();
    $last = airedSong();
    dayOf($moved, 3);
    dayOf(airedSong(), 4);
    dayOf($last, 5);

    createDay(-10, $moved);

    expect(songOn(3))->toBe($last->id)
        ->and(songOn(5))->toBeNull()
        ->and(DailyChallenge::upcoming()->count())->toBe(2);
});

it('just drops the date when the moved song held the last one', function () {
    $moved = airedSong();
    $first = airedSong();
    dayOf($first, 2);
    dayOf($moved, 3);

    createDay(-10, $moved);

    expect(songOn(2))->toBe($first->id)->and(songOn(3))->toBeNull();
});

it('trades places when the new song was still to come', function () {
    $old = airedSong();
    $new = airedSong();
    $day = dayOf($old, -2);
    dayOf($new, 3);
    dayOf(airedSong(), 4);

    editDay($day, ['song_id' => $new->id]);

    expect(songOn(-2))->toBe($new->id)->and(songOn(3))->toBe($old->id)
        ->and(DailyChallenge::count())->toBe(3);
});

it('refuses a song that already aired on another day', function () {
    $aired = airedSong();
    dayOf($aired, -20);
    $day = dayOf(airedSong(), -5);

    createDay(-10, $aired)->assertHasActionErrors(['song_id']);
    editDay($day, ['song_id' => $aired->id])->assertHasTableActionErrors(['song_id']);
});

it('judges the song by the date sent, not the one first picked', function () {
    $scheduled = airedSong();
    dayOf($scheduled, 3);

    createDay(8, $scheduled)->assertHasActionErrors(['song_id']);

    expect(songOn(3))->toBe($scheduled->id);
});

it('suggests scheduled songs for a day on air, marked and undated', function () {
    $scheduled = airedSong('Alvo');
    dayOf($scheduled, 3);
    $aired = airedSong('Alvo');
    dayOf($aired, -3);

    $past = DailyChallengeForm::search('games', 'Alvo', aired: true);

    expect(array_keys($past))->toBe([$scheduled->id])
        ->and($past[$scheduled->id])->toEndWith('(agendada)')
        ->and(DailyChallengeForm::search('games', 'Alvo'))->toBe([]);
});

it('treats today as on air when creating its day', function () {
    $scheduled = airedSong();
    dayOf($scheduled, 3);

    createDay(0, $scheduled)->assertHasNoActionErrors();

    expect(songOn(0))->toBe($scheduled->id)->and(songOn(3))->toBeNull();
});

it('refuses a year typed by mistake', function () {
    $song = airedSong();

    Livewire::test(ListGameDailyChallenges::class)
        ->callAction('create', ['date' => '0202-03-01', 'song_id' => $song->id])
        ->assertHasActionErrors(['date']);
});

it('still suggests the day its own song while editing', function () {
    $own = airedSong('Alvo');
    $day = dayOf($own, 3);

    expect(array_keys(DailyChallengeForm::search('games', 'Alvo', record: $day)))->toBe([$own->id]);
});
