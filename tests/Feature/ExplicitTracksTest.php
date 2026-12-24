<?php

use App\Filament\Resources\Songs\Games\CreateGameSong;
use App\Filament\Resources\Songs\Games\EditGameSong;
use App\Filament\Resources\Songs\General\ImportGeneralSongs;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\BatchImport;
use App\Support\ItunesLookup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
});

/** @return array<string, mixed> */
function take(int $id, string $title, string $explicitness, string $album = 'Disco', string $artist = 'Matuê', int $artistId = 7): array
{
    return [
        'wrapperType' => 'track', 'trackId' => $id, 'trackName' => $title, 'artistName' => $artist, 'artistId' => $artistId,
        'collectionName' => $album, 'trackExplicitness' => $explicitness, 'primaryGenreName' => 'Rap', 'trackTimeMillis' => 200000,
        'releaseDate' => '2020-01-01T12:00:00Z', 'previewUrl' => "https://example.com/{$id}.m4a", 'artworkUrl100' => 'https://example.com/100x100.jpg',
    ];
}

/**
 * @param  list<array<string, mixed>>  $found  what the song search gives, the censored view
 * @param  list<array<string, mixed>>  $lookup  what the artist lookup gives
 */
function appleStores(array $found, array $lookup, int $lookupStatus = 200): void
{
    Http::fake(function (Request $request) use ($found, $lookup, $lookupStatus) {
        return match (true) {
            str_contains($request->url(), 'deezer') => Http::response(['data' => []]),
            str_contains($request->url(), '/lookup') => Http::response(['results' => $lookup], $lookupStatus),
            str_contains($request->url(), 'entity=musicArtist') => Http::response(['results' => [['artistId' => 7, 'artistName' => 'Matuê']]]),
            default => Http::response(['results' => $found]),
        };
    });
}

function asked(string $part): int
{
    return Http::recorded(fn (Request $request) => str_contains($request->url(), $part))->count();
}

it('puts the explicit track in the place of the censored one', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [take(2, 'Kenny G', 'explicit')]);

    $results = ItunesLookup::search('matue kenny g', ['br']);

    expect(array_keys($results))->toBe(['br:2'])
        ->and($results['br:2']['explicit'])->toBeTrue()
        ->and($results['br:2']['replaces'])->toBe([1]);
});

it('adds the explicit track the search hides altogether, first', function () {
    appleStores(
        [take(3, 'Korea Vibes', 'notExplicit', artist: 'Outra', artistId: 9)],
        [take(2, 'Kenny G', 'explicit'), take(4, 'Máquina do Tempo', 'explicit'), take(5, 'Kenny G (Ao Vivo)', 'explicit')],
    );

    $results = ItunesLookup::search('matue kenny g', ['br', 'us']);

    expect(array_keys($results))->toBe(['br:2', 'br:3'])
        ->and($results['br:2']['replaces'])->toBe([])
        ->and(asked('/lookup'))->toBe(1)
        ->and(asked('entity=musicArtist'))->toBe(1);
});

it('keeps a censored track with no explicit one', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [take(4, 'Máquina do Tempo', 'explicit')]);

    $results = ItunesLookup::search('kenny g', ['br']);

    expect(array_keys($results))->toBe(['br:1'])->and($results['br:1']['explicit'])->toBeFalse();
});

it('takes the explicit track of the same album when there are several', function () {
    appleStores([take(1, 'Kenny G', 'cleaned', 'Máquina')], [take(2, 'Kenny G', 'explicit', 'Coletânea'), take(3, 'Kenny G', 'explicit', 'Máquina')]);

    expect(ItunesLookup::search('kenny g', ['br'])['br:3']['replaces'])->toBe([1]);
});

it('does not keep a list the extra requests could not complete', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [], lookupStatus: 500);

    $searches = fn () => asked('/search?term=matue%20kenny%20g&entity=song');

    expect(array_keys(ItunesLookup::cachedSearch('matue kenny g', ['br'])))->toBe(['br:1']);
    // A redraw right after does not ask again.
    ItunesLookup::cachedSearch('matue kenny g', ['br']);
    expect($searches())->toBe(1);

    $this->travel(61)->seconds();
    ItunesLookup::cachedSearch('matue kenny g', ['br']);

    expect($searches())->toBe(2);
});

it('counts a song registered censored as already in the catalogue', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [take(2, 'Kenny G', 'explicit')]);
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
    $song = Song::create(['itunes_id' => 1, 'title' => 'Kenny G', 'artist' => 'Matuê', 'album' => 'Disco', 'genre' => 'Rap', 'length' => 200, 'release_date' => '2020-01-01', 'preview_url' => 'https://example.com/a', 'category' => 'games']);

    Livewire::test(CreateGameSong::class)->fillForm(['itunes_search' => 'matue kenny g'])
        ->assertSee('já cadastrada')->assertSee('Explícita');

    // Editing that very song, the explicit take can be picked.
    Livewire::test(EditGameSong::class, ['record' => $song->id])->fillForm(['itunes_search' => 'matue kenny g'])
        ->assertDontSee('já cadastrada');
});

it('brings the explicit take to the batch import, censored or missing', function (array $found, int $waits) {
    appleStores($found, [take(2, 'Kenny G', 'explicit')]);
    $rows = BatchImport::parse('Matuê - Kenny G');

    BatchImport::step($rows, DailyChallenge::GENERAL, explicit: true);

    expect($rows[0]['state'])->toBe('ready')
        ->and(array_column($rows[0]['versions'], 'itunes_id'))->toBe([2]);
    // Every request to iTunes waits its turn, the extra ones too.
    Sleep::assertSleptTimes($waits);
})->with([
    'censored' => [[take(1, 'Kenny G', 'cleaned')], 1],
    'missing' => [[], 2],
]);

it('asks nothing more when the batch already has the song as it is', function () {
    appleStores([take(1, 'Kenny G', 'notExplicit')], []);
    $rows = BatchImport::parse('Matuê - Kenny G');

    BatchImport::step($rows, DailyChallenge::GENERAL, explicit: true);

    expect(asked('/lookup'))->toBe(0)->and(asked('musicArtist'))->toBe(0);
});

it('waits in the batch when the extra requests are refused', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [], lookupStatus: 429);
    $rows = BatchImport::parse('Matuê - Kenny G');

    expect(BatchImport::step($rows, DailyChallenge::GENERAL, explicit: true))->toBe('paused')
        ->and($rows[0]['state'])->toBe('pending');
});

it('lists the explicit take of what was typed before everything else', function () {
    appleStores(
        [take(8, 'Kenny G (Karaoke)', 'notExplicit', artist: 'Banda', artistId: 9), take(1, 'Kenny G', 'cleaned')],
        [take(2, 'Kenny G', 'explicit')],
    );

    expect(array_keys(ItunesLookup::search('kenny g', ['br'])))->toBe(['br:2', 'br:8']);
});

it('looks up the artist of the censored song before artists named like it', function () {
    Http::fake(function (Request $request) {
        return match (true) {
            // Only the lookup that includes the censored song's own artist has its explicit take.
            str_contains($request->url(), '/lookup') => Http::response(['results' => in_array('7', explode(',', $request['id']), true) ? [take(2, 'Sete Anéis', 'explicit')] : []]),
            str_contains($request->url(), 'musicArtist') => Http::response(['results' => array_map(fn (int $id) => ['artistId' => $id, 'artistName' => 'Sete Anéis'], [21, 22, 23])]),
            default => Http::response(['results' => [take(1, 'Sete Anéis', 'cleaned')]]),
        };
    });

    expect(array_keys(ItunesLookup::search('sete anéis', ['br'])))->toBe(['br:2']);
});

it('leaves alone what the lookup gives that is not explicit, and takes that are not censored', function () {
    appleStores(
        [take(1, 'Kenny G', 'notExplicit')],
        [take(2, 'Kenny G', 'explicit', 'Outro'), take(3, 'Kenny G Dois', 'notExplicit')],
    );

    expect(array_keys(ItunesLookup::search('matue kenny g', ['br'])))->toBe(['br:2', 'br:1']);
});

it('takes the explicit track of another album when the same one has none', function () {
    appleStores([take(1, 'Kenny G', 'cleaned', 'Máquina')], [take(2, 'Kenny G', 'explicit', 'Coletânea')]);

    expect(array_keys(ItunesLookup::search('kenny g', ['br'])))->toBe(['br:2']);
});

it('lists an explicit take under the store it was read from', function () {
    Http::fake(fn (Request $request) => match (true) {
        str_contains($request->url(), '/lookup') => Http::response(['results' => [take(2, 'Kenny G', 'explicit')]]),
        str_contains($request->url(), 'musicArtist') => Http::response(['results' => []]),
        default => Http::response(['results' => $request['country'] === 'us' ? [take(1, 'Kenny G', 'cleaned')] : []]),
    });

    expect(array_keys(ItunesLookup::search('kenny g', ['br', 'us'])))->toBe(['br:2']);
});

it('matches words written in Japanese instead of losing them', function () {
    appleStores(
        [take(1, 'Outra', 'notExplicit', artist: '米津玄師')],
        [take(2, 'レモン', 'explicit', artist: '米津玄師'), take(3, '馬と鹿', 'explicit', artist: '米津玄師')],
    );

    expect(array_keys(ItunesLookup::search('米津玄師 レモン', ['jp'])))->toBe(['jp:1', 'jp:2']);
});

it('knows the artist in the batch the way the version picker does', function () {
    appleStores(
        [take(1, 'Kenny G', 'cleaned', artist: 'The Matuê')],
        [take(2, 'Kenny G', 'explicit', artist: 'The Matuê')],
    );
    $rows = BatchImport::parse('Matuê - Kenny G');

    BatchImport::step($rows, DailyChallenge::GENERAL, explicit: true);

    expect(array_column($rows[0]['versions'], 'itunes_id'))->toBe([2])->and(asked('musicArtist'))->toBe(0);
});

it('leaves the schedule that fills itself asking nothing more', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [take(2, 'Kenny G', 'explicit')]);
    $rows = BatchImport::parse('Matuê - Kenny G');

    BatchImport::step($rows, DailyChallenge::GENERAL);

    expect(array_column($rows[0]['versions'], 'itunes_id'))->toBe([1])
        ->and(asked('/lookup'))->toBe(0);
});

it('brings the explicit take from the import page', function () {
    appleStores([take(1, 'Kenny G', 'cleaned')], [take(2, 'Kenny G', 'explicit')]);
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => 'Matuê - Kenny G'])->call('start')->call('step');

    expect(array_column($page->instance()->rows()[0]['versions'], 'itunes_id'))->toBe([2]);
});

it('remembers every censored take the explicit one stands for', function () {
    appleStores(
        [take(1, 'Kenny G', 'cleaned', 'Single'), take(5, 'Kenny G', 'cleaned', 'Álbum')],
        [take(2, 'Kenny G', 'explicit', 'Single')],
    );

    $results = ItunesLookup::search('matue kenny g', ['br']);

    expect(array_keys($results))->toBe(['br:2'])
        ->and($results['br:2']['replaces'])->toBe([1, 5]);
});

it('still looks up the artist of the censored song when the artist search fails', function () {
    Http::fake(fn (Request $request) => match (true) {
        str_contains($request->url(), '/lookup') => Http::response(['results' => [take(2, 'Kenny G', 'explicit')]]),
        str_contains($request->url(), 'musicArtist') => Http::response('', 500),
        default => Http::response(['results' => [take(1, 'Kenny G', 'cleaned')]]),
    });

    expect(array_keys(ItunesLookup::cachedSearch('kenny g', ['br'])))->toBe(['br:2']);
    // Incomplete, so it is asked again after a minute.
    $this->travel(61)->seconds();
    ItunesLookup::cachedSearch('kenny g', ['br']);

    expect(asked('entity=song&limit=200&country=br'))->toBeGreaterThan(2);
});

it('asks the Brazilian store for genre names in english', function () {
    // Without lang the store answers in its own language.
    Http::fake(fn ($request) => Http::response(['results' => [
        ['trackId' => 1, 'trackName' => 'x', 'artistId' => 7, 'previewUrl' => 'https://x/1.m4a', 'trackExplicitness' => 'explicit',
            'primaryGenreName' => ($request['lang'] ?? null) === 'en_us' ? 'Alternative' : 'Alternativo'],
    ]]));

    expect(ItunesLookup::results('x', 'br')[0]['primaryGenreName'])->toBe('Alternative')
        ->and(ItunesLookup::tracks([1], 'br')[1]['primaryGenreName'])->toBe('Alternative')
        ->and(ItunesLookup::explicitTracks([7], 'br')[0]['primaryGenreName'])->toBe('Alternative');
});
