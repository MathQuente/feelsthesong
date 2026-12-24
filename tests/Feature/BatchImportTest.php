<?php

use App\Filament\Resources\Songs\Animes\ImportAnimeSongs;
use App\Filament\Resources\Songs\General\ImportGeneralSongs;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use App\Support\BatchImport;
use App\Support\Deezer;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sleep::fake();
    // The anime form asks AniList about a new anime: nothing leaves the test.
    Http::preventStrayRequests();
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
});

/** @return array<string, mixed> */
function batchTrack(int $id, string $title, string $artist, string $album = 'Disco', int $seconds = 200, string $date = '1990-01-01'): array
{
    return [
        'trackId' => $id, 'trackName' => $title, 'artistName' => $artist, 'collectionName' => $album,
        'primaryGenreName' => 'Rock', 'trackTimeMillis' => $seconds * 1000, 'releaseDate' => "{$date}T12:00:00Z",
        'previewUrl' => "https://audio-ssl.itunes.apple.com/{$id}.m4a", 'artworkUrl100' => "https://is1-ssl.mzstatic.com/{$id}/100x100bb.jpg",
    ];
}

/**
 * @param  array<int, array<string, mixed>>  $itunes
 * @param  array<int, array<string, mixed>>  $deezer
 */
function batchStores(array $itunes, array $deezer = []): void
{
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => $deezer]),
        'itunes.apple.com/*' => Http::response(['results' => $itunes]),
        'graphql.anilist.co*' => Http::response([]),
    ]);
}

/** @return array<string, mixed> */
function deezerTake(string $title, string $artist, string $album, int $seconds, int $rank): array
{
    return ['title' => $title, 'artist' => ['name' => $artist], 'album' => ['title' => $album], 'duration' => $seconds, 'rank' => $rank];
}

/** @return list<array<string, mixed>> */
function searched(string $text, string $category = DailyChallenge::GENERAL): array
{
    $rows = BatchImport::parse($text);

    while (BatchImport::step($rows, $category) === 'more') {
    }

    return $rows;
}

it('reads a line as artist and song, at the first dash', function () {
    $rows = BatchImport::parse("  Legião Urbana - Tempo Perdido \n\nAC/DC – T.N.T. - Live\nsem traço\n");

    expect(array_column($rows, 'artist'))->toBe(['Legião Urbana', 'AC/DC', ''])
        ->and(array_column($rows, 'title'))->toBe(['Tempo Perdido', 'T.N.T. - Live', ''])
        ->and(array_column($rows, 'state'))->toBe(['pending', 'pending', 'invalid']);
});

it('starts with the take played the most, and keeps the others to choose', function () {
    batchStores(
        [batchTrack(1, 'Malandragem', 'Cássia Eller', 'Cássia Eller', 250, '1994-01-01'), batchTrack(2, 'Malandragem', 'Cássia Eller', 'Acústico', 300, '2001-01-01')],
        [deezerTake('Malandragem', 'Cássia Eller', 'Acústico', 300, 900_000), deezerTake('Malandragem', 'Cássia Eller', 'Cássia Eller', 250, 100)],
    );

    $row = searched('Cássia Eller - Malandragem')[0];

    expect($row['state'])->toBe('ready')
        ->and(array_column($row['versions'], 'itunes_id'))->toBe([2, 1])
        ->and(array_column($row['versions'], 'compared'))->toBe([true, false]);
});

it('still finds the song when Deezer fails, the original album first', function () {
    Http::fake([
        'api.deezer.com/*' => Http::response(['error' => ['message' => 'Quota limit exceeded']]),
        'itunes.apple.com/*' => Http::response(['results' => [
            batchTrack(1, 'Chão de Giz', 'Zé Ramalho', 'Mega Hits', 270, '1970-01-01'),
            batchTrack(2, 'Chão de Giz', 'Zé Ramalho', 'Disco', 285, '1978-01-01'),
        ]]),
    ]);

    $row = searched('Zé Ramalho - Chão de Giz')[0];

    expect($row['state'])->toBe('ready')
        ->and($row['versions'][0]['itunes_id'])->toBe(2)
        ->and($row['versions'][0]['compared'])->toBeFalse();
});

it('asks iTunes once a step, and leaves a doubtful match to be checked', function () {
    batchStores([batchTrack(9, 'Outra Coisa', 'Banda Tributo')]);
    $rows = BatchImport::parse('Raul Seixas - Ouro de Tolo');
    $itunes = fn () => Http::recorded(fn (Request $request) => str_contains($request->url(), 'itunes.apple.com'))->count();

    expect(BatchImport::step($rows, DailyChallenge::GENERAL))->toBe('more')
        ->and($itunes())->toBe(1)
        ->and(BatchImport::step($rows, DailyChallenge::GENERAL))->toBe('done')
        ->and($itunes())->toBe(2)
        ->and($rows[0]['state'])->toBe('check')
        ->and($rows[0]['versions'][0]['itunes_id'])->toBe(9);
});

it('says when nothing was found', function () {
    batchStores([]);

    expect(searched('Raul Seixas - Ouro de Tolo')[0]['state'])->toBe('missing');
});

it('waits when iTunes asks to, and gives up only on the line that broke', function (int $status, string $result, string $state) {
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => []]),
        'itunes.apple.com/*' => Http::response('', $status),
    ]);
    $rows = BatchImport::parse('Raul Seixas - Ouro de Tolo');

    expect(BatchImport::step($rows, DailyChallenge::GENERAL))->toBe($result)
        ->and($rows[0]['state'])->toBe($state);
})->with([
    'too many requests' => [429, 'paused', 'pending'],
    'forbidden' => [403, 'paused', 'pending'],
    'broken' => [500, 'done', 'failed'],
]);

it('never offers an instrumental or playback take, in any mode', function (string $category, string $title, string $album) {
    batchStores([batchTrack(5, $title, 'Christopher Larkin', $album)]);

    // Neither as the song nor as a doubtful match to be checked.
    expect(searched('Christopher Larkin - Dirtmouth', $category)[0]['state'])->toBe('missing');
})->with([DailyChallenge::GENERAL, DailyChallenge::GAMES, DailyChallenge::ANIMES])->with([
    ['Dirtmouth (Instrumental)', 'Disco'],
    ['Dirtmouth (Playback)', 'Disco'],
    ['Dirtmouth [Backing Track]', 'Disco'],
    ['Dirtmouth (Off Vocal)', 'Disco'],
    ['Dirtmouth (Inst.)', 'Disco'],
    ['Dirtmouth (TV Size Inst)', 'Disco'],
    ['Dirtmouth (カラオケ)', 'Disco'],
    ['Dirtmouth -インストゥルメンタル-', 'Disco'],
    ['Dirtmouthオフボーカル', 'Disco'],
    ['Dirtmouth', 'Dirtmouth (Instrumental) - Single'],
]);

it('saves only the ticked rows, once each, leaving what is already there', function () {
    Song::create(['itunes_id' => 100, 'title' => 'Pais e Filhos', 'artist' => 'Legião Urbana', 'album' => 'X', 'genre' => 'Rock', 'length' => 1, 'release_date' => '1990-01-01', 'preview_url' => 'https://example.com/a', 'category' => 'geral']);
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => []]),
        'itunes.apple.com/*' => Http::sequence()
            ->push(['results' => [batchTrack(1, 'Tempo Perdido (Remastered)', 'Legião Urbana')]])
            ->push(['results' => [batchTrack(2, 'Pais e Filhos (feat. X)', 'Legião Urbana')]])
            ->push(['results' => [batchTrack(1, 'Tempo Perdido (Remastered)', 'Legião Urbana')]])
            ->push(['results' => [batchTrack(3, 'Índios', 'Legião Urbana')]]),
    ]);

    $page = Livewire::test(ImportGeneralSongs::class)
        ->fillForm(['lines' => "Legião Urbana - Tempo Perdido\nLegião Urbana - Pais e Filhos\nLegião Urbana - Tempo Perdido\nLegião Urbana - Índios"])
        ->call('start');

    foreach (range(1, 4) as $step) {
        $page->call('step');
    }

    expect(array_keys($page->instance()->groups()['ready']))->toBe([0, 3])
        ->and(array_keys($page->instance()->groups()['repeated']))->toBe([1, 2]);

    // A ticked repeated row and one that does not exist are ignored.
    $page->set('ticked.3', false)->set('ticked.1', true)->set('ticked.99', true)->set('picked.0', 77)->call('add')
        ->assertSet('summary', ['saved' => 1, 'playable' => 1]);

    $song = Song::where('itunes_id', 1)->sole();
    expect(Song::count())->toBe(2)
        ->and($song->title)->toBe('Tempo Perdido')
        ->and($song->category)->toBe('geral')
        ->and($song->active)->toBeTrue()
        ->and($page->instance()->rows())->toBe([]);
});

it('gives the whole batch the same anime, with the opening chosen for each', function () {
    batchStores([batchTrack(7, 'Tank!', 'Seatbelts')]);

    $page = Livewire::test(ImportAnimeSongs::class)
        ->fillForm(['work' => 'Cowboy Bebop', 'franchise' => 'Bebop', 'details' => ['episodes' => '26'], 'lines' => 'Seatbelts - Tank!'])
        ->call('start')
        ->call('step')
        ->set('openings.0', ['type' => 'Abertura', 'number' => '1'])
        ->call('add');

    $song = Song::sole();
    expect($song->work)->toBe('Cowboy Bebop')
        ->and($song->franchise)->toBe('Bebop')
        ->and($song->category)->toBe('animes')
        ->and($song->details)->toBe(['episodes' => '26', 'opening' => 'Abertura 1']);
});

it('ignores an opening type that does not exist', function () {
    batchStores([batchTrack(7, 'Tank!', 'Seatbelts')]);

    Livewire::test(ImportAnimeSongs::class)
        ->fillForm(['work' => 'Cowboy Bebop', 'lines' => 'Seatbelts - Tank!'])
        ->call('start')
        ->call('step')
        ->set('openings.0', ['type' => '<b>', 'number' => '-3'])
        ->call('add');

    expect(Song::sole()->details['opening'] ?? null)->toBeNull();
});

it('asks for the anime before searching', function () {
    Livewire::test(ImportAnimeSongs::class)
        ->fillForm(['lines' => 'Seatbelts - Tank!'])
        ->call('start')
        ->assertHasFormErrors(['work']);
});

it('takes from 1 to 100 lines', function (int $lines, int $kept) {
    $page = Livewire::test(ImportGeneralSongs::class)
        ->fillForm(['lines' => implode("\n", array_map(fn (int $i) => "Artista - Música {$i}", array_slice(range(0, 200), 1, $lines)))])
        ->call('start');

    expect($page->instance()->rows())->toHaveCount($kept);
})->with([[0, 0], [1, 1], [100, 100], [101, 0]]);

it('keeps the batch after a reload, and searches again what was missing', function () {
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => []]),
        'itunes.apple.com/*' => Http::sequence()
            ->push(['results' => [batchTrack(1, 'Índios', 'Legião Urbana')]])
            ->push(['results' => [batchTrack(3, 'Sereníssima', 'Legião Urbana')]]),
    ]);

    Livewire::test(ImportGeneralSongs::class)
        ->fillForm(['lines' => "linha sem traço\nLegião Urbana - Índios"])
        ->call('start')
        ->call('step');

    $page = Livewire::test(ImportGeneralSongs::class)
        ->assertSet('missingLines', 'linha sem traço')
        ->assertSet('ticked.1', true)
        ->set('ticked.1', false)
        ->set('missingLines', 'Legião Urbana - Sereníssima')
        ->call('searchMissing')
        ->call('step')
        // The row kept moved up, and what was chosen for it moved along.
        ->assertSet('ticked', [0 => false, 1 => true]);

    expect(array_column($page->instance()->rows(), 'state'))->toBe(['ready', 'ready']);

    $page->call('discard');
    expect($page->instance()->rows())->toBe([]);
});

it('is only for who runs the game', function () {
    $this->actingAs(User::factory()->create(['email' => 'outra@example.com']));

    $this->get('/admin/geral/songs/importar')->assertForbidden();
});

it('opens from the list of songs', function () {
    $this->get('/admin/geral/songs')->assertOk()->assertSee('Importar em lote');
    $this->get('/admin/animes/songs/importar')->assertOk()->assertSee('Buscar');
});

it('does not ask Deezer again after a pause', function () {
    Http::fake([
        'api.deezer.com/*' => Http::response(['data' => []]),
        'itunes.apple.com/*' => Http::sequence()->push('', 429)->push(['results' => []])->push(['results' => []]),
    ]);
    $rows = BatchImport::parse('Raul Seixas - Ouro de Tolo');

    while (BatchImport::step($rows, DailyChallenge::GENERAL) !== 'done') {
    }

    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), 'deezer'))->count())->toBe(1);
});

it('keeps what was chosen after a reload', function () {
    batchStores([batchTrack(7, 'Tank!', 'Seatbelts'), batchTrack(8, 'Tank!', 'Seatbelts', 'Outro', date: '1999-01-01')]);

    Livewire::test(ImportAnimeSongs::class)
        ->fillForm(['work' => 'Cowboy Bebop', 'lines' => 'Seatbelts - Tank!'])
        ->call('start')
        ->call('step')
        ->set('ticked.0', false)
        ->set('picked.0', 1)
        ->set('openings.0.type', 'Abertura')
        ->set('openings.0.number', '2');

    Livewire::test(ImportAnimeSongs::class)
        ->assertSet('ticked', [0 => false])
        ->assertSet('picked', [0 => 1])
        ->assertSet('openings', [0 => ['type' => 'Abertura', 'number' => '2']]);
});

it('stops saving when the right to add is taken away', function () {
    batchStores([batchTrack(1, 'Índios', 'Legião Urbana')]);
    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => 'Legião Urbana - Índios'])->call('start')->call('step');

    Gate::before(fn () => false);
    Gate::policy(Song::class, new class
    {
        public function create(): bool
        {
            return false;
        }
    }::class);
    $page->call('add')->assertForbidden();

    expect(Song::count())->toBe(0);
});

it('ticks or unticks every ready row at once', function () {
    batchStores([batchTrack(1, 'Índios', 'Legião Urbana')]);

    Livewire::test(ImportGeneralSongs::class)
        ->fillForm(['lines' => 'Legião Urbana - Índios'])
        ->call('start')
        ->call('step')
        ->call('toggleAll')
        ->assertSet('ticked', [0 => false])
        ->call('toggleAll')
        ->assertSet('ticked', [0 => true]);
});

it('does not offer a karaoke band as a doubtful match', function (string $artist, string $album) {
    batchStores([batchTrack(5, 'Dirtmouth', $artist, $album)]);

    expect(searched('Christopher Larkin - Dirtmouth', DailyChallenge::GAMES)[0]['state'])->toBe('missing');
})->with([['Karaoke Stars', 'Disco'], ['Banda', 'Karaoke Hits']]);

it('keeps a sung song that comes from a karaoke album of its own artist', function () {
    batchStores([batchTrack(5, 'Baka Mitai', 'Kazuma Kiryu', 'Karaoke Hit Song Collection')]);

    expect(searched('Kazuma Kiryu - Baka Mitai', DailyChallenge::GAMES)[0]['state'])->toBe('ready');
});

/** @param  array<string, list<array<string, mixed>>>  $tops  top tracks by artist name, in the order asked */
function artistStores(array $tops): void
{
    $names = array_keys($tops);

    Http::fake(function (Request $request) use ($tops, $names) {
        if (str_contains($request->url(), 'search/artist')) {
            $at = array_search($request['q'], $names, true);

            return Http::response(['data' => $at === false ? [] : [['id' => 99, 'name' => $request['q'].' Cover'], ['id' => $at + 1, 'name' => $request['q']]]]);
        }

        preg_match('#artist/(\d+)/top#', $request->url(), $found);

        return Http::response(['data' => $found === [] ? [] : $tops[$names[(int) $found[1] - 1]]]);
    });
}

/** @return array<string, mixed> */
function topTrack(string $title, string $artist, string $album = 'Disco'): array
{
    return ['title' => $title, 'artist' => ['name' => $artist], 'album' => ['title' => $album], 'duration' => 200, 'rank' => 500_000];
}

function catalogueSong(string $artist, string $title, array $columns = []): Song
{
    return Song::create($columns + [
        'itunes_id' => random_int(1, 999999999), 'title' => $title, 'artist' => $artist, 'album' => 'A', 'genre' => 'Rock',
        'length' => 200, 'release_date' => '1990-01-01', 'preview_url' => 'https://example.com/a', 'category' => DailyChallenge::GENERAL,
    ]);
}

it('turns a line with only the artist into the most played songs not in the catalogue', function () {
    catalogueSong('Anitta & Outro', 'Envolver');
    catalogueSong('Anitta', 'Sórte', ['active' => false]);
    catalogueSong('Anittaria', 'Downtown');
    catalogueSong('Outro', 'Juntos');
    artistStores(['Anitta' => [
        topTrack('Envolver', 'Anitta'),
        topTrack('Juntos', 'Anitta & Outro'),
        topTrack('Sorte', 'Anitta'),
        topTrack('Funk Rave (Ao Vivo)', 'Anitta'),
        topTrack('Bellakeo', 'Peso Pluma'),
        topTrack('Downtown', 'Anitta'),
        topTrack('Downtown (feat. J Balvin)', 'Anitta'),
        topTrack('Girl from Rio', 'Anitta'),
        topTrack('Boys Don\'t Cry', 'Anitta'),
    ]]);

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => "Anitta\nanitta\nPeso Pluma - Bellakeo"])->call('start');

    expect(array_column($page->instance()->rows(), 'line'))
        ->toBe(['Anitta - Downtown', 'Anitta - Girl from Rio', 'Anitta - Boys Don\'t Cry', 'Peso Pluma - Bellakeo']);
});

it('brings as many per artist as asked', function () {
    artistStores(['Skank' => array_map(fn (int $i) => topTrack("Música {$i}", 'Skank'), range(1, 30))]);

    $page = Livewire::test(ImportGeneralSongs::class)->assertFormSet(['per_artist' => 10])
        ->fillForm(['lines' => 'Skank'])->call('start');
    expect($page->instance()->rows())->toHaveCount(10);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'artist/1/top') && (int) $request['limit'] === 100);

    $page->call('discard')->assertFormSet(['per_artist' => 10])->fillForm(['lines' => 'Skank', 'per_artist' => 20])->call('start');
    expect($page->instance()->rows())->toHaveCount(20);
});

it('asks Deezer nothing when the artists would pass the limit of a batch', function (string $lines, int $each) {
    Http::fake();

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => $lines, 'per_artist' => $each])->call('start')->assertNotified();

    expect($page->instance()->rows())->toBe([]);
    Http::assertNothingSent();
})->with([
    ["A\nB\nC\nD\nE\nF\nG\nH\nI\nJ\nK", 10],
    ["Skank\nArtista - Música", 100],
]);

it('keeps the artist it does not know among the lines not found', function () {
    artistStores([]);

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => 'Ninguém'])->call('start');

    expect(array_column($page->instance()->rows(), 'state'))->toBe(['invalid'])
        ->and($page->get('missingLines'))->toBe('Ninguém');
});

it('says there is nothing new of an artist and keeps what was written', function () {
    catalogueSong('Skank', 'Resposta');
    artistStores(['Skank' => [topTrack('Resposta', 'Skank')]]);

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => 'Skank'])->call('start')
        ->assertReturned(false)
        ->assertNotified('Nada novo de Skank.')
        ->assertFormSet(['lines' => 'Skank']);

    expect($page->instance()->rows())->toBe([]);
});

it('stops asking at the first failure of Deezer', function () {
    Http::fake(['api.deezer.com/*' => Http::sequence()
        ->push(['data' => [['id' => 1, 'name' => 'Skank']]])
        ->push(['data' => [topTrack('Resposta', 'Skank')]])
        ->push('', 500)
        // Would answer again: it must not be asked.
        ->whenEmpty(Http::response(['data' => []])),
    ]);

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => "Skank\nAnitta\nPitty"])->call('start');

    expect(array_column($page->instance()->rows(), 'line'))->toBe(['Skank - Resposta', 'Anitta', 'Pitty'])
        ->and(array_column($page->instance()->rows(), 'state'))->toBe(['pending', 'failed', 'failed']);
    Http::assertSentCount(3);
});

it('also takes an artist when searching again what was missing, counting what stays', function () {
    artistStores(['Skank' => [topTrack('Resposta', 'Skank'), topTrack('Sutilmente', 'Skank')]]);
    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => "Ninguém\nSkank - Resposta"])->call('start');

    $page->set('missingLines', 'Skank')->call('searchMissing');

    expect(array_column($page->instance()->rows(), 'line'))->toBe(['Skank - Resposta', 'Skank - Sutilmente']);
});

it('reads a lone name as an artist only in general music', function () {
    Http::fake();

    $page = Livewire::test(ImportAnimeSongs::class)
        ->fillForm(['work' => 'Naruto', 'work_year' => 2002, 'work_genre' => 'Ação', 'lines' => 'FLOW'])->call('start');

    expect(array_column($page->instance()->rows(), 'state'))->toBe(['invalid']);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'deezer'));
});

it('counts the rows that stay when searching an artist again', function () {
    artistStores(['Skank' => [topTrack('Sutilmente', 'Skank')]]);
    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => "Ninguém\nSkank - Resposta", 'per_artist' => 10])->call('start');

    $page->set('data.per_artist', 100)->set('missingLines', 'Skank')->call('searchMissing')->assertReturned(false);

    expect(array_column($page->instance()->rows(), 'line'))->toBe(['Ninguém', 'Skank - Resposta']);
});

it('tells apart names Latin letters cannot spell', function () {
    catalogueSong('米津玄師', '感電');
    artistStores(['米津玄師' => [topTrack('感電', '米津玄師'), topTrack('夜に駆ける', '米津玄師'), topTrack('群青', '米津玄師')]]);

    $page = Livewire::test(ImportGeneralSongs::class)->fillForm(['lines' => '米津玄師'])->call('start');

    expect(array_column($page->instance()->rows(), 'title'))->toBe(['夜に駆ける', '群青']);
});

it('does not take one Japanese artist for another', function () {
    Http::fake(['api.deezer.com/*' => Http::response(['data' => [['id' => 1, 'name' => '宇多田ヒカル']]])]);

    expect(Deezer::artist('米津玄師'))->toBeNull();
});
