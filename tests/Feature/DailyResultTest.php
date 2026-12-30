<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function resultSong(string $title, string $category): Song
{
    static $next = 5000;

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

function resultDay(int $daysFromToday = 0, string $category = 'geral'): DailyChallenge
{
    return DailyChallenge::create([
        'category' => $category,
        'date' => today()->addDays($daysFromToday)->toDateString(),
        'song_id' => resultSong('Right One', $category)->id,
    ]);
}

function finish(DailyChallenge $day, array $guesses)
{
    return test()->postJson(route('daily-challenge.result', $day), ['guesses' => $guesses]);
}

function totalsByOutcome(): array
{
    return DB::table('daily_results')->orderBy('outcome')->pluck('total', 'outcome')->all();
}

test('counts the attempt that got it, and a lost round as zero', function () {
    $day = resultDay();

    finish($day, ['Right One - Someone'])->assertOk()->assertJson(['counted' => true]);
    finish($day, ['Right One - Someone'])->assertOk();
    finish($day, [null, null, null, null, null, 'Right One - Someone'])->assertOk();
    finish($day, [null, null, null, null, null, null])->assertOk();

    expect(totalsByOutcome())->toEqual([0 => 1, 1 => 2, 6 => 1]);
});

test('keeps the day itself apart from later plays', function () {
    $past = resultDay(-1);

    finish(resultDay(), ['Right One - Someone']);
    finish($past, ['Right One - Someone']);

    expect((bool) DB::table('daily_results')->where('song_id', $past->song_id)->value('on_day'))->toBeFalse()
        ->and((bool) DB::table('daily_results')->where('song_id', '!=', $past->song_id)->value('on_day'))->toBeTrue();
});

test('does not count a round still open', function (array $guesses) {
    finish(resultDay(), $guesses)->assertStatus(422);

    expect(totalsByOutcome())->toBe([]);
})->with([[[]], [['wrong']], [[null, null, null, null, null]]]);

test('does not count a day still to come', function () {
    finish(resultDay(1), ['Right One - Someone'])->assertNotFound();

    expect(totalsByOutcome())->toBe([]);
});

test('does not count whoever is signed in to the panel', function () {
    $this->actingAs(User::factory()->create());

    finish(resultDay(), ['Right One - Someone'])->assertOk()->assertJson(['counted' => false]);

    expect(totalsByOutcome())->toBe([]);
});

test('refuses more guesses than a round has', function () {
    finish(resultDay(), array_fill(0, 7, null))->assertUnprocessable()->assertJsonValidationErrors('guesses');
});

test('limits how often one address may report', function () {
    $day = resultDay();

    foreach (range(1, 20) as $ignored) {
        finish($day, ['Right One - Someone'])->assertOk();
    }

    finish($day, ['Right One - Someone'])->assertTooManyRequests();
});
