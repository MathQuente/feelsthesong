<?php

use App\Filament\Resources\DailyChallenges\General\ListGeneralDailyChallenges;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\MoveToFirst;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

/** @return array<int, array{int, string}> song and date of the days on air, by id */
function onAir(): array
{
    return DailyChallenge::query()->released()->get()->mapWithKeys(fn (DailyChallenge $day) => [$day->id => [$day->song_id, $day->date->toDateString()]])->all();
}

function firstDate(): string
{
    return DailyChallenge::orderBy('date')->firstOrFail()->date->toDateString();
}

it('gives the song a new day before the first and moves the queue up', function () {
    $days = agenda('ABCDEF', 3);
    $before = onAir();

    $result = bring($days, 'E');

    expect(queue())->toBe('EABCDF')
        ->and(firstDate())->toBe(today()->subDays(3)->toDateString())
        ->and(array_intersect_key(onAir(), $before))->toBe($before)
        ->and(dates())->toBe(collect(range(-3, 2))->map(fn (int $n) => today()->addDays($n)->toDateString())->all())
        ->and($result)->toMatchArray(['moved' => 1, 'leftOut' => 0])
        ->and(DB::table('retired_days')->count())->toBe(0);
});

it('takes several in the order of their dates, closing the gaps ahead', function () {
    $days = agenda('ABCDEFG', 3);

    $result = bring($days, 'FD');

    expect(queue())->toBe('DFABCEG')
        ->and(firstDate())->toBe(today()->subDays(4)->toDateString())
        ->and(DailyChallenge::whereDate('date', today()->addDay())->firstOrFail()->song->title)->toBe('E')
        ->and($result['end']->toDateString())->toBe(today()->addDays(2)->toDateString());
});

it('rewrites only the days ahead whose song changes', function () {
    $days = agenda('ABCDE', 1);

    bring($days, 'D');

    expect(DailyChallenge::find($days['B']->id)?->song_id)->toBe($days['B']->song_id)
        ->and(DailyChallenge::find($days['C']->id)?->song_id)->toBe($days['C']->song_id)
        ->and(DailyChallenge::find($days['D']->id))->toBeNull();
});

it('leaves nothing ahead when every day to come is taken', function () {
    $days = agenda('ABC', 1);

    bring($days, 'BC');

    expect(queue())->toBe('BCA')->and(DailyChallenge::upcoming()->count())->toBe(0);
});

it('works on a schedule with nothing on air yet', function () {
    $days = agenda('ABC', 0);

    bring($days, 'C');

    expect(queue())->toBe('CAB')->and(firstDate())->toBe(today()->toDateString());
});

it('does not take a song out of the game, but moves it up with the queue', function () {
    $days = agenda('ABCD', 1);
    // Quietly: deactivating would hand its upcoming days to another song.
    $days['B']->song->updateQuietly(['active' => false]);

    $result = bring($days, 'BD');

    expect(queue())->toBe('DABC')
        ->and($result)->toMatchArray(['moved' => 1, 'leftOut' => 1]);
});

it('leaves a song that already aired where it is', function () {
    $days = agenda('ABCD', 2);
    $days['D']->update(['song_id' => $days['A']->song_id]);

    $result = bring($days, 'D');

    expect(queue())->toBe('ABCA')->and($result)->toMatchArray(['moved' => 0, 'leftOut' => 1]);
});

it('takes a song marked on two days only once', function () {
    $days = agenda('ABCD', 1);
    $days['D']->update(['song_id' => $days['C']->song_id]);

    $result = bring($days, 'CD');

    expect(queue())->toBe('CABC')->and($result)->toMatchArray(['moved' => 1, 'leftOut' => 1]);
});

it('ignores days on air', function () {
    $days = agenda('ABC', 2);
    $before = onAir();

    $result = bring($days, 'AB');

    expect(queue())->toBe('ABC')->and(onAir())->toBe($before)->and($result['moved'])->toBe(0);
});

it('does not touch another mode', function () {
    $others = agenda('XYZ', 1, 'games');
    $days = agenda('ABC', 1);

    MoveToFirst::move('geral', [$days['B']->id, $others['Y']->id]);

    expect(queue())->toBe('BAC')->and(queue('games'))->toBe('XYZ');
});

it('hands the new day a result kept from an earlier change', function () {
    $days = agenda('ABC', 1);
    DB::table('retired_days')->insert(['day_id' => 999, 'song_id' => $days['C']->song_id, 'category' => 'geral', 'created_at' => now(), 'updated_at' => now()]);

    bring($days, 'C');

    expect(DailyChallenge::released('geral')->first()['was'] ?? null)->toBe([999]);
});

it('refuses to go before the year 2000', function () {
    $days = agenda('AB', 1);
    $days['A']->update(['date' => '2000-01-01']);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableAction('moveToFirst', $days['B'])
        ->assertMountedActionModalSee('passaria de 01/01/2000')
        ->callMountedTableAction()
        ->assertNotified('Não há dias livres antes: passaria de 01/01/2000.');

    expect(queue())->toBe('AB');
});

it('brings a song from its row, on the days still to come only', function () {
    $days = agenda('ABC', 2);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->assertTableActionHidden('moveToFirst', $days['B'])
        ->callTableAction('moveToFirst', $days['C'])
        ->assertNotified('1 música movida para antes do primeiro dia.');

    expect(queue())->toBe('CAB');
});

it('brings the marked songs at once', function () {
    $days = agenda('ABCD', 1);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->callTableBulkAction('moveToFirst', [$days['D'], $days['C']])
        ->assertNotified('2 músicas movidas para antes do primeiro dia.');

    expect(queue())->toBe('CDAB');
});

it('says what will change without naming any song', function () {
    $days = agenda('ABCDE', 2);
    $from = today()->subDays(3)->format('d/m/Y');
    $to = today()->subDays(2)->format('d/m/Y');

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableBulkAction('moveToFirst', [$days['C'], $days['D']])
        ->assertMountedActionModalSee("2 músicas ganham dias novos antes do primeiro, de {$from} a {$to}.")
        ->assertMountedActionModalSee('públicos na hora')
        ->assertMountedActionModalSee('A agenda passa a terminar em '.today()->addDay()->format('d/m/Y'))
        ->assertMountedActionModalSee('Não dá para desfazer');
});

it('does not call a day still to come public', function () {
    $days = agenda('AB', 0);
    $days['A']->update(['date' => today()->addDays(10)->toDateString()]);
    $days['B']->update(['date' => today()->addDays(11)->toDateString()]);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableAction('moveToFirst', $days['B'])
        ->assertMountedActionModalSee('antes do primeiro')
        ->assertMountedActionModalDontSee('públicos na hora')
        ->assertMountedActionModalDontSee('Não dá para desfazer');
});

it('says when nothing will change', function () {
    $days = agenda('ABC', 1);
    $days['C']->update(['song_id' => $days['A']->song_id]);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableAction('moveToFirst', $days['C'])
        ->assertMountedActionModalSee('Nada vai mudar')
        ->callMountedTableAction()
        ->assertNotified('Nada mudou.');
});

it('keeps a revealed day from showing the song that took its place', function () {
    $days = agenda('ABCD', 1);

    // The day of C gets D once B leaves the queue.
    $page = Livewire::test(ListGeneralDailyChallenges::class)->callTableAction('reveal', $days['C']);
    $page->callTableAction('moveToFirst', $days['B']);

    foreach (DailyChallenge::all() as $day) {
        $page->assertTableColumnFormattedStateSet('song.title', '••••••••', $day);
    }
});

it('says when no day is left ahead', function () {
    $days = agenda('ABC', 1);

    Livewire::test(ListGeneralDailyChallenges::class)
        ->mountTableBulkAction('moveToFirst', [$days['B'], $days['C']])
        ->assertMountedActionModalSee('Não sobra nenhum dia à frente');
});
