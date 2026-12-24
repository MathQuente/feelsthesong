<?php

use App\Filament\Resources\DailyChallenges\General\ListGeneralDailyChallenges;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\MoveToFirst;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
});

function queuedSong(string $title, string $category = 'geral'): Song
{
    static $next = 7000;

    return Song::create([
        'itunes_id' => $next++, 'title' => $title, 'artist' => "Artista {$next}", 'album' => 'Disco', 'genre' => 'Pop',
        'length' => 100, 'release_date' => '2010-01-01', 'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg', 'category' => $category,
    ]);
}

/**
 * One day per letter, the first `$aired` of them on air (the last of those is today).
 *
 * @return array<string, DailyChallenge> by letter
 */
function agenda(string $letters, int $aired, string $category = 'geral'): array
{
    $days = [];

    foreach (str_split($letters) as $i => $letter) {
        $days[$letter] = DailyChallenge::create([
            'song_id' => queuedSong($letter, $category)->id,
            'date' => today()->addDays($i - $aired + 1)->toDateString(),
            'category' => $category,
        ]);
    }

    return $days;
}

function queue(string $category = 'geral'): string
{
    return DailyChallenge::with('song')->where('category', $category)->orderBy('date')->get()
        ->map(fn (DailyChallenge $day) => $day->song->title)->implode('');
}

/** @param  array<string, DailyChallenge>  $days */
function bring(array $days, string $letters): array
{
    return MoveToFirst::move('geral', array_map(fn (string $letter) => $days[$letter]->id, str_split($letters)));
}

function dates(): array
{
    return DailyChallenge::orderBy('date')->get()->map(fn (DailyChallenge $day) => $day->date->toDateString())->all();
}

it('brings one song to the first day and pushes the others forward', function () {
    $days = agenda('ABCDEF', 3);
    $before = dates();

    $result = bring($days, 'E');

    expect(queue())->toBe('EABCDF')
        ->and(dates())->toBe($before)
        ->and($result)->toMatchArray(['moved' => 1, 'leftOut' => 0, 'aired' => 3, 'repeats' => 2, 'position' => 1]);
});

it('keeps the order of the dates among several, whatever the order they were marked in', function () {
    $days = agenda('ABCDEFG', 3);

    $result = bring($days, 'FD');

    expect(queue())->toBe('DFABCEG')
        ->and($result)->toMatchArray(['moved' => 2, 'aired' => 3, 'repeats' => 3]);
});

it('takes more songs than there are days on air', function () {
    $days = agenda('ABCDE', 1);

    $result = bring($days, 'CDE');

    expect(queue())->toBe('CDEAB')
        ->and($result)->toMatchArray(['aired' => 1, 'repeats' => 1]);
});

it('gives new ids only to the days that changed', function () {
    $days = agenda('ABCD', 2);

    bring($days, 'C');

    expect(DailyChallenge::whereKey([$days['A']->id, $days['B']->id, $days['C']->id])->count())->toBe(0)
        ->and(DailyChallenge::find($days['D']->id)?->song_id)->toBe($days['D']->song_id)
        ->and(DailyChallenge::count())->toBe(4);
});

it('leaves a day whose song is out of the game where it is', function (string $out, string $expected, int $position) {
    $days = agenda('ABCDE', 3);
    // Quietly: deactivating would hand its upcoming days to another song.
    $days[$out]->song->updateQuietly(['active' => false]);

    $result = bring($days, 'E');

    expect(queue())->toBe($expected)
        ->and($result['position'])->toBe($position)
        ->and(DailyChallenge::find($days[$out]->id)?->song_id)->toBe($days[$out]->song_id);
})->with([
    'the first day' => ['A', 'AEBCD', 2],
    'a day in the middle' => ['B', 'EBACD', 1],
]);

it('ignores days on air and songs out of the game', function () {
    $days = agenda('ABCD', 2);
    $days['D']->song->updateQuietly(['active' => false]);

    $result = bring($days, 'ABD');

    expect(queue())->toBe('ABCD')
        ->and($result)->toMatchArray(['moved' => 0, 'leftOut' => 3])
        ->and(DailyChallenge::find($days['A']->id))->not->toBeNull();
});

it('moves a song that holds two days once for each day marked', function () {
    $days = agenda('ABC', 1);
    $days['C']->update(['song_id' => $days['A']->song_id]);

    bring($days, 'C');

    expect(queue())->toBe('AAB')->and(DailyChallenge::count())->toBe(3);
});

it('does not touch another mode', function () {
    $others = agenda('XY', 2, 'games');
    $days = agenda('AB', 1);

    $result = MoveToFirst::move('geral', [$days['B']->id, $others['Y']->id]);

    expect(queue())->toBe('BA')->and(queue('games'))->toBe('XY')->and($result['position'])->toBe(1);
});

it('brings a song from its row, on the days still to come only', function () {
    $days = agenda('ABC', 2);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->assertTableActionHidden('moveToFirst', $days['B'])
        ->callTableAction('moveToFirst', $days['C'])
        ->assertNotified('1 música movida a partir do nº 1.');

    expect(queue())->toBe('CAB');
});

it('brings the marked songs at once', function () {
    $days = agenda('ABCD', 1);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->callTableBulkAction('moveToFirst', [$days['D'], $days['C']])
        ->assertNotified('2 músicas movidas a partir do nº 1.');

    expect(queue())->toBe('CDAB');
});

it('says what will change without naming any song', function () {
    $days = agenda('ABCD', 2);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableBulkAction('moveToFirst', [$days['C'], $days['D']])
        ->assertMountedActionModalSee('2 músicas vão para o começo da agenda')
        ->assertMountedActionModalSee('2 dias que já saíram mudam de música')
        ->assertMountedActionModalSee('2 músicas que já saíram vão tocar de novo');
});

it('keeps a revealed day from showing the song that took its place', function () {
    $days = agenda('ABC', 1);

    $page = Livewire::test(ListGeneralDailyChallenges::class)->callTableAction('reveal', $days['B']);
    $page->callTableAction('moveToFirst', $days['C']);

    foreach (DailyChallenge::all() as $day) {
        $page->assertTableColumnFormattedStateSet('song.title', '••••••••', $day);
    }
});

it('says nothing changed when the song already opens the schedule', function () {
    $days = agenda('AB', 0);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableAction('moveToFirst', $days['A'])
        ->assertMountedActionModalSee('a agenda já começa assim')
        ->callMountedTableAction()
        ->assertNotified('Nada mudou.');

    expect(queue())->toBe('AB')->and(DailyChallenge::find($days['A']->id))->not->toBeNull();
});

it('does not count a day that stays as a repeat', function () {
    $days = agenda('ABC', 1);
    $days['C']->update(['song_id' => $days['A']->song_id]);

    expect(bring($days, 'B')['repeats'])->toBe(1);
});
