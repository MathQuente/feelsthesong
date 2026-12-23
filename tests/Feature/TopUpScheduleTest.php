<?php

use App\Filament\Resources\Songs\General\ListGeneralSongs;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\AgendaTopUp;
use App\Support\Discovery\GeneralSource;
use App\Support\Discovery\Source;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
});

/** A source that offers these groups, or fails. */
function offering(array $batches, bool $broken = false): void
{
    app()->instance(GeneralSource::class, new class($batches, $broken) implements Source
    {
        public function __construct(private array $batches, private bool $broken) {}

        public function batches(): iterable
        {
            if ($this->broken) {
                throw new RuntimeException('down');
            }

            foreach ($this->batches as $lines) {
                yield ['lines' => $lines, 'work' => [], 'openings' => []];
            }
        }
    });
}

/** The stores answer each search with the song asked for, except the ones named. */
function storesKnowEverything(array $unknown = [], string $album = 'Disco', string $genre = 'Rock'): void
{
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => []]),
        'itunes.apple.com/*' => function ($request) use ($unknown, $album, $genre) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $title = trim(str_replace('Banda', '', $query['term']));

            return Http::response(['results' => in_array($title, array_map('strtolower', $unknown), true) ? [] : [[
                'trackId' => crc32($title), 'trackName' => $title, 'artistName' => 'Banda', 'collectionName' => $album,
                'primaryGenreName' => $genre, 'trackTimeMillis' => 200000, 'releaseDate' => '1990-01-01T00:00:00Z',
                'previewUrl' => 'https://audio-ssl.itunes.apple.com/a.m4a', 'artworkUrl100' => 'https://is1-ssl.mzstatic.com/a/100x100bb.jpg',
            ]]]);
        },
    ]);
}

function topUpSong(string $title, array $days = [], array $columns = []): Song
{
    $song = Song::create($columns + [
        'itunes_id' => crc32('old '.$title), 'title' => $title, 'artist' => "Artista {$title}", 'album' => 'A', 'genre' => 'Rock',
        'length' => 200, 'release_date' => '1990-01-01', 'preview_url' => 'https://example.com/a', 'artwork_url' => 'https://example.com/a.jpg', 'category' => 'geral',
    ]);

    foreach ($days as $offset) {
        DailyChallenge::create(['song_id' => $song->id, 'category' => 'geral', 'date' => today()->addDays($offset)->toDateString()]);
    }

    return $song;
}

/** Fills the agenda from tomorrow with one song of its own per day. */
function daysAhead(int $count): void
{
    foreach (range(1, $count) as $offset) {
        topUpSong("Futura {$offset}", [$offset]);
    }
}

/** @return list<string> */
function lines(int $from, int $to): array
{
    return array_map(fn (int $i) => "Banda - Nova {$i}", range($from, $to));
}

it('leaves a mode with 60 days or more alone', function () {
    daysAhead(60);
    offering([], broken: true);

    expect(AgendaTopUp::run('geral')['ran'])->toBeFalse()
        ->and(AgendaTopUp::ahead('geral'))->toBe(60);
});

it('looks for songs under 60 days and stops at 90, only with sure matches', function () {
    daysAhead(59);
    storesKnowEverything(['Nova 2']);
    offering([lines(1, 20), lines(21, 50)]);

    $result = AgendaTopUp::run('geral');

    expect($result)->toMatchArray(['ran' => true, 'found' => 31, 'repeated' => 0, 'scheduled' => 31])
        ->and(AgendaTopUp::ahead('geral'))->toBe(90)
        ->and(Song::whereNotNull('auto_added_at')->count())->toBe(31)
        ->and(Song::where('title', 'nova 2')->exists())->toBeFalse()
        ->and(Song::where('title', 'nova 3')->exists())->toBeTrue();
});

it('gives days to songs without one before looking for more', function () {
    daysAhead(10);
    $waiting = topUpSong('Esperando');
    storesKnowEverything();
    offering([]);

    expect(AgendaTopUp::run('geral')['scheduled'])->toBe(1)
        ->and($waiting->dailyChallenges()->count())->toBe(1);
});

it('does not add what the catalogue already has, and asks no store about it', function () {
    daysAhead(59);
    Http::fake();
    offering([['Artista Futura 1 - Futura 1 (Remastered)']]);

    expect(AgendaTopUp::run('geral')['found'])->toBe(0);
    Http::assertNothingSent();
});

it('brings back the longest off the air, only up to 14 days ahead', function () {
    foreach (range(1, 30) as $i) {
        // The higher the number, the longer ago.
        topUpSong("Antiga {$i}", [-$i]);
    }
    topUpSong('Hoje', [0, -500]);
    offering([], broken: true);

    $result = AgendaTopUp::run('geral');
    $back = DailyChallenge::upcoming()->with('song')->get()->map(fn ($day) => $day->song->title);

    expect($result['repeated'])->toBe(14)
        ->and($back->unique()->count())->toBe(14)
        ->and($back->sort()->values()->all())->toBe(collect(range(17, 30))->map(fn ($i) => "Antiga {$i}")->sort()->values()->all())
        ->and(DailyChallenge::whereDate('date', today())->first()->song->title)->toBe('Hoje')
        ->and(DailyChallenge::whereDate('date', '<', today())->count())->toBe(31);

    // Run again the same day, nothing moves.
    expect(AgendaTopUp::run('geral'))->toMatchArray(['repeated' => 0, 'scheduled' => 0]);
});

it('does not repeat while 14 days or more are left', function () {
    daysAhead(14);
    topUpSong('Antiga', [-3]);
    offering([]);

    expect(AgendaTopUp::run('geral')['repeated'])->toBe(0);
});

it('gives today a song when the mode had run out', function () {
    foreach (range(1, 20) as $i) {
        topUpSong("Antiga {$i}", [-$i]);
    }
    offering([]);

    expect(AgendaTopUp::run('geral')['repeated'])->toBe(15)
        ->and(DailyChallenge::whereDate('date', today())->exists())->toBeTrue();
});

it('changes nothing in a dry run', function () {
    daysAhead(5);
    topUpSong('Antiga', [-3]);
    storesKnowEverything();
    offering([lines(1, 3)]);

    $days = DailyChallenge::count();

    expect(AgendaTopUp::run('geral', dryRun: true)['found'])->toBe(3)
        ->and(DailyChallenge::count())->toBe($days)
        ->and(Song::whereNotNull('auto_added_at')->exists())->toBeFalse();
});

it('gives up for the day when iTunes keeps asking to wait', function () {
    daysAhead(5);
    topUpSong('Antiga', [-3]);
    Http::fake(['api.deezer.com/*' => Http::response(['data' => []]), 'itunes.apple.com/*' => Http::response('', 429)]);
    offering([lines(1, 3), lines(4, 6)]);

    expect(AgendaTopUp::run('geral'))->toMatchArray(['found' => 0, 'repeated' => 1]);
    Sleep::assertSlept(fn ($time) => (int) $time->totalSeconds === 60, 3);
});

it('gives the day of a removed song to one that aired long ago when none is waiting', function () {
    $out = topUpSong('Sai', [2]);
    topUpSong('Recente', [-1]);
    $old = topUpSong('Antiga', [-30]);
    // Only the oldest fifty are drawn from: with two, either may come.
    $out->update(['active' => false]);

    expect(DailyChallenge::upcoming()->first()->song_id)->toBeIn([$old->id, Song::where('title', 'Recente')->value('id')]);
});

it('runs from the command line and says counts only', function () {
    daysAhead(60);

    $this->artisan('app:top-up-schedule', ['--category' => 'geral'])
        ->expectsOutput('geral: 60 days ahead, nothing to do.')
        ->assertSuccessful();
    $this->artisan('app:top-up-schedule', ['--category' => 'x'])->assertFailed();
});

it('leaves out what nobody is there to judge', function (string $album) {
    daysAhead(59);
    storesKnowEverything(album: $album);
    offering([lines(1, 3)]);

    expect(AgendaTopUp::run('geral')['found'])->toBe(0);
})->with(['Come Back to Me: The Remixes', 'Greatest Hits', 'MTV Unplugged']);

it('does not count a recording the catalogue has under another name', function () {
    daysAhead(59);
    topUpSong('Outro Nome', columns: ['itunes_id' => crc32('nova 1')]);
    storesKnowEverything();
    offering([lines(1, 2)]);

    expect(AgendaTopUp::run('geral', dryRun: true)['found'])->toBe(1);
});

it('lists in the panel the songs that came in by themselves', function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
    $hand = topUpSong('Na Mao');
    $auto = topUpSong('Sozinha');
    $auto->newQuery()->whereKey($auto->id)->update(['auto_added_at' => now()]);

    Livewire::test(ListGeneralSongs::class)
        ->assertCanSeeTableRecords([$hand, $auto])
        ->assertSee('Entrou sozinha em')
        ->filterTable('automatic')
        ->assertCanSeeTableRecords([$auto])
        ->assertCanNotSeeTableRecords([$hand]);
});

it('fills no further than 14 days when only today was left open', function () {
    daysAhead(3);
    foreach (range(1, 20) as $i) {
        topUpSong("Antiga {$i}", [-$i]);
    }
    offering([]);

    AgendaTopUp::run('geral');

    expect(AgendaTopUp::ahead('geral'))->toBe(14);
});

it('leaves out a genre the game never schedules', function () {
    daysAhead(59);
    storesKnowEverything(genre: 'Islamic');
    offering([lines(1, 3)]);

    expect(AgendaTopUp::run('geral')['found'])->toBe(0);
});
