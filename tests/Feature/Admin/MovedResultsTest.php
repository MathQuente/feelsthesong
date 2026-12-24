<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ScheduleRewrite;
use App\Support\ScheduleShuffler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function playedSong(string $title): Song
{
    static $next = 9000;

    return Song::create([
        'itunes_id' => $next++, 'title' => $title, 'artist' => "Artista {$next}", 'album' => 'Disco', 'genre' => 'Pop',
        'length' => 100, 'release_date' => '2010-01-01', 'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg',
    ]);
}

/** One day per letter; the offset of the first one is counted from today. */
function calendar(string $letters, int $from): void
{
    foreach (str_split($letters) as $i => $letter) {
        DailyChallenge::create(['song_id' => playedSong($letter)->id, 'date' => today()->addDays($from + $i)->toDateString()]);
    }
}

function on(int $offset): DailyChallenge
{
    return DailyChallenge::with('song')->whereDate('date', today()->addDays($offset))->sole();
}

/** Rotates the songs so those of the days at these offsets open the schedule, as a shuffle might. */
function pull(int ...$offsets): void
{
    $days = DailyChallenge::orderBy('date')->get();
    $picked = array_map(fn (int $offset) => on($offset)->id, $offsets);
    $window = $days->filter(fn (DailyChallenge $day) => $day->date->lte(on(max($offsets))->date))->values();
    $songs = $window->whereIn('id', $picked)->concat($window->whereNotIn('id', $picked))->pluck('song_id')->values();

    ScheduleRewrite::write($days, $window->mapWithKeys(fn (DailyChallenge $day, int $i) => [$day->id => $songs[$i]])
        ->reject(fn (int $songId, int $id) => $days->find($id)?->song_id === $songId)->all());
}

/** @return array<string, list<string>> by the song now on each released day, the songs' former day ids named by date offset */
function formerDays(array $ids): array
{
    $was = [];

    foreach (DailyChallenge::released('geral') as $day) {
        if (isset($day['was'])) {
            $was[DailyChallenge::find($day['id'])->song->title] = array_map(fn (int $id) => $ids[$id], $day['was']);
        }
    }

    return $was;
}

/** @return array<int, int> offset by day id, as the calendar is now */
function offsets(): array
{
    return DailyChallenge::all()->mapWithKeys(fn (DailyChallenge $day) => [$day->id => (int) today()->diffInDays($day->date)])->all();
}

it('keeps what the days on air held, and only those', function () {
    calendar('ABCD', -1);
    $onAir = [on(-1)->id, on(0)->id];

    pull(2);

    expect(DB::table('retired_days')->orderBy('day_id')->pluck('day_id')->all())->toBe($onAir);
});

it('gives the past days the results of their songs, and none to today', function () {
    // Days -3 to 0 are on air: A B C D. Pulling E gives E A B C.
    calendar('ABCDE', -3);
    $ids = offsets();

    pull(1);

    // A moved to -2 and B to -1; C moved to today, which comes unplayed.
    expect(formerDays($ids))->toBe(['A' => [-3], 'B' => [-2]]);
});

it('leaves today and as many days as songs pulled without a result', function () {
    calendar('ABCDEFG', -3);
    $ids = offsets();

    pull(1, 2, 3);

    // E F G A: the three past days get new songs, and A lands on today.
    expect(on(0)->song->title)->toBe('A')
        ->and(formerDays($ids))->toBe([]);
});

it('follows the song through two changes', function () {
    calendar('ABCDE', -3);
    $ids = offsets();

    pull(1);
    $ids += offsets();
    pull(1);

    // D E A B after the second pull: A is on -1, having been at -3 and then -2.
    expect(formerDays($ids)['A'])->toBe([-2, -3]);
});

it('gives a song on two days to the oldest one', function () {
    calendar('ABC', -3);
    $was = on(-1)->id;
    DB::table('retired_days')->insert(['day_id' => 999, 'song_id' => on(-3)->song_id, 'category' => 'geral', 'created_at' => now(), 'updated_at' => now()]);
    DailyChallenge::whereKey($was)->update(['song_id' => on(-3)->song_id]);

    expect(DailyChallenge::released('geral')->pluck('was', 'number')->filter()->all())->toBe([1 => [999]]);

    $this->get('/play/3')->assertInertia(fn (Assert $page) => $page->where('challenge.was', []));
    $this->get('/play/1')->assertInertia(fn (Assert $page) => $page->where('challenge.was', [999]));
});

it('tells the game page, the past days and the statistics', function () {
    calendar('ABCD', -2);
    $old = on(-2)->id;

    pull(1);

    $this->get('/play/2')->assertInertia(fn (Assert $page) => $page->where('challenge.was', [$old]));
    $this->get('/play/dias')->assertInertia(fn (Assert $page) => $page->where('days.1.was', [$old])->missing('days.0.was'));
    $this->getJson('/play/estatisticas/dias')->assertJsonPath('days.1.was', [$old])->assertJsonMissingPath('days.2.was');
});

it('asks for the former days once, however many days there are', function () {
    calendar('ABCDEFGH', -7);
    DB::enableQueryLog();

    DailyChallenge::released('geral');

    expect(DB::getQueryLog())->toHaveCount(2);
});

it('keeps them after a shuffle of the days that are over', function (string $which) {
    calendar('ABCDEF', -6);
    $before = DailyChallenge::pluck('song_id', 'id')->all();

    foreach (range(1, 8) as $_) {
        ScheduleShuffler::shuffle('geral', $which);

        if (DB::table('retired_days')->count() > 0) {
            break;
        }
    }

    $retired = DB::table('retired_days')->pluck('song_id', 'day_id')->all();

    expect($retired)->not->toBe([]);

    foreach ($retired as $dayId => $songId) {
        expect(DailyChallenge::find($dayId))->toBeNull()
            ->and($before[$dayId] ?? $songId)->toBe($songId);
    }
})->with(['released', 'all']);
