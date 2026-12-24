<?php

use App\Filament\Resources\DailyChallenges\Games\ListGameDailyChallenges;
use App\Filament\Resources\DailyChallenges\Schemas\DailyChallengeForm;
use App\Filament\Resources\Songs\Animes\CreateAnimeSong;
use App\Filament\Resources\Songs\Games\CreateGameSong;
use App\Filament\Resources\Songs\Games\EditGameSong;
use App\Filament\Resources\Songs\Games\ListGameSongs;
use App\Filament\Resources\Songs\General\ListGeneralSongs;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
});

function admin(): User
{
    return User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
}

function adminSong(array $attributes = []): Song
{
    static $next = 1000;

    return Song::create($attributes + [
        'itunes_id' => $next++,
        'title' => 'Faixa',
        'artist' => 'Artista',
        'album' => 'Disco',
        'genre' => 'Soundtrack',
        'length' => 100,
        'release_date' => '2010-01-01',
        'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg',
        'category' => 'games',
        'work' => 'Jogo',
        'work_year' => 2010,
        'work_genre' => 'RPG',
        'details' => ['platforms' => 'PC', 'developer' => 'Estúdio'],
    ]);
}

function gameDay(Song $song, $date): DailyChallenge
{
    return DailyChallenge::create(['song_id' => $song->id, 'date' => $date, 'category' => 'games']);
}

it('keeps strangers out of the panel', function () {
    $this->get('/admin')->assertRedirect('/admin/login');

    $this->actingAs(User::factory()->create(['email' => 'outra@example.com']))->get('/admin')->assertForbidden();

    config(['admin.emails' => []]);
    $this->actingAs(admin())->get('/admin')->assertForbidden();
});

it('has a page of songs and of days for each mode', function (string $mode) {
    $this->actingAs(admin());

    $this->get("/admin/{$mode}/songs")->assertOk();
    $this->get("/admin/{$mode}/songs/create")->assertOk();
    $this->get("/admin/{$mode}/days")->assertOk();
})->with(['animes', 'games', 'geral']);

it('shows only the songs of its own mode, without a mode filter', function () {
    $this->actingAs(admin());
    $game = adminSong(['title' => 'Do jogo']);
    $anime = adminSong(['title' => 'Do anime', 'category' => 'animes', 'work' => 'Anime']);

    Livewire::test(ListGameSongs::class)
        ->assertCanSeeTableRecords([$game])
        ->assertCanNotSeeTableRecords([$anime])
        ->assertDontSee('Modo');

    $this->get('/admin/games/songs/'.$game->id.'/edit')->assertOk();
    $this->get('/admin/animes/songs/'.$game->id.'/edit')->assertNotFound();
});

it('has a menu group per mode', function () {
    $this->actingAs(admin());

    $this->get('/admin')->assertOk()
        ->assertSee('Animes')->assertSee('Games')->assertSee('Geral')
        ->assertSee('/admin/games/songs', false)->assertSee('/admin/animes/days', false);
});

it('creates and edits a song in its mode', function () {
    $this->actingAs(admin());

    Livewire::test(CreateGameSong::class)
        ->fillForm([
            'itunes_id' => 77, 'title' => 'Tema', 'artist' => 'Compositor', 'album' => 'Trilha',
            'genre' => 'Soundtrack', 'length' => 90, 'release_date' => '2020-01-01',
            'preview_url' => 'https://example.com/p.m4a', 'artwork_url' => 'https://example.com/c.jpg',
            'work' => 'Meu Jogo', 'work_year' => 2020, 'work_genre' => 'RPG',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $song = Song::where('itunes_id', 77)->firstOrFail();

    expect($song->category)->toBe('games');

    Livewire::test(EditGameSong::class, ['record' => $song->getKey()])
        ->fillForm(['title' => 'Tema novo'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($song->fresh()->title)->toBe('Tema novo');
});

it('fills the form from an iTunes link', function () {
    Http::fake(['itunes.apple.com/lookup*' => Http::response(['results' => [[
        'trackId' => 123, 'trackName' => 'Tema', 'artistName' => 'Compositor', 'collectionName' => 'Trilha',
        'primaryGenreName' => 'Soundtrack', 'trackTimeMillis' => 90500, 'releaseDate' => '2020-05-01T07:00:00Z',
        'previewUrl' => 'https://example.com/p.m4a', 'artworkUrl100' => 'https://example.com/100x100.jpg',
    ]]])]);
    $this->actingAs(admin());

    Livewire::test(CreateGameSong::class)
        ->fillForm(['itunes_url' => 'https://music.apple.com/br/album/trilha/999?i=123'])
        ->callFormComponentAction('itunes_url', 'lookup')
        ->assertFormSet(['itunes_id' => 123, 'title' => 'Tema', 'length' => 91, 'artwork_url' => 'https://example.com/300x300.jpg']);

    Http::assertSent(fn ($request) => $request->url() === 'https://itunes.apple.com/lookup?id=123&country=br&lang=en_us');
});

it('lists the iTunes results under the field and fills the form from the one picked', function () {
    Http::fake([
        'itunes.apple.com/search*' => Http::response(['results' => [
            ['trackId' => 123, 'trackName' => 'Tema', 'artistName' => 'Compositor', 'collectionName' => 'Trilha', 'previewUrl' => 'https://example.com/p.m4a'],
            ['trackId' => 124, 'trackName' => 'Já cadastrada', 'artistName' => 'Compositor', 'collectionName' => 'Trilha', 'previewUrl' => 'https://example.com/q.m4a'],
        ]]),
        'itunes.apple.com/lookup*' => Http::response(['results' => [[
            'trackId' => 123, 'trackName' => 'Tema', 'artistName' => 'Compositor', 'collectionName' => 'Trilha',
            'primaryGenreName' => 'Soundtrack', 'trackTimeMillis' => 90500, 'releaseDate' => '2020-05-01T07:00:00Z',
            'previewUrl' => 'https://example.com/p.m4a', 'artworkUrl100' => 'https://example.com/100x100.jpg',
        ]]]),
    ]);
    adminSong(['itunes_id' => 124]);
    $this->actingAs(admin());

    $page = Livewire::test(CreateGameSong::class)->fillForm(['itunes_search' => 'tema compositor']);

    expect(html_entity_decode(strip_tags($page->html())))->toContain('Tema', 'Compositor · Trilha', 'já cadastrada');

    $page->call('pickItunes', 'us:123')
        ->assertFormSet(['itunes_id' => 123, 'title' => 'Tema', 'artist' => 'Compositor', 'length' => 91, 'itunes_search' => '']);
});

it('refuses a malformed iTunes pick', function () {
    $this->actingAs(admin());

    Livewire::test(CreateGameSong::class)->call('pickItunes', '../../etc')->assertNotified();
});

it('copies the work data from a song of the same game when its name is picked', function () {
    adminSong(['work' => 'Hollow Knight', 'franchise' => 'Knight', 'work_aliases' => ['HK'], 'work_year' => 2017, 'work_genre' => 'Metroidvania', 'details' => ['platforms' => 'PC, Xbox', 'developer' => 'Team Cherry']]);
    $this->actingAs(admin());

    Livewire::test(CreateGameSong::class)
        ->fillForm(['work' => 'Hollow Knight'])
        ->assertFormSet(['franchise' => 'Knight', 'work_aliases' => ['HK'], 'work_year' => 2017, 'work_genre' => 'Metroidvania', 'details.platforms' => 'PC, Xbox', 'details.developer' => 'Team Cherry'])
        ->fillForm(['work' => 'Outro Jogo', 'work_year' => 1999])
        ->assertFormSet(['work_year' => 1999, 'franchise' => 'Knight']);
});

it('fills a new anime from AniList and leaves what was typed alone', function () {
    Http::fake(['graphql.anilist.co' => Http::response(['data' => ['Media' => [
        'id' => 1, 'format' => 'TV', 'status' => 'FINISHED', 'episodes' => 13, 'genres' => ['Action', 'Comedy'],
        'startDate' => ['year' => 2015], 'nextAiringEpisode' => null,
        'title' => ['romaji' => 'Overlord', 'english' => 'Overlord', 'native' => 'オーバーロード'], 'relations' => ['edges' => []],
        'characters' => ['nodes' => [['name' => ['full' => 'Momonga']]]],
    ]]])]);
    $this->actingAs(admin());

    Livewire::test(CreateAnimeSong::class)
        ->fillForm(['work_genre' => 'Meu gênero', 'work' => 'Overlord'])
        ->assertFormSet(['work_year' => 2015, 'work_genre' => 'Meu gênero', 'details.status' => 'Finalizado', 'details.episodes' => '13', 'details.character' => 'Momonga', 'work_aliases' => ['オーバーロード']]);
});

it('never deletes a song that has a day', function () {
    $this->actingAs(admin());
    $song = adminSong();
    $day = gameDay($song, today()->addDay());

    Livewire::test(EditGameSong::class, ['record' => $song->getKey()])->callAction('delete');

    expect(Song::find($song->id))->not->toBeNull();

    $day->delete();
    Livewire::test(EditGameSong::class, ['record' => $song->getKey()])->callAction('delete');

    expect(Song::find($song->id))->toBeNull();
});

it('filters the songs without a day', function () {
    $this->actingAs(admin());
    $scheduled = adminSong(['title' => 'Com dia']);
    $free = adminSong(['title' => 'Sem dia']);
    gameDay($scheduled, today()->addDay());

    Livewire::test(ListGameSongs::class)
        ->assertCanSeeTableRecords([$scheduled, $free])
        ->filterTable('unscheduled', true)
        ->assertCanSeeTableRecords([$free])
        ->assertCanNotSeeTableRecords([$scheduled]);
});

it('generates the schedule of its mode from the panel', function () {
    $this->actingAs(admin());
    adminSong(['franchise' => 'A']);
    adminSong(['franchise' => 'B']);
    adminSong(['category' => 'animes', 'work' => 'Anime']);

    Livewire::test(ListGameDailyChallenges::class)->callAction('generate', ['start' => null])->assertNotified();

    expect(DailyChallenge::where('category', 'games')->count())->toBe(2)
        ->and(DailyChallenge::where('category', 'animes')->count())->toBe(0);
});

it('searches the agenda by the work, the song and the artist', function () {
    $this->actingAs(admin());
    $naruto = gameDay(adminSong(['work' => 'Naruto', 'title' => 'Blue Bird', 'artist' => 'Ikimonogakari']), today()->addDay());
    $bleach = gameDay(adminSong(['work' => 'Bleach', 'title' => 'Asterisk', 'artist' => 'Orange Range']), today()->addDays(2));

    foreach (['Naruto', 'blue bird', 'ikimono'] as $term) {
        Livewire::test(ListGameDailyChallenges::class)->searchTable($term)
            ->assertCanSeeTableRecords([$naruto])->assertCanNotSeeTableRecords([$bleach]);
    }
});

it('filters the general songs by genre, with the genres in Portuguese', function () {
    $this->actingAs(admin());
    $rock = adminSong(['category' => 'geral', 'work' => null, 'genre' => 'Rock']);
    $samba = adminSong(['category' => 'geral', 'work' => null, 'genre' => 'Samba']);
    $both = adminSong(['category' => 'geral', 'work' => null, 'genre' => 'Christian']);

    Livewire::test(ListGeneralSongs::class)
        ->assertCanSeeTableRecords([$rock, $samba, $both])
        ->filterTable('genre', ['Rock', 'Christian'])
        ->assertCanSeeTableRecords([$rock, $both])
        ->assertCanNotSeeTableRecords([$samba])
        ->assertSee('Cristã');
});

it('keeps the days on air from being deleted', function () {
    $this->actingAs(admin());
    $past = gameDay(adminSong(), today());
    $future = gameDay(adminSong(), today()->addDay());

    Livewire::test(ListGameDailyChallenges::class)
        ->assertTableActionVisible('edit', $past)
        ->assertTableActionHidden('delete', $past)
        ->assertTableActionVisible('delete', $future);
});

it('imports without overwriting what was edited in the panel', function () {
    $tracks = require database_path('data/game_tracks.php');
    Http::fake(fn () => Http::response(['results' => array_map(fn (array $t) => [
        'trackId' => $t['itunes_id'], 'previewUrl' => 'https://example.com/a.m4a', 'artworkUrl100' => 'https://example.com/100x100.jpg',
        'releaseDate' => '2008-01-01T00:00:00Z', 'trackTimeMillis' => 90000, 'collectionName' => 'Disco',
    ], $tracks)]));

    $this->artisan('app:import-works', ['category' => 'games'])->assertSuccessful();
    Song::where('itunes_id', $tracks[0]['itunes_id'])->update(['title' => 'Editado']);
    $this->artisan('app:import-works', ['category' => 'games'])->assertSuccessful();

    expect(Song::where('itunes_id', $tracks[0]['itunes_id'])->value('title'))->toBe('Editado');
});

it('plays a song from the lists', function () {
    $this->actingAs(admin());
    $song = adminSong(['preview_url' => 'https://example.com/ouvir.m4a']);
    gameDay($song, today()->addDay());

    Livewire::test(ListGameSongs::class)->assertTableActionExists('listen');
    Livewire::test(ListGameDailyChallenges::class)->assertTableActionExists('listen');
    expect(view('filament.song-player', ['url' => $song->preview_url, 'cover' => null, 'title' => 'Tema'])->render())
        ->toContain('<audio', 'https://example.com/ouvir.m4a', 'volume = 0.15')
        ->not->toContain('autoplay', '.play()');
    $this->get('/admin/games/songs/'.$song->id.'/edit')->assertSee('https://example.com/ouvir.m4a', false);
});

it('schedules only playable songs, and each song once', function () {
    $this->actingAs(admin());
    $broken = adminSong(['artwork_url' => null]);
    $good = adminSong();
    $other = adminSong(['category' => 'animes', 'work' => 'Anime']);
    $tomorrow = today()->addDay()->toDateString();

    foreach ([$broken, $other] as $song) {
        Livewire::test(ListGameDailyChallenges::class)
            ->callAction('create', ['date' => $tomorrow, 'song_id' => $song->id])
            ->assertHasActionErrors(['song_id']);
    }

    Livewire::test(ListGameDailyChallenges::class)->callAction('create', ['date' => $tomorrow, 'song_id' => $good->id])->assertHasNoActionErrors();
    Livewire::test(ListGameDailyChallenges::class)
        ->callAction('create', ['date' => today()->addDays(2)->toDateString(), 'song_id' => $good->id])
        ->assertHasActionErrors(['song_id']);

    expect(DailyChallenge::where('song_id', $good->id)->value('category'))->toBe('games');
});

it('takes a song out of the game and frees only its upcoming days', function () {
    $this->actingAs(admin());
    $song = adminSong();
    $past = gameDay($song, today()->subDay());
    $future = gameDay($song, today()->addDay());

    Livewire::test(ListGameSongs::class)->callTableAction('deactivate', $song)->assertNotified();

    expect($song->fresh()->active)->toBeFalse()
        ->and(Song::playable('games')->whereKey($song->id)->exists())->toBeFalse()
        ->and(DailyChallenge::find($future->id))->toBeNull()
        ->and(DailyChallenge::find($past->id))->not->toBeNull();

    // Yesterday's answer can still be guessed.
    $this->getJson('/songs/search?category=games&q=Jogo')->assertJsonPath('total', 1);

    Livewire::test(ListGameSongs::class)->callTableAction('activate', $song);

    expect($song->fresh()->active)->toBeTrue();
});

it('puts another song on the day of a song that is taken out', function () {
    $this->actingAs(admin());
    $song = adminSong(['franchise' => 'A']);
    $neighbour = adminSong(['franchise' => 'B']);
    $unscheduled = adminSong(['franchise' => 'C']);
    $broken = adminSong(['franchise' => 'D', 'artwork_url' => null]);
    $inactive = adminSong(['franchise' => 'E', 'active' => false]);
    $past = gameDay($song, today()->subDay());
    gameDay($neighbour, today()->addDay());
    $day = gameDay($song, today()->addDays(2));
    $sameFranchise = adminSong(['franchise' => 'B']);

    Livewire::test(ListGameSongs::class)->callTableAction('deactivate', $song)->assertNotified();

    expect(DailyChallenge::find($day->id)?->song_id)->toBe($unscheduled->id)
        ->and(DailyChallenge::find($past->id)?->song_id)->toBe($song->id)
        ->and(DailyChallenge::where('song_id', $sameFranchise->id)->exists())->toBeFalse()
        ->and(DailyChallenge::whereIn('song_id', [$broken->id, $inactive->id])->exists())->toBeFalse();
});

it('prefers a song that does not repeat the franchise of the neighbouring days', function () {
    $this->actingAs(admin());
    $song = adminSong(['franchise' => 'A']);
    gameDay(adminSong(['franchise' => 'B']), today()->addDay());
    $day = gameDay($song, today()->addDays(2));
    adminSong(['franchise' => 'B']);
    $different = adminSong(['franchise' => 'C']);

    Livewire::test(ListGameSongs::class)->callTableAction('deactivate', $song)->assertNotified();

    expect(DailyChallenge::find($day->id)?->song_id)->toBe($different->id);
});

it('shuffles only the upcoming days of active songs', function () {
    $this->actingAs(admin());
    $past = gameDay(adminSong(), today()->subDay());
    $stuck = gameDay(adminSong(['artwork_url' => null]), today()->addDay());

    $days = collect(range(2, 13))->map(fn (int $n) => gameDay(adminSong(['franchise' => 'F'.($n % 4)]), today()->addDays($n)));
    $before = $days->pluck('song_id', 'id')->all();
    $other = DailyChallenge::create(['song_id' => adminSong(['category' => 'animes', 'work' => 'A'])->id, 'date' => today()->addDay(), 'category' => 'animes']);

    // The shuffle is random, so give it a few tries to differ from the original order.
    foreach (range(1, 5) as $_) {
        Livewire::test(ListGameDailyChallenges::class)->callAction('shuffle', ['days' => 'upcoming'])->assertNotified();

        if ($days->pluck('id')->map(fn ($id) => DailyChallenge::find($id)->song_id)->all() !== array_values($before)) {
            break;
        }
    }

    $after = DailyChallenge::whereIn('id', $days->pluck('id'))->pluck('song_id', 'id')->all();

    expect($after)->not->toBe($before)
        ->and(collect($after)->sort()->values()->all())->toBe(collect($before)->sort()->values()->all())
        ->and($past->fresh()->song_id)->toBe($past->song_id)
        ->and($stuck->fresh()->song_id)->toBe($stuck->song_id)
        ->and($other->fresh()->song_id)->toBe($other->song_id)
        ->and($days->every(fn ($day) => $day->fresh()->date->eq($day->date)))->toBeTrue();
});

it('can also shuffle the days already on air, keeping their dates', function () {
    $this->actingAs(admin());
    $past = collect(range(1, 8))->map(fn (int $n) => gameDay(adminSong(['franchise' => 'P'.($n % 3)]), today()->subDays($n)));
    $today = gameDay(adminSong(), today());
    $future = gameDay(adminSong(), today()->addDay());
    $days = $past->push($today)->push($future);
    $before = $days->pluck('song_id', 'id')->all();

    // Without the option, only the days to come move (one day: nothing to do).
    Livewire::test(ListGameDailyChallenges::class)->callAction('shuffle', ['days' => 'upcoming']);
    expect($days->pluck('id')->mapWithKeys(fn ($id) => [$id => DailyChallenge::find($id)->song_id])->all())->toBe($before);

    foreach (range(1, 6) as $_) {
        Livewire::test(ListGameDailyChallenges::class)->callAction('shuffle', ['days' => 'all'])->assertNotified();

        if ($days->pluck('id')->mapWithKeys(fn ($id) => [$id => DailyChallenge::find($id)->song_id])->all() !== $before) {
            break;
        }
    }

    $after = $days->pluck('id')->mapWithKeys(fn ($id) => [$id => DailyChallenge::find($id)->song_id])->all();

    expect($after)->not->toBe($before)
        ->and(collect($after)->sort()->values()->all())->toBe(collect($before)->sort()->values()->all())
        ->and($days->every(fn ($day) => $day->fresh()->date->eq($day->date)))->toBeTrue();
});

it('can shuffle only the days that are over', function () {
    $this->actingAs(admin());
    $past = collect(range(1, 8))->map(fn (int $n) => gameDay(adminSong(['franchise' => 'P'.($n % 3)]), today()->subDays($n)));
    $others = collect([today(), today()->addDay(), today()->addDays(2)])->map(fn ($date) => gameDay(adminSong(), $date));
    $songs = fn ($days) => $days->map(fn ($day) => $day->fresh()->song_id)->all();
    [$before, $kept] = [$songs($past), $songs($others)];

    foreach (range(1, 6) as $_) {
        Livewire::test(ListGameDailyChallenges::class)->callAction('shuffle', ['days' => 'released'])->assertNotified('8 dias reordenados.');

        if ($songs($past) !== $before) {
            break;
        }
    }

    expect($songs($past))->not->toBe($before)
        ->and(collect($songs($past))->sort()->values()->all())->toBe(collect($before)->sort()->values()->all())
        // Today is being played, so it stays with the days to come.
        ->and($songs($others))->toBe($kept);
});

it('lets the date column of the agenda be hidden, and still sorts by it', function () {
    $this->actingAs(admin());
    $first = gameDay(adminSong(), today()->addDay());
    $second = gameDay(adminSong(), today()->addDays(2));

    Livewire::test(ListGameDailyChallenges::class)
        ->assertTableColumnExists('date', fn ($column) => $column->isToggleable())
        ->assertCanSeeTableRecords([$second, $first], inOrder: true);
});

it('starts with the anti-spoiler on: every day is hidden, and one row can be revealed', function () {
    $this->actingAs(admin());
    $past = gameDay(adminSong(['title' => 'Resposta de ontem', 'work' => 'Jogo Antigo']), today()->subDay());
    $today = gameDay(adminSong(['title' => 'Resposta de hoje', 'work' => 'Jogo de Hoje']), today());
    $future = gameDay(adminSong(['title' => 'Resposta de amanha', 'work' => 'Jogo Futuro']), today()->addDay());

    Livewire::test(ListGameDailyChallenges::class)
        ->assertDontSee('Resposta de ontem')->assertDontSee('Jogo Antigo')
        ->assertDontSee('Resposta de hoje')->assertDontSee('Resposta de amanha')
        ->assertTableActionHidden('listen', $past)->assertTableActionHidden('listen', $today)->assertTableActionHidden('listen', $future)
        ->callTableAction('reveal', $past)
        ->assertSee('Resposta de ontem')->assertDontSee('Resposta de hoje')
        ->assertTableActionVisible('listen', $past)->assertTableActionHidden('listen', $today)
        ->callTableAction('reveal', $past)
        ->assertDontSee('Resposta de ontem');

    // Turning it off shows everything, and the choice is remembered.
    Livewire::test(ListGameDailyChallenges::class)->callAction('antiSpoiler')
        ->assertSee('Resposta de ontem')->assertSee('Resposta de amanha')->assertTableActionHidden('reveal', $past);
    Livewire::test(ListGameDailyChallenges::class)->assertSee('Resposta de hoje');
});

it('searches the songs to schedule ignoring case and treating wildcards as text', function () {
    $song = adminSong(['title' => 'Farol', 'work' => 'Jogo Um']);
    adminSong(['title' => '100% Real', 'work' => 'Jogo Dois']);

    expect(DailyChallengeForm::search('games', 'farol'))->toHaveKey($song->id)->toHaveCount(1)
        ->and(DailyChallengeForm::search('games', '%'))->toHaveCount(1)
        ->and(DailyChallengeForm::search('games', 'f_rol'))->toBeEmpty();
});

it('offers a jump to any page once there is more than one', function () {
    $this->actingAs(admin());

    foreach (range(1, 10) as $ignored) {
        adminSong();
    }

    Livewire::test(ListGameSongs::class)->assertDontSee('Pular para a página');

    adminSong();

    Livewire::test(ListGameSongs::class)
        ->assertSee('Pular para a página')
        ->assertSee('max="2"', false)
        ->call('gotoPage', 2, 'page')
        ->assertCountTableRecords(11);
});

it('lets a repeated day be edited, but keeps a song to one day ahead', function () {
    $this->actingAs(admin());
    $song = adminSong();
    gameDay($song, today()->subDays(30)->toDateString());
    $again = gameDay($song, today()->addDays(3)->toDateString());

    Livewire::test(ListGameDailyChallenges::class)
        ->callTableAction('edit', $again, ['date' => today()->addDays(4)->toDateString(), 'song_id' => $song->id])
        ->assertHasNoTableActionErrors();

    Livewire::test(ListGameDailyChallenges::class)
        ->callAction('create', ['date' => today()->addDays(9)->toDateString(), 'song_id' => $song->id])
        ->assertHasActionErrors(['song_id']);
});
