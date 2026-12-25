<?php

use App\Filament\Resources\DailyResults\Animes\ListAnimeDailyResults;
use App\Filament\Resources\DailyResults\Games\ListGameDailyResults;
use App\Filament\Resources\DailyResults\General\ListGeneralDailyResults;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\DailyResults;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['admin@example.com']]);
    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function panelSong(string $title, string $category): Song
{
    static $next = 7000;

    return Song::create([
        'itunes_id' => $next++,
        'title' => $title,
        'artist' => 'Someone',
        'album' => 'Disco',
        'genre' => 'Pop',
        'release_date' => '2000-01-01',
        'length' => 180,
        'preview_url' => 'https://example.com/a.m4a',
        'category' => $category,
    ]);
}

function airedDay(int $daysFromToday, string $title = 'A song', string $category = 'geral'): DailyChallenge
{
    return DailyChallenge::create([
        'category' => $category,
        'date' => today()->addDays($daysFromToday)->toDateString(),
        'song_id' => panelSong($title, $category)->id,
    ]);
}

function played(DailyChallenge $day, int $outcome, int $times = 1): void
{
    foreach (range(1, $times) as $ignored) {
        DailyResults::record($day, $outcome);
    }
}

test('adds up each day, apart by tab', function () {
    $day = airedDay(-1);
    played($day, 2, 3);
    played($day, DailyResults::LOST);
    // Played on its own day, a day ago.
    $this->travel(-1)->days();
    played($day, 1);
    $this->travelBack();

    Livewire::test(ListGeneralDailyResults::class)
        ->assertTableColumnStateSet('plays', 5, $day)
        ->assertTableColumnStateSet('wins', 4, $day)
        ->assertTableColumnFormattedStateSet('win_rate', '80%', $day)
        ->assertTableColumnStateSet('won_1', 1, $day)
        ->assertTableColumnStateSet('won_2', 3, $day)
        ->assertTableColumnStateSet('lost', 1, $day)
        ->set('activeTab', 'on_day')
        ->assertTableColumnStateSet('plays', 1, $day)
        ->set('activeTab', 'later')
        ->assertTableColumnStateSet('plays', 4, $day)
        ->assertTableColumnStateSet('won_1', 0, $day);
});

test('counts only what was played in its own mode', function () {
    $day = airedDay(0);
    played($day, 1);
    // The same song, played while it belonged to another mode.
    $day->category = 'animes';
    played($day, 1);

    Livewire::test(ListGeneralDailyResults::class)->assertTableColumnStateSet('plays', 1, $day);
});

test('lists only the days on air of its own mode', function () {
    $today = airedDay(0);
    $tomorrow = airedDay(1);
    $anime = airedDay(0, category: 'animes');
    $game = airedDay(0, category: 'games');

    Livewire::test(ListGeneralDailyResults::class)->assertCanSeeTableRecords([$today])->assertCanNotSeeTableRecords([$tomorrow, $anime, $game]);
    Livewire::test(ListAnimeDailyResults::class)->assertCanSeeTableRecords([$anime])->assertCanNotSeeTableRecords([$today, $game]);
    Livewire::test(ListGameDailyResults::class)->assertCanSeeTableRecords([$game])->assertCanNotSeeTableRecords([$today, $anime]);
});

test('sorts by plays and by rate, with unplayed days last both ways', function () {
    $hard = airedDay(-3);
    played($hard, DailyResults::LOST, 3);
    played($hard, 1);
    $easy = airedDay(-2);
    played($easy, 1);
    $unplayed = airedDay(-1);

    Livewire::test(ListGeneralDailyResults::class)
        ->sortTable('win_rate', 'desc')->assertCanSeeTableRecords([$easy, $hard, $unplayed], inOrder: true)
        ->sortTable('win_rate', 'asc')->assertCanSeeTableRecords([$hard, $easy, $unplayed], inOrder: true)
        ->sortTable('plays', 'desc')->assertCanSeeTableRecords([$hard, $easy, $unplayed], inOrder: true)
        ->assertTableColumnStateSet('plays', 0, $unplayed)
        ->assertTableColumnStateSet('win_rate', null, $unplayed);
});

test('does not name the songs until asked', function () {
    $day = airedDay(0, 'Secret title');

    Livewire::test(ListGeneralDailyResults::class)
        ->assertDontSee('Secret title')
        ->callTableAction('reveal', $day)
        ->assertSee('Secret title')
        ->callTableAction('reveal', $day)
        ->assertDontSee('Secret title')
        ->callAction('antiSpoiler')
        ->assertSee('Secret title');

    // The choice is the same one the schedule follows.
    expect(session('admin.anti_spoiler'))->toBeFalse();
});

test('opens from the menu address of each mode', function (string $category) {
    // The panel asks for the second factor before any page.
    auth()->user()->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->get("/admin/{$category}/results")->assertOk()->assertSee('Nenhum dia no ar');
})->with(DailyChallenge::CATEGORIES);
