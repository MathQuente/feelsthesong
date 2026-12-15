<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ScheduleSpacer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function makeSong(int $id = 1, string $title = 'Maré Alta — Ao Vivo'): Song
{
    return Song::create([
        'itunes_id' => $id,
        'title' => $title,
        'artist' => 'Grupo Farol',
        'album' => 'Janelas',
        'genre' => 'MPB',
        'length' => 222,
        'release_date' => '1998-05-01',
        'preview_url' => 'https://example.com/preview.m4a',
    ]);
}

function makeChallenge(string $date, int $id = 1): DailyChallenge
{
    return DailyChallenge::create(['song_id' => makeSong($id)->id, 'date' => $date]);
}

function state(DailyChallenge $challenge, array $guesses = [])
{
    return test()->getJson("/play/{$challenge->id}/state?".http_build_query(['guesses' => $guesses]));
}

it('does not send the answer with the page', function () {
    makeChallenge(today()->toDateString());

    $this->get('/play')->assertInertia(fn (Assert $page) => $page
        ->where('challenge.preview_url', 'https://example.com/preview.m4a')
        ->missing('challenge.song'));
});

it('does not open or link to future challenges', function () {
    $current = makeChallenge(today()->toDateString());
    $future = makeChallenge(today()->addDay()->toDateString(), 2);

    $this->get('/play')->assertInertia(fn (Assert $page) => $page->where('nextId', null));
    $this->get("/play/{$future->id}")->assertNotFound();
    state($future)->assertNotFound();
    state($current)->assertOk();
});

it('unlocks one hint per miss and hides the song while playing', function () {
    $challenge = makeChallenge(today()->toDateString());

    state($challenge, ['errada', ''])
        ->assertJson(['status' => 'playing', 'attempts' => 2])
        ->assertJsonCount(2, 'hints')
        ->assertJsonPath('song', null);
});

it('accepts the title with or without the artist, even with a separator in it', function (string $guess) {
    $challenge = makeChallenge(today()->toDateString());

    state($challenge, ['errada', $guess])
        ->assertJson(['status' => 'won', 'attempts' => 1])
        ->assertJsonPath('song.title', 'Maré Alta — Ao Vivo');
})->with(['maré alta — ao vivo', 'Maré Alta — Ao Vivo — Grupo Farol']);

it('reveals the song after six misses', function () {
    $challenge = makeChallenge(today()->toDateString());

    state($challenge, array_fill(0, 6, ''))
        ->assertJson(['status' => 'lost', 'attempts' => 6])
        ->assertJsonPath('song.artist', 'Grupo Farol');
});

it('schedules from today when the old schedule has run out', function () {
    makeChallenge(today()->subDays(5)->toDateString());
    makeSong(2);

    $this->artisan('app:generate-daily-challenges')->assertSuccessful();

    expect(DailyChallenge::whereDate('date', today())->exists())->toBeTrue();
});

it('refuses a start date that overlaps the schedule', function () {
    makeChallenge(today()->addDay()->toDateString());
    makeSong(2);

    $this->artisan('app:generate-daily-challenges', ['--start' => today()->toDateString()])->assertFailed();

    expect(DailyChallenge::count())->toBe(1);
});

it('does not give the title away in the album hint', function (string $title, string $album, string $hint) {
    $song = makeSong(9, $title);
    $song->album = $album;

    expect($song->hints()[2]['value'])->toBe($hint);
})->with([
    'single' => ['Tuas Águas (feat. Gabriela Rocha)', 'Tuas Águas (feat. Gabriela Rocha) - Single', 'Tuas Águas - Single'],
    'guest artist in the album' => ['Outra', 'Ao Vivo [feat. Gabriela Rocha]', 'Ao Vivo'],
    'title track' => ['Tuas Águas (Ao Vivo)', 'TUAS AGUAS', 'Tem o nome da música'],
    'short title inside a word' => ['Ar', 'Mar Aberto', 'Mar Aberto'],
    'ordinary album' => ['Tuas Águas', 'Janelas', 'Janelas'],
]);

it('reorders only future days and spaces out genres', function () {
    $genres = ['Rap', 'Hip-Hop/Rap', 'Rap', 'Samba', 'Pagode', 'Samba', 'MPB', 'MPB', 'MPB', 'Pop', 'Pop', 'Pop'];

    foreach ($genres as $i => $genre) {
        $song = makeSong($i + 1);
        $song->update(['genre' => $genre, 'artist' => "Artista {$i}"]);
        DailyChallenge::create(['song_id' => $song->id, 'date' => today()->addDays($i)]);
    }

    $today = DailyChallenge::whereDate('date', today())->value('song_id');
    $before = DailyChallenge::pluck('song_id')->sort()->values();

    $this->artisan('app:reorder-daily-challenges')->assertSuccessful();

    $future = DailyChallenge::with('song')->whereDate('date', '>', today())->orderBy('date')->get()
        ->map(fn ($challenge) => ScheduleSpacer::group($challenge->song->genre));

    expect(DailyChallenge::whereDate('date', today())->value('song_id'))->toBe($today)
        ->and(DailyChallenge::pluck('song_id')->sort()->values()->all())->toBe($before->all())
        ->and($future->take(6)->sliding(2)->every(fn ($pair) => $pair->unique()->count() === 2))->toBeTrue();
});
