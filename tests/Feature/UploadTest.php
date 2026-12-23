<?php

use App\Filament\Resources\Songs\Animes\CreateAnimeSong;
use App\Filament\Resources\Songs\Animes\EditAnimeSong;
use App\Filament\Resources\Songs\Animes\ListAnimeSongs;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Models\SongMedia;
use App\Models\User;
use App\Support\AudioClip;
use App\Support\OpeningTag;
use App\Support\RoundJudge;
use App\Support\ScheduleGenerator;
use App\Support\ScheduleSpacer;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
    $this->files = [];
});

afterEach(function () {
    array_map(fn (string $file) => @unlink($file), $this->files);
});

function scratch(string $extension): string
{
    $path = sys_get_temp_dir().'/fts-'.bin2hex(random_bytes(6)).".{$extension}";
    test()->files = [...test()->files, $path];

    return $path;
}

function ffmpeg(array $arguments): void
{
    Process::run(['ffmpeg', '-loglevel', 'error', '-y', ...$arguments])->throw();
}

function picture(): string
{
    ffmpeg(['-f', 'lavfi', '-i', 'color=c=red:s=640x480', '-frames:v', '1', '-metadata', 'comment=RESPOSTA', $path = scratch('png')]);

    return $path;
}

/** A tone with the answer written all over it, cover art included. */
function track(int $seconds = 45, string $extension = 'mp3'): string
{
    $path = scratch($extension);
    $art = in_array($extension, ['mp3', 'm4a'], true);

    ffmpeg([
        '-f', 'lavfi', '-i', "sine=frequency=440:duration={$seconds}",
        ...($art ? ['-i', picture(), '-map', '0:a', '-map', '1:v', '-c:v', 'mjpeg', '-disposition:v', 'attached_pic'] : []),
        '-metadata', 'title=RESPOSTA', '-metadata', 'artist=RESPOSTA',
        $path,
    ]);

    return $path;
}

/** @return array{streams: list<array<string, mixed>>, format: array<string, mixed>} */
function probe(string $binary): array
{
    file_put_contents($path = scratch('bin'), $binary);

    return json_decode(Process::run(['ffprobe', '-v', 'error', '-show_streams', '-show_format', '-of', 'json', $path])->throw()->output(), true);
}

function upload(string $path, ?string $name = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name ?? basename($path), file_get_contents($path));
}

function animeData(array $data = []): array
{
    return $data + [
        'title' => 'Tema', 'artist' => 'Banda', 'album' => 'Disco', 'genre' => 'Anime', 'release_date' => '2020-01-01',
        'work' => 'Meu Anime', 'work_year' => 2020, 'work_genre' => 'Ação',
    ];
}

function uploaded(array $data = []): Song
{
    Livewire::test(CreateAnimeSong::class)
        ->fillForm(animeData($data + ['audio_file' => upload(track())]))
        ->call('create')
        ->assertHasNoFormErrors();

    return Song::latest('id')->firstOrFail();
}

function anime(array $attributes = []): Song
{
    static $next = 5000;

    return Song::create($attributes + [
        'itunes_id' => $next++, 'title' => 'Faixa', 'artist' => 'Artista', 'album' => 'Disco', 'genre' => 'Anime', 'length' => 90,
        'release_date' => '2010-01-01', 'preview_url' => 'https://example.com/a.m4a', 'artwork_url' => 'https://example.com/a.jpg',
        'category' => 'animes', 'work' => 'Anime', 'work_year' => 2010, 'work_genre' => 'Ação',
        'details' => ['status' => 'Finalizado', 'episodes' => '12', 'opening' => 'Abertura 2 · Parte 2'],
    ]);
}

it('cuts thirty seconds with nothing left to read in them', function (string $extension) {
    $clip = AudioClip::cut(track(45, $extension), 5);
    $found = probe($clip['audio']);

    expect($clip['seconds'])->toBe(45)
        ->and($found['streams'])->toHaveCount(1)
        ->and($found['streams'][0]['codec_name'])->toBe('mp3')
        ->and((float) $found['format']['duration'])->toBeGreaterThan(29.5)->toBeLessThan(30.5)
        ->and($found['format']['tags'] ?? [])->not->toHaveKeys(['title', 'artist'])
        ->and($clip['audio'])->not->toContain('RESPOSTA');
})->with(['mp3', 'm4a', 'ogg']);

it('pads a short end with silence so the player always has thirty seconds', function () {
    expect((float) probe(AudioClip::cut(track(20), 8)['audio'])['format']['duration'])->toBeGreaterThan(29.5);
});

it('refuses what it cannot cut', function (Closure $path, int $start) {
    expect(fn () => AudioClip::cut($path(), $start))->toThrow(RuntimeException::class);
})->with([
    'not audio' => [function () {
        file_put_contents($path = scratch('mp3'), 'isto não é áudio');

        return $path;
    }, 0],
    'less than ten seconds left' => [fn () => track(20), 11],
    'past the end' => [fn () => track(20), 60],
    // Recognised by its content, whatever the name says.
    'a list of other files' => [function () {
        $other = basename(track());
        file_put_contents($path = scratch('mp3'), "ffconcat version 1.0\nfile {$other}\nduration 45\n");

        return $path;
    }, 0],
    // A playlist would make ffmpeg open other files of the server.
    'a playlist' => [function () {
        file_put_contents($path = scratch('m3u8'), "#EXTM3U\n#EXTINF:30,\n".track()."\n#EXT-X-ENDLIST\n");

        return $path;
    }, 0],
]);

it('keeps the cover as a plain 300px square', function () {
    $found = probe($cover = AudioClip::cover(picture()));

    expect($found['streams'][0])->toMatchArray(['codec_name' => 'mjpeg', 'width' => 300, 'height' => 300])
        ->and($cover)->not->toContain('RESPOSTA');
});

it('refuses a cover too large to unpack', function () {
    ffmpeg(['-f', 'lavfi', '-i', 'color=c=red:s=6000x6000', '-frames:v', '1', $path = scratch('png')]);

    expect(fn () => AudioClip::cover($path))->toThrow(RuntimeException::class);
});

it('creates a song from a file, without iTunes', function () {
    $song = uploaded(['audio_start' => 3, 'cover_file' => upload(picture())]);

    expect($song->itunes_id)->toBeNull()
        ->and($song->length)->toBe(45)
        ->and($song->preview_url)->toBe('/audio/'.$song->media->audio_token)
        ->and($song->artwork_url)->toBe('/capa/'.$song->media->cover_token)
        ->and($song->media->audio_token)->not->toBe($song->media->cover_token)
        ->and($song->isPlayable())->toBeTrue();
});

it('gives a song without a cover the default one', function () {
    expect(uploaded()->artwork_url)->toBe('/brand/capa.svg')
        ->and(public_path('brand/capa.svg'))->toBeFile();
});

it('serves the clip in ranges, and the cover only by its own token', function () {
    $song = uploaded(['cover_file' => upload(picture())]);
    auth()->logout();

    $this->get($song->preview_url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg')->assertHeader('Cache-Control', 'max-age=3600, private')->assertCookieMissing(config('session.cookie'));
    $this->get($song->preview_url, ['Range' => 'bytes=0-99'])->assertStatus(206)->assertHeader('Content-Length', '100');
    $this->get($song->artwork_url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    // The audio address is seen during the round; it must not open the cover.
    $this->get('/capa/'.$song->media->audio_token)->assertNotFound();
    $this->get('/audio/'.$song->media->cover_token)->assertNotFound();
    $this->get('/audio/'.str_repeat('a', 40))->assertNotFound();

    $url = $song->preview_url;
    $song->delete();
    $this->get($url)->assertNotFound();
    expect(SongMedia::count())->toBe(0);
});

it('shows the file error on its field and keeps nothing', function () {
    file_put_contents($path = scratch('mp3'), 'isto não é áudio');

    Livewire::test(CreateAnimeSong::class)
        ->fillForm(animeData(['audio_file' => upload($path)]))
        ->call('create')
        ->assertHasFormErrors(['audio_file']);

    expect(Song::count())->toBe(0);
});

it('still asks for the iTunes fields without a file', function () {
    Livewire::test(CreateAnimeSong::class)
        ->fillForm(animeData())
        ->call('create')
        ->assertHasFormErrors(['itunes_id', 'preview_url', 'length']);
});

it('saves an uploaded song again without touching its media, and replaces it with a new file', function () {
    $song = uploaded();
    $before = $song->preview_url;

    Livewire::test(EditAnimeSong::class, ['record' => $song->id])->fillForm(['title' => 'Outro'])->call('save')->assertHasNoFormErrors();
    expect($song->refresh()->preview_url)->toBe($before)->and(SongMedia::count())->toBe(1);

    Livewire::test(EditAnimeSong::class, ['record' => $song->id])->fillForm(['audio_file' => upload(track(60))])->call('save')->assertHasNoFormErrors();
    expect($song->refresh()->preview_url)->not->toBe($before)->and($song->length)->toBe(60)->and(SongMedia::count())->toBe(1);

    $song->update(['preview_url' => 'https://example.com/itunes.m4a']);
    expect(SongMedia::count())->toBe(0);
});

it('has no store link without an iTunes id', function () {
    expect(RoundJudge::reveal(anime(['itunes_id' => null]))['apple_url'])->toBeNull()
        ->and(RoundJudge::reveal(anime(['itunes_id' => 42]))['apple_url'])->toBe('https://music.apple.com/us/song/42');
});

it('writes the opening text back exactly as it was read', function () {
    foreach (require database_path('data/anime_openings.php') as $entry) {
        $tag = $entry['details']['opening'] ?? null;
        $parts = OpeningTag::split($tag);

        expect(OpeningTag::join($parts['opening_type'], $parts['opening_number'], $parts['opening_note']))->toBe($tag);
    }

    expect(OpeningTag::join(...array_values(OpeningTag::split('Tema especial'))))->toBe('Tema especial');
});

it('keeps the details when an anime song is saved untouched, and writes the new tag', function () {
    // A key the form has no field for must survive too.
    $song = anime(['details' => ['status' => 'Finalizado', 'episodes' => '12', 'opening' => 'Abertura 2 · Parte 2', 'studio' => 'Estúdio', 'character' => 'Herói']]);
    $before = $song->details;

    Livewire::test(EditAnimeSong::class, ['record' => $song->id])
        ->assertFormSet(['opening_type' => 'Abertura', 'opening_number' => 2, 'opening_note' => 'Parte 2'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($song->refresh()->details)->toBe($before);

    Livewire::test(EditAnimeSong::class, ['record' => $song->id])
        ->fillForm(['opening_type' => 'Encerramento', 'opening_number' => 7, 'opening_note' => null])
        ->call('save');
    expect($song->refresh()->details['opening'])->toBe('Encerramento 7');
});

it('filters anime songs by opening or ending', function () {
    $opening = anime();
    $ending = anime(['details' => ['opening' => 'Encerramento 1']]);

    Livewire::test(ListAnimeSongs::class)
        ->filterTable('opening_type', 'Encerramento')
        ->assertCanSeeTableRecords([$ending])
        ->assertCanNotSeeTableRecords([$opening]);
});

it('says when each song comes out', function () {
    $this->travelTo('2026-05-10 12:00:00');
    $songs = collect(['2026-06-01', '2026-05-10', '2026-04-01', null])->map(function (?string $date) {
        $song = anime();
        $date && DailyChallenge::create(['song_id' => $song->id, 'date' => $date, 'category' => 'animes']);

        return $song;
    });
    $page = Livewire::test(ListAnimeSongs::class);

    foreach (['Sai em 01/06/26', 'Hoje', 'Saiu em 01/04/26', 'Sem dia'] as $i => $label) {
        $page->assertTableColumnStateSet('agenda', $label, $songs[$i]);
    }
});

it('takes the media along when the catalogue is copied', function () {
    $source = scratch('sqlite');
    touch($source);
    config(['database.connections.fixture' => ['driver' => 'sqlite', 'database' => $source]]);
    DB::purge('fixture');
    Artisan::call('migrate', ['--database' => 'fixture']);
    DB::connection('fixture')->table('songs')->insert(['id' => 3, 'itunes_id' => null, 'title' => 'T', 'artist' => 'A', 'album' => 'D', 'genre' => 'Pop', 'length' => 30, 'release_date' => '2010-01-01', 'preview_url' => '/audio/x']);
    DB::connection('fixture')->table('song_media')->insert(['song_id' => 3, 'audio_token' => 'x', 'audio' => base64_encode('som')]);

    $this->artisan('app:copy-catalogue', ['path' => $source])->assertSuccessful();

    expect(SongMedia::sole()->audio)->toBe(base64_encode('som'));
});

it('can be saved again on the same page after a new file', function () {
    $song = anime();
    $page = Livewire::test(EditAnimeSong::class, ['record' => $song->id])
        ->fillForm(['audio_file' => upload(track())])
        ->call('save')
        ->assertHasNoFormErrors();
    $url = $song->refresh()->preview_url;

    $page->call('save')->assertHasNoFormErrors();

    expect($song->refresh()->preview_url)->toBe($url)->and($song->media->audio)->not->toBeNull();
});

it('drops the clip of a song that went back to iTunes but keeps its uploaded cover', function () {
    $song = uploaded(['cover_file' => upload(picture())]);

    $song->update(['preview_url' => 'https://example.com/itunes.m4a']);

    expect($song->media->refresh()->only(['audio', 'audio_token']))->toBe(['audio' => null, 'audio_token' => null])
        ->and($song->media->cover)->not->toBeNull();
});

function tagged(string $extension, array $tags = ['title' => 'Canção', 'artist' => 'Banda', 'album' => 'Disco', 'date' => '2019-04-05']): string
{
    $path = scratch($extension);
    $metadata = collect($tags)->flatMap(fn (string $value, string $key) => ['-metadata', "{$key}={$value}"])->all();
    ffmpeg(['-f', 'lavfi', '-i', 'sine=duration=15', ...$metadata, $path]);

    return $path;
}

it('reads what the file says about the song', function (string $extension) {
    expect(AudioClip::tags(tagged($extension)))->toBe(['title' => 'Canção', 'artist' => 'Banda', 'album' => 'Disco', 'release_date' => '2019-04-05']);
})->with(['mp3', 'm4a', 'ogg']);

it('completes a date that is only a year, and leaves out what it cannot read', function () {
    expect(AudioClip::tags(tagged('mp3', ['date' => '2019'])))->toBe(['release_date' => '2019-01-01'])
        ->and(AudioClip::tags(tagged('mp3', ['date' => 'primavera', 'title' => str_repeat('a', 300)])))->toBe(['title' => str_repeat('a', 255)]);

    file_put_contents($path = scratch('mp3'), 'isto não é áudio');
    expect(AudioClip::tags($path))->toBe([]);
});

it('fills the empty fields from the attached file, and only those', function () {
    Livewire::test(CreateAnimeSong::class)
        ->fillForm(['title' => 'Meu título'])
        ->fillForm(['audio_file' => upload(tagged('mp3'))])
        ->assertFormSet(['title' => 'Meu título', 'artist' => 'Banda', 'album' => 'Disco'])
        ->assertSet('data.release_date', fn (?string $date) => str_starts_with((string) $date, '2019-04-05'));
});

it('asks an anime song for no album, genre or release date, and still puts it in the game', function () {
    Livewire::test(CreateAnimeSong::class)
        ->fillForm(['title' => 'Tema', 'artist' => 'Banda', 'work' => 'Meu Anime', 'audio_file' => upload(track())])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertDontSee('Gênero do iTunes');

    $song = Song::sole();
    expect($song->only(['album', 'genre']))->toBe(['album' => '', 'genre' => ''])
        ->and($song->release_date->toDateString())->toBe('1900-01-01')
        ->and($song->isPlayable())->toBeTrue();
});

it('keeps what iTunes or the song already had in the hidden fields', function () {
    $song = anime();

    Livewire::test(EditAnimeSong::class, ['record' => $song->id])->call('save')->assertHasNoFormErrors();

    expect($song->refresh()->only(['album', 'genre']))->toBe(['album' => 'Disco', 'genre' => 'Anime'])
        ->and($song->release_date->toDateString())->toBe('2010-01-01');
});

it('still needs album, genre and date in the general mode', function (string $column, string $empty) {
    $song = anime(['category' => 'geral', 'work' => null]);
    expect($song->isPlayable())->toBeTrue();

    $song->update([$column => $empty]);

    expect($song->isPlayable())->toBeFalse();
})->with([['album', ''], ['genre', ''], ['release_date', '1900-01-01']]);

// Files downloaded from the web are often this: audio only, in a container the server calls video.
it('takes audio the server sees as something else', function (string $extension, string $type) {
    // In tests Livewire takes the type as declared; in the panel it reads the content.
    $song = uploaded(['audio_file' => upload(track(45, $extension))->mimeType($type)]);

    expect($song->length)->toBe(45);
})->with([['m4a', 'video/mp4'], ['ogg', 'application/ogg']]);

it('says in Portuguese that a file type is not accepted', function () {
    file_put_contents($path = scratch('txt'), 'isto não é áudio');

    Livewire::test(CreateAnimeSong::class)
        ->fillForm(animeData(['audio_file' => upload($path)]))
        ->call('create')
        ->assertSee('Envie um arquivo MP3, M4A ou OGG.');
});

it('shows the cover of an uploaded song in the table', function () {
    $song = uploaded(['cover_file' => upload(picture())]);

    // A bare path is taken for a file on disk, and shows as an empty square.
    Livewire::test(ListAnimeSongs::class)->assertSee('src="'.url($song->artwork_url).'"', false);
});

it('draws empty file fields after adding and continuing', function () {
    $page = Livewire::test(CreateAnimeSong::class)->fillForm(animeData(['audio_file' => upload(track())]));
    // The browser keeps the sent file while the field stays the same element, so it has to be a new one.
    $keys = fn () => collect(['audio_file', 'cover_file'])
        ->map(fn (string $name) => $page->instance()->form->getComponent(fn ($field) => $field instanceof FileUpload && $field->getName() === $name)->getKey())
        ->all();
    $before = $keys();

    $page->call('create', true)->assertHasNoFormErrors()->assertSchemaStateSet(['title' => null]);

    expect($keys())->each->not->toBeIn($before);
});

it('takes an anime song without title and artist, named after the anime', function () {
    ffmpeg(['-f', 'lavfi', '-i', 'sine=frequency=440:duration=45', $plain = scratch('mp3')]);
    $song = uploaded(['title' => null, 'artist' => null, 'audio_file' => upload($plain)]);

    expect($song->title)->toBe('Meu Anime')
        ->and($song->artist)->toBe('')
        ->and($song->isPlayable())->toBeTrue()
        ->and(collect($song->hints())->last())->toBe(['label' => 'Personagem principal', 'value' => 'Não informado']);

    Livewire::test(EditAnimeSong::class, ['record' => $song->id])
        ->fillForm(['title' => null, 'work' => 'Outro Nome'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($song->fresh()->only(['title', 'artist']))->toBe(['title' => 'Outro Nome', 'artist' => '']);
});

it('does not take songs without an artist for songs of the same artist', function () {
    $songs = collect(range(1, 20))->map(fn (int $i) => anime(['work' => "w{$i}", 'artist' => '']));
    $named = anime(['work' => 'named', 'artist' => 'Outra']);

    // With the blank counted as one artist, the only named song would always come first or second.
    $positions = collect(range(1, 20))->map(fn () => ScheduleSpacer::order($songs->concat([$named]), fn (Song $song) => $song->work)->pluck('work')->search('named'));

    expect($positions->max())->toBeGreaterThan(1);

    DailyChallenge::create(['song_id' => $songs[0]->id, 'category' => 'animes', 'date' => '2027-01-01']);
    $day = DailyChallenge::create(['song_id' => $songs[1]->id, 'category' => 'animes', 'date' => '2027-01-02']);
    Song::whereNotIn('id', [$songs[0]->id, $songs[1]->id, $songs[2]->id, $named->id])->delete();
    $picked = collect(range(1, 30))->map(fn () => ScheduleGenerator::replacementFor($day)->work)->unique();

    expect($picked->sort()->values()->all())->toBe(['named', 'w3']);
});

it('plays the current clip beside the field that replaces it', function () {
    Livewire::test(EditAnimeSong::class, ['record' => uploaded()->id])->assertSee('Trecho atual');
    Livewire::test(EditAnimeSong::class, ['record' => anime()->id])->assertDontSee('Trecho atual');
});
