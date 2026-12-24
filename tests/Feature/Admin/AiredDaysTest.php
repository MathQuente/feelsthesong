<?php

use App\Filament\Resources\DailyChallenges\Games\ListGameDailyChallenges;
use App\Filament\Resources\DailyChallenges\Schemas\DailyChallengeForm;
use App\Filament\Resources\Songs\Games\EditGameSong;
use App\Filament\Resources\Songs\Games\ListGameSongs;
use App\Filament\Resources\Songs\WithdrawFromAired;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\AiredDay;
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

function deactivate(Song $song, bool $withdraw = true)
{
    return Livewire::test(ListGameSongs::class)->callTableAction('deactivate', $song, ['withdraw_aired' => $withdraw]);
}

it('swaps a deactivated song off the days on air, keeping their dates', function (int $offset) {
    $song = airedSong();
    $waiting = airedSong();
    $day = dayOf($song, $offset);
    $other = dayOf(airedSong(), -9);

    deactivate($song)->assertHasNoTableActionErrors()->assertNotified('1 dia trocado.');

    expect(DailyChallenge::find($day->id))->toBeNull()
        ->and(songOn($offset))->toBe($waiting->id)
        ->and($other->fresh()->song_id)->toBe($other->song_id)
        ->and(DailyChallenge::count())->toBe(2);
})->with(['today' => 0, 'past' => -5]);

it('leaves the days on air alone unless asked', function () {
    $song = airedSong();
    airedSong();
    $day = dayOf($song, -5);

    deactivate($song, withdraw: false);

    expect($day->fresh()->song_id)->toBe($song->id);
});

it('swaps the days on air and the ones to come in one go', function () {
    $song = airedSong();
    airedSong();
    airedSong();
    dayOf($song, -5);
    dayOf($song, 5);

    deactivate($song);

    expect(DailyChallenge::where('song_id', $song->id)->count())->toBe(0)
        ->and(DailyChallenge::count())->toBe(2);
});

it('keeps the day when no song is left for it', function () {
    $song = airedSong();
    $day = dayOf($song, -5);

    deactivate($song)->assertNotified('0 dias trocados.');

    expect($day->fresh()->song_id)->toBe($song->id);
});

it('brings back a different old song for each day when none is waiting', function () {
    $song = airedSong();
    $days = [dayOf($song, -30), dayOf($song, -20), dayOf($song, -10)];
    $old = [airedSong(), airedSong()];
    dayOf($old[0], -500);
    dayOf($old[1], -400);

    deactivate($song)->assertNotified('2 dias trocados.');

    expect([songOn(-30), songOn(-20)])->toEqualCanonicalizing([$old[0]->id, $old[1]->id])
        ->and($days[2]->fresh()->song_id)->toBe($song->id);
});

it('never hands a marked song to another marked song day', function () {
    $first = airedSong();
    $second = airedSong();
    $alreadyOff = airedSong();
    Song::whereKey($alreadyOff->id)->update(['active' => false]);
    $waiting = [airedSong(), airedSong(), airedSong()];
    dayOf($first, -5);
    dayOf($alreadyOff, -4);

    Livewire::test(ListGameSongs::class)
        ->callTableBulkAction('deactivate', [$first, $second, $alreadyOff], ['withdraw_aired' => true])
        ->assertNotified('2 dias trocados.');

    $ids = array_map(fn (Song $song) => $song->id, $waiting);

    expect(songOn(-5))->toBeIn($ids)->and(songOn(-4))->toBeIn($ids);
});

it('takes a song off the days on air from its form', function () {
    $song = airedSong();
    $waiting = airedSong();
    dayOf($song, -5);

    Livewire::test(EditGameSong::class, ['record' => $song->id])
        ->assertFormFieldIsHidden('withdraw_aired')
        ->fillForm(['active' => false])
        ->assertFormFieldIsVisible('withdraw_aired')
        ->fillForm(['withdraw_aired' => true])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['withdraw_aired' => false]);

    expect(songOn(-5))->toBe($waiting->id);
});

it('does not touch the days when the song is switched back on before saving', function () {
    $song = airedSong();
    airedSong();
    dayOf($song, -5);

    Livewire::test(EditGameSong::class, ['record' => $song->id])
        ->fillForm(['active' => false])
        ->fillForm(['withdraw_aired' => true])
        ->fillForm(['active' => true])
        ->call('save')
        ->assertNotNotified('0 dias trocados.');

    expect(songOn(-5))->toBe($song->id);
});

it('lists the days left with a deactivated song', function () {
    $off = airedSong();
    $left = dayOf($off, -5);
    $fine = dayOf(airedSong(), -4);
    Song::whereKey($off->id)->update(['active' => false]);

    Livewire::test(ListGameDailyChallenges::class)
        ->filterTable('inactive_song')
        ->assertCanSeeTableRecords([$left])
        ->assertCanNotSeeTableRecords([$fine]);
});

it('withdraws only deactivated songs, and only from days on air', function () {
    $off = airedSong();
    $on = airedSong();
    airedSong();
    airedSong();
    $aired = dayOf($off, -5);
    $upcoming = dayOf($off, 5);
    $untouched = dayOf($on, -4);
    Song::whereKey($off->id)->update(['active' => false]);

    $result = AiredDay::withdraw(Song::whereKey([$off->id, $on->id])->get());

    expect($result)->toBe(['replaced' => 1, 'kept' => 0])
        ->and(DailyChallenge::find($aired->id))->toBeNull()
        ->and($upcoming->fresh()->song_id)->toBe($off->id)
        ->and($untouched->fresh()->song_id)->toBe($on->id);
});

it('warns about today only when today is one of the days', function (int $offset, bool $mentioned) {
    $song = airedSong();
    dayOf($song, $offset);

    expect(str_contains(WithdrawFromAired::warning([$song->id]), 'hoje'))->toBe($mentioned);
})->with(['today' => [0, true], 'past' => [-1, false]]);

it('pulls from the end of the schedule, not from old days, when no song is waiting', function () {
    $song = airedSong();
    $old = airedSong();
    dayOf($old, -500);
    $past = [dayOf($song, -6), dayOf($song, -5)];
    $future = [airedSong(), airedSong(), airedSong()];
    foreach ($future as $offset => $scheduled) {
        dayOf($scheduled, $offset + 1);
    }
    $ids = array_map(fn (Song $song) => $song->id, $future);

    deactivate($song)->assertNotified('2 dias trocados.');

    // Taken from the last day backwards, so no other day changes and no date is left empty.
    expect([songOn(-6), songOn(-5)])->toBe([$ids[2], $ids[1]])
        ->and(DailyChallenge::upcoming()->count())->toBe(1)
        ->and(songOn(1))->toBe($ids[0])
        ->and(DailyChallenge::pluck('song_id')->duplicates())->toBeEmpty()
        ->and(songOn(-500))->toBe($old->id);
});

it('uses a song waiting for a day before pulling one from the schedule', function () {
    $song = airedSong();
    $waiting = airedSong();
    dayOf($song, -5);
    $scheduled = dayOf(airedSong(), 1);

    deactivate($song);

    expect(songOn(-5))->toBe($waiting->id)
        ->and($scheduled->fresh()->song_id)->toBe($scheduled->song_id);
});

it('passes over the last song when it repeats the franchise of the days around', function () {
    $song = airedSong('Alvo');
    dayOf(airedSong('Vizinho'), -6);
    dayOf($song, -5);
    $other = airedSong('Outro');
    $same = airedSong('Vizinho');
    dayOf($other, 1);
    dayOf($same, 2);

    deactivate($song);

    // The date it left takes the last song, and the agenda ends a day sooner.
    expect(songOn(-5))->toBe($other->id)
        ->and(songOn(1))->toBe($same->id)
        ->and(DailyChallenge::upcoming()->count())->toBe(1);
});
