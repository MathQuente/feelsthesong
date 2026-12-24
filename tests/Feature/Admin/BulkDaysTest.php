<?php

use App\Filament\Resources\Songs\Animes\ListAnimeSongs;
use App\Filament\Resources\Songs\General\ListGeneralSongs;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2024-05-10 12:00:00');
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
});

function bulkSong(string $artist = 'Artista', array $columns = []): Song
{
    static $next = 5000;

    return Song::create($columns + [
        'itunes_id' => $next++, 'title' => "Faixa {$next}", 'artist' => $artist, 'album' => 'Disco', 'genre' => 'Rock',
        'length' => 200, 'release_date' => '1990-01-01', 'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg', 'category' => 'geral',
    ]);
}

function bulkDay(Song $song, string $date): void
{
    DailyChallenge::create(['song_id' => $song->id, 'category' => $song->category, 'date' => $date]);
}

/** @return array<string, int> song id by date */
function agendaOf(string $category = 'geral'): array
{
    return DailyChallenge::where('category', $category)->orderBy('date')->get()
        ->mapWithKeys(fn (DailyChallenge $day) => [$day->date->toDateString() => $day->song_id])->all();
}

/** @param  list<Song>  $songs */
function putInDays(array $songs, string $position, string $page = ListGeneralSongs::class): object
{
    return Livewire::test($page)->callTableBulkAction('schedule', $songs, data: ['position' => $position]);
}

it('puts the marked songs on the days right before the first one', function () {
    bulkDay(bulkSong(), '2022-03-10');
    bulkDay(bulkSong(), '2024-05-10');
    $songs = [bulkSong('A'), bulkSong('B'), bulkSong('C')];

    putInDays($songs, 'before')->assertNotified();

    $agenda = agendaOf();
    expect(array_keys($agenda))->toBe(['2022-03-07', '2022-03-08', '2022-03-09', '2022-03-10', '2024-05-10'])
        ->and(collect($agenda)->take(3)->sort()->values()->all())->toBe(collect($songs)->pluck('id')->sort()->values()->all());
});

it('puts them after the last day, never before today', function (string $last, string $first) {
    bulkDay(bulkSong(), $last);

    putInDays([bulkSong('A'), bulkSong('B')], 'after');

    expect(array_keys(agendaOf())[1])->toBe($first);
})->with([
    'a future day' => ['2024-05-20', '2024-05-21'],
    'an old day' => ['2024-01-01', '2024-05-10'],
]);

it('ends an empty agenda yesterday', function () {
    putInDays([bulkSong('A'), bulkSong('B')], 'before');

    expect(array_keys(agendaOf()))->toBe(['2024-05-08', '2024-05-09']);
});

it('leaves out what already has a day, is deactivated or cannot be played', function () {
    $scheduled = bulkSong();
    bulkDay($scheduled, '2024-05-20');
    $off = bulkSong(columns: ['active' => false]);
    $coverless = bulkSong(columns: ['artwork_url' => null]);
    $good = bulkSong('Outro');

    Livewire::test(ListGeneralSongs::class)
        ->mountTableBulkAction('schedule', [$scheduled, $off, $coverless, $good])
        ->assertMountedActionModalSee(['1 já tem dia', '2 estão desativadas ou sem algum dado', '1 música, em 19/05/2024', '1 música, em 21/05/2024']);

    putInDays([$scheduled, $off, $coverless, $good], 'before');

    expect(agendaOf())->toBe(['2024-05-19' => $good->id, '2024-05-20' => $scheduled->id]);
});

it('changes nothing when none of the marked can take a day', function () {
    $scheduled = bulkSong();
    bulkDay($scheduled, '2024-05-20');

    putInDays([$scheduled], 'before')->assertNotified('Nenhuma das marcadas pode ganhar um dia.');

    expect(agendaOf())->toHaveCount(1);
});

it('refuses days before the year 2000', function () {
    bulkDay(bulkSong(), '2000-01-02');

    putInDays([bulkSong('A'), bulkSong('B')], 'before')->assertNotified('Não há dias livres antes: passaria de 01/01/2000.');

    expect(agendaOf())->toHaveCount(1);

    putInDays([bulkSong('C')], 'before');

    expect(array_key_first(agendaOf()))->toBe('2000-01-01');
});

it('takes every marked song even when one artist has to repeat', function () {
    putInDays(array_map(fn () => bulkSong('Jack Johnson'), range(1, 5)), 'before');

    expect(agendaOf())->toHaveCount(5);
});

it('keeps the artist of the neighbouring day away from the seam', function (string $position, string $neighbour, string $seam) {
    bulkDay(bulkSong('Queen', ['genre' => 'Pop']), $neighbour);
    $queen = bulkSong('Queen');
    $others = array_map(fn (string $artist) => bulkSong($artist, ['genre' => $artist]), ['A', 'B', 'C', 'D']);

    foreach (range(1, 8) as $try) {
        putInDays([$queen, ...$others], $position);

        expect(agendaOf()[$seam])->not->toBe($queen->id);
        DailyChallenge::whereDate('date', '!=', $neighbour)->delete();
    }
})->with([
    'before' => ['before', '2024-05-20', '2024-05-19'],
    'after' => ['after', '2024-05-20', '2024-05-21'],
]);

it('keeps each mode to its own agenda', function () {
    bulkDay(bulkSong(), '2022-01-10');
    $anime = bulkSong('FLOW', ['category' => 'animes', 'work' => 'Naruto', 'work_year' => 2002, 'work_genre' => 'Ação', 'details' => ['opening' => 'OP 1']]);

    putInDays([$anime], 'before', ListAnimeSongs::class);

    expect(agendaOf('animes'))->toBe(['2024-05-09' => $anime->id])
        ->and(agendaOf())->toHaveCount(1);
});

it('looks at the days of the same mode closest to the new ones, not the far ones', function (string $position, string $seam) {
    // A long agenda, with Queen only on the day that will touch the new ones.
    $edge = $position === 'before' ? '2024-06-01' : '2024-06-30';

    foreach (range(1, 30) as $day) {
        $date = sprintf('2024-06-%02d', $day);
        bulkDay($date === $edge ? bulkSong('Queen', ['genre' => 'Pop']) : bulkSong("Antigo {$day}", ['genre' => "G{$day}"]), $date);
        bulkDay(bulkSong('FLOW', ['category' => 'animes', 'genre' => 'Anime']), sprintf('2024-%02d-%02d', $position === 'before' ? 1 : 8, $day));
    }

    $queen = bulkSong('Queen');
    $others = array_map(fn (string $artist) => bulkSong($artist, ['genre' => $artist]), ['A', 'B', 'C', 'D']);

    foreach (range(1, 8) as $try) {
        putInDays([$queen, ...$others], $position);

        expect(agendaOf()[$seam])->not->toBe($queen->id);
        DailyChallenge::whereIn('song_id', [$queen->id, ...array_map(fn (Song $song) => $song->id, $others)])->delete();
    }
})->with([
    'before' => ['before', '2024-05-31'],
    'after' => ['after', '2024-07-01'],
]);

it('offers the days before by default and says the dates of each choice', function () {
    bulkDay(bulkSong(), '2024-05-08');

    Livewire::test(ListGeneralSongs::class)
        ->mountTableBulkAction('schedule', [bulkSong(), bulkSong(), bulkSong()])
        ->assertTableBulkActionDataSet(['position' => 'before'])
        ->assertMountedActionModalSee(['3 músicas, de 05/05/2024 a 07/05/2024 (no passado, públicos na hora)', '3 músicas, de 10/05/2024 a 12/05/2024'])
        ->assertMountedActionModalDontSee('12/05/2024 (no passado');
});

it('asks to try again when a day appears on the same date meanwhile', function () {
    $other = bulkSong();
    // Another request takes the date between the reading and the writing.
    DB::listen(function ($query) use ($other) {
        // The neighbours are the last thing read before writing.
        if (str_contains($query->sql, 'limit 14')) {
            DB::table('daily_challenges')->insertOrIgnore(['song_id' => $other->id, 'category' => 'geral', 'date' => '2024-05-09']);
        }
    });

    putInDays([bulkSong()], 'before')->assertNotified('A agenda mudou enquanto os dias eram criados. Tente de novo.');
});
