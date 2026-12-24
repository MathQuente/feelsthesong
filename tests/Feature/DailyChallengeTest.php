<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreResolver;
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
        'artwork_url' => 'https://example.com/cover.jpg',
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

    $this->get('/play')->assertInertia(fn (Assert $page) => $page->where('nextNumber', null));
    $this->get('/play/2')->assertNotFound();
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

it('hides guest artists in the album hint', function (string $title, string $album, string $hint) {
    $song = makeSong(9, $title);
    $song->album = $album;

    expect($song->hints()[2]['value'])->toBe($hint);
})->with([
    'single' => ['Tuas Águas (feat. Gabriela Rocha)', 'Tuas Águas (feat. Gabriela Rocha) - Single', 'Tuas Águas'],
    'EP' => ['Outra', 'Janelas - EP', 'Janelas'],
    'edition label' => ['Outra', 'Janelas (Deluxe Edition) - Single', 'Janelas'],
    'live album keeps its name' => ['Outra', 'Janelas (Ao Vivo)', 'Janelas (Ao Vivo)'],
    'guest artist in the album' => ['Outra', 'Ao Vivo [feat. Gabriela Rocha]', 'Ao Vivo'],
    'title track' => ['Tuas Águas (Ao Vivo)', 'TUAS AGUAS', 'TUAS AGUAS'],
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

it('replaces only the generic Brazilian and Pop genres with the one of the artist', function (string $genre, string $artist, string $expected) {
    expect(GenreResolver::resolve($genre, $artist))->toBe($expected);
})->with([
    ['Brazilian', 'Zeca Pagodinho & Alcione', 'Pagode'],
    ['Brazilian', 'Barões da Pisadinha', 'Forró'],
    ['Brazilian', 'Luiza Sem Cadastro', 'Brazilian'],
    ['Pop', 'Zeca Pagodinho', 'Pagode'],
    ['Pop', 'Raul Seixas', 'Rock'],
    ['Pop', 'Taylor Swift', 'Pop'],
    ['Samba', 'Zeca Pagodinho', 'Samba'],
    ['Alternative', 'Raul Seixas', 'Alternative'],
]);

it('shows genres in Portuguese', function () {
    $song = makeSong(9);
    $song->genre = 'Christian';

    expect($song->hints()[0]['value'])->toBe('Cristã');
});

it('does not show the placeholder year iTunes uses', function () {
    $song = makeSong(9);
    $song->release_date = '1900-02-01';

    expect($song->hints()[1]['value'])->toBe('Não informado');
});

it('never schedules or suggests songs with missing information', function () {
    $current = makeChallenge(today()->toDateString());
    $next = makeChallenge(today()->addDay()->toDateString(), 2);
    $complete = makeChallenge(today()->addDays(2)->toDateString(), 3);
    $current->song->update(['artwork_url' => null]);
    $next->song->update(['release_date' => '1900-02-01']);

    $this->getJson('/songs/search?q=Farol')->assertJsonPath('total', 1);
    $this->artisan('app:reorder-daily-challenges')->assertSuccessful();

    expect(DailyChallenge::pluck('song_id')->all())->toBe([$complete->song_id])
        ->and(DailyChallenge::first()->date->toDateString())->toBe(today()->toDateString());

    makeSong(4)->update(['artwork_url' => null]);
    $this->artisan('app:generate-daily-challenges')->assertSuccessful();

    expect(DailyChallenge::count())->toBe(1);
});

it('never uses excluded genres', function () {
    makeSong(1)->update(['genre' => 'Islamic']);
    makeSong(2);

    expect(Song::playable()->pluck('itunes_id')->all())->toBe([2]);
});

it('tells which misses got the artist right', function () {
    $challenge = makeChallenge(today()->toDateString());
    $challenge->song->update(['artist' => 'Grupo Farol & Lia Amaral']);

    state($challenge, ['Outra — Lia Amaral', '', 'Outra — Trio Sereno', 'Outra — Grupo Farol'])
        ->assertJsonPath('near', ['artist', null, null, 'artist']);
});

it('counts guests named in the title as artists of the song', function () {
    $challenge = makeChallenge(today()->toDateString());
    $challenge->song->update(['title' => 'Titanium (feat. Sia)', 'artist' => 'David Guetta']);

    state($challenge, ['Chandelier — Sia', 'Outra (feat. David Guetta) — Akon', 'Outra — Akon'])
        ->assertJsonPath('near', ['artist', 'artist', null]);
});

it('numbers the general days by date order, not by id', function () {
    $old = makeChallenge(today()->subDay()->toDateString());
    $current = makeChallenge(today()->toDateString(), 2);
    DailyChallenge::whereKey($current->id)->update(['id' => 6151]);

    $this->get('/play')->assertInertia(fn (Assert $page) => $page->where('number', 2));
    $this->get('/play/dias')->assertInertia(fn (Assert $page) => $page->where('days.1.number', 2)->where('days.1.id', 6151)->where('days.0.id', $old->id));
});

function scheduledDays(int $past, int $future): void
{
    foreach (range(-$past + 1, $future) as $i => $offset) {
        $song = makeSong($i + 1);
        $song->update(['artist' => "Artista {$i}", 'genre' => ['Rap', 'Samba', 'MPB', 'Pop'][$i % 4]]);
        DailyChallenge::create(['song_id' => $song->id, 'date' => today()->addDays($offset)]);
    }
}

it('releases random future days as past days and compacts the rest', function () {
    scheduledDays(past: 3, future: 20);
    $past = DailyChallenge::whereDate('date', '<=', today())->orderBy('date')->get(['id', 'song_id', 'date']);
    $all = DailyChallenge::pluck('song_id')->sort()->values();

    $this->artisan('app:release-daily-challenges', ['--count' => 5])->assertSuccessful();

    $days = DailyChallenge::orderBy('date')->get();
    $released = DailyChallenge::whereDate('date', '<=', today())->count();
    $dates = $days->map(fn ($day) => $day->date->toDateString());

    // Five more days are playable, the old ones kept their ids and dates, and nothing was lost.
    expect($released)->toBe(3 + 5)
        ->and($days->pluck('song_id')->sort()->values()->all())->toBe($all->all())
        ->and($past->every(fn ($day) => DailyChallenge::find($day->id)?->date->eq($day->date)))->toBeTrue()
        // Days stay consecutive: no gaps in the schedule.
        ->and($dates->sliding(2)->every(fn ($pair) => Carbon\Carbon::parse($pair->last())->diffInDays($pair->first(), true) === 1.0))->toBeTrue()
        // Drawn from all of the future, not just the next days (a 1 in 15,504 chance of failing by luck).
        ->and(DailyChallenge::whereDate('date', '<=', today())->pluck('song_id')->sort()->values()->all())->not->toBe($past->pluck('song_id')->merge(range(4, 8))->sort()->values()->all())
        // The new days come before the first one that existed.
        ->and(DailyChallenge::whereDate('date', '<', $past->first()->date)->count())->toBe(5);
});

it('releases from a category without touching the others', function () {
    scheduledDays(past: 2, future: 6);
    $animes = DailyChallenge::create(['song_id' => makeSong(900)->id, 'date' => today()->addDays(3), 'category' => 'animes']);

    $this->artisan('app:release-daily-challenges', ['--count' => 2])->assertSuccessful();

    expect(DailyChallenge::find($animes->id)?->date->toDateString())->toBe(today()->addDays(3)->toDateString())
        ->and(DailyChallenge::where('category', 'geral')->whereDate('date', '<=', today())->count())->toBe(4)
        ->and(DailyChallenge::where('category', 'geral')->pluck('song_id'))->not->toContain($animes->song_id);
});

it('refuses to release more days than are scheduled', function () {
    scheduledDays(past: 2, future: 3);

    $this->artisan('app:release-daily-challenges', ['--count' => 4])->assertFailed();

    expect(DailyChallenge::count())->toBe(5);
});

it('changes nothing on a dry run', function () {
    scheduledDays(past: 2, future: 6);
    $before = DailyChallenge::orderBy('id')->get(['id', 'song_id', 'date'])->toArray();

    $this->artisan('app:release-daily-challenges', ['--count' => 3, '--dry-run' => true])->assertSuccessful();

    expect(DailyChallenge::orderBy('id')->get(['id', 'song_id', 'date'])->toArray())->toBe($before);
});

it('shows the album as it is in the hint, and tells which albums name the artist', function (string $artist, string $album, ?string $masked) {
    $song = makeSong(9);
    $song->artist = $artist;
    $song->album = $album;

    expect($song->hints()[2]['value'])->toBe($album)
        // The version picker prefers an album that does not name the artist.
        ->and($song->maskedAlbum())->toBe($masked);
})->with([
    'artist after a dash' => ['Biquini Cavadão', 'Fundamental - Biquini Cavadão', 'Fundamental'],
    'artist before a dash' => ['Biquini Cavadão', 'Biquini Cavadão - Ao Vivo', 'Ao Vivo'],
    'artist after a colon' => ['Grupo Farol', 'MTV Ao Vivo: Grupo Farol', 'MTV Ao Vivo'],
    'case and accents do not matter' => ['Biquini Cavadão', 'Fundamental - BIQUINI CAVADAO', 'Fundamental'],
    'in brackets' => ['Grupo Farol', 'Janelas (Grupo Farol)', 'Janelas'],
    'one of several artists' => ['Grupo Farol & Banda Aurora', 'Janelas - Banda Aurora', 'Janelas'],
    'self titled' => ['Grupo Farol', 'Grupo Farol', null],
    'inside a longer name' => ['Farol', 'Farol da Barra', '___ da Barra'],
    'artist not in the album' => ['Grupo Farol', 'Janelas', 'Janelas'],
    'followed by more words' => ['Farol', 'Janelas - Farol Ao Vivo', 'Janelas - ___ Ao Vivo'],
    'in the middle of a name' => ['Farol', 'Janelas Farol - Ao Vivo', 'Janelas ___ - Ao Vivo'],
    'inside a phrase' => ['Michael Jackson', 'The Essential Michael Jackson', 'The Essential ___'],
    'only part of the name' => ['Harry Styles', "Harry's House", "___'s House"],
    'nothing left but the name' => ['Camila Cabello', 'Camila', null],
    'two artists and nothing else' => ['Zezé Di Camargo & Luciano', 'Camargo & Luciano', null],
    'written without the space' => ['CPM 22', 'CPM22 Acústico', '___ Acústico'],
    'without its leading article' => ['O Rappa', 'Rappa-Mundi', '___-Mundi'],
    'known nickname' => ['Eminem', 'The Marshall Mathers LP', 'The ___ LP'],
    'nickname inside a word' => ['Feid', 'FERXXOCALIPSIS', null],
    'generic word of a name stays' => ['Grupo Farol', 'Grupo Aurora', 'Grupo Aurora'],
    'short name is not a substring' => ['Sia', 'Ansiada', 'Ansiada'],
    'a title made of a symbol' => ['Ed Sheeran', '÷', '÷'],
    'an album that is only the name in brackets' => ['Grupo Farol', '(Grupo Farol)', null],
    'short name left after the article' => ['The Who', "Who's Next", "___'s Next"],
    'three letter word of a longer name stays' => ['Jorge Ben', 'Big Ben', 'Big Ben'],
]);

it('lists a song once when it comes on several albums', function () {
    makeSong(1, 'Maré Alta');
    makeSong(2, 'Maré Alta')->update(['album' => 'Os Maiores Sucessos']);
    makeSong(3, 'Maré Baixa');

    $this->getJson('/songs/search?q=mar')
        ->assertJsonPath('total', 2)
        ->assertJsonCount(2, 'results');
});

it('counts a guest named only in the title as an artist of the album', function () {
    $song = makeSong(9, 'Maré Alta (feat. Banda Aurora)');
    $song->album = 'Noites de Aurora';

    expect($song->maskedAlbum())->toBe('Noites de ___')
        ->and($song->hints()[2]['value'])->toBe('Noites de Aurora');
});

it('keeps an album named after its song even when the song names the artist', function () {
    $song = makeSong(9, 'Farol Aceso');
    $song->artist = 'Farol';
    $song->album = 'Farol Aceso - Single';

    expect($song->maskedAlbum())->toBe('___ Aceso');
});

it('opens a day by its number within its theme, whatever its id', function (string $category, string $path) {
    $daysAgo = fn (int $days, int $id) => DailyChallenge::create([
        'song_id' => makeSong($id)->id, 'date' => today()->subDays($days)->toDateString(), 'category' => $category,
    ]);
    $third = $daysAgo(0, 1);
    $first = $daysAgo(2, 2);
    $second = $daysAgo(1, 3);
    $daysAgo(-1, 4);

    foreach ([1 => $first, 2 => $second, 3 => $third] as $number => $day) {
        $this->get("{$path}/{$number}")->assertInertia(fn (Assert $page) => $page
            ->where('challenge.id', $day->id)
            ->where('number', $number)
            ->where('previousNumber', $number > 1 ? $number - 1 : null)
            ->where('nextNumber', $number < 3 ? $number + 1 : null));
    }

    $this->get($path)->assertInertia(fn (Assert $page) => $page->where('challenge.id', $third->id)->where('number', 3));

    foreach (['0', '4', '5', '01', str_repeat('9', 25)] as $missing) {
        $this->get("{$path}/{$missing}")->assertNotFound();
    }
})->with([['geral', '/play'], ['animes', '/play/animes'], ['games', '/play/games']]);

it('gives the guest along with the artist as the last hint', function () {
    expect(makeSong(9, 'Maré Alta (feat. Banda Aurora)')->hints()[4]['value'])->toEndWith('(feat. Banda Aurora)');
});
