<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\PlainText;
use App\Support\VersionPicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** "Mãe" as iTunes sometimes sends it: the tilde is a character of its own. */
const SPLIT_MAE = "Ma\u{0303}e Solteira";

function textSong(array $attributes = []): Song
{
    return Song::create([
        'itunes_id' => fake()->unique()->numberBetween(1, 1_000_000),
        'title' => 'Maré', 'artist' => 'Grupo Farol', 'album' => 'Janelas', 'genre' => 'MPB',
        'length' => 222, 'release_date' => '1998-05-01',
        'preview_url' => 'https://example.com/preview.m4a', 'artwork_url' => 'https://example.com/cover.jpg',
        ...$attributes,
    ]);
}

it('writes text the way a keyboard does', function (string $given, string $plain) {
    expect(PlainText::clean($given))->toBe($plain);
})->with([
    'split accent' => [SPLIT_MAE, 'Mãe Solteira'],
    'curly apostrophes' => ['We Don’t ‘Talk’ DʼAngelo D´Angelo', "We Don't 'Talk' D'Angelo D'Angelo"],
    'curly quotes' => ['“Maré”', '"Maré"'],
    'special spaces' => ["The\u{00A0}Vagabond\u{3000}II", 'The Vagabond II'],
    'doubled and outer spaces' => ['  Belos  (A Verdade) ', 'Belos (A Verdade)'],
    'dashes and wide letters stay' => ['sky＆blue – Ｗ ～', 'sky＆blue – Ｗ ～'],
    'broken text is left alone' => ["Mar\xE9", "Mar\xE9"],
]);

it('saves every name in plain form', function () {
    $song = textSong([
        'title' => SPLIT_MAE, 'artist' => 'D’Angelo', 'album' => SPLIT_MAE.' - Single',
        'work' => 'JoJo’s', 'franchise' => 'JoJo’s', 'work_aliases' => ['JoJo’s Adventure'],
    ])->fresh();

    expect([$song->title, $song->artist, $song->album, $song->work, $song->franchise, $song->work_aliases])
        ->toBe(['Mãe Solteira', "D'Angelo", 'Mãe Solteira - Single', "JoJo's", "JoJo's", ["JoJo's Adventure"]]);
});

it('finds a song whichever way the term is written', function (string $title, string $term) {
    textSong(['title' => $title]);

    $this->getJson('/songs/search?q='.urlencode($term))->assertJsonPath('total', 1);
})->with([
    'title sent split' => [SPLIT_MAE, 'mãe'],
    'term sent split' => ['Mãe Solteira', "ma\u{0303}e"],
    'curly title, straight term' => ['Don’t', "don't"],
    'straight title, curly term' => ["Don't", 'don’t'],
    'special space in the term' => ['Mãe Solteira', "Mãe\u{00A0}Solteira"],
]);

it('lists nothing for a term of spaces only', function () {
    textSong();

    $this->getJson('/songs/search?q='.urlencode("\u{00A0}\u{3000}"))->assertJsonPath('total', 0);
});

it('accepts a guess saved with the old text', function (string $title, string $guess) {
    $song = textSong(['title' => $title]);
    $day = DailyChallenge::create(['song_id' => $song->id, 'date' => today()]);

    $this->getJson("/play/{$day->id}/state?".http_build_query(['guesses' => [$guess]]))->assertJsonPath('status', 'won');
})->with([
    'split accent' => [SPLIT_MAE, SPLIT_MAE.' — Grupo Farol'],
    'curly apostrophe' => ['Don’t', 'Don’t — Grupo Farol'],
]);

it('reads split and joined accents as the same name', function () {
    expect(VersionPicker::fold(SPLIT_MAE))->toBe(VersionPicker::fold('Mãe Solteira'));
});

it('rewrites what is already stored', function () {
    $song = textSong();
    $untouched = textSong(['title' => 'Sem mudança']);
    // Past the model, as the rows written before are.
    DB::table('songs')->where('id', $song->id)->update([
        'title' => SPLIT_MAE, 'artist' => 'D’Angelo', 'franchise' => 'JoJo’s', 'updated_at' => '2020-01-01 00:00:00',
        'work_aliases' => json_encode(['“Maré” 進撃', 'JoJo’s'], JSON_UNESCAPED_UNICODE),
    ]);
    DB::table('songs')->where('id', $untouched->id)->update(['updated_at' => '2020-01-01 00:00:00']);

    (require database_path('migrations/2026_12_25_000000_plain_text_on_songs.php'))->up();

    $row = DB::table('songs')->find($song->id);
    expect([$row->title, $row->artist, $row->franchise, $row->album])->toBe(['Mãe Solteira', "D'Angelo", "JoJo's", 'Janelas'])
        ->and($row->work_aliases)->toBe('["\"Maré\" 進撃","JoJo\'s"]')
        ->and(DB::table('songs')->find($untouched->id)->updated_at)->toBe('2020-01-01 00:00:00');
});

it('cleans the term for the searches of the panel too', function () {
    textSong(['title' => 'Don’t']);

    expect(Song::matching(['title'], 'don’t')->count())->toBe(1);
});

it('finds a name with the apostrophe left out, or typed where there is none', function (string $title, string $term) {
    textSong(['title' => $title]);

    $this->getJson('/songs/search?q='.urlencode($term))->assertJsonPath('total', 1);
})->with([
    'left out' => ["Don't", 'dont'],
    'typed anyway' => ['Dont', "don't"],
]);

it('lists nothing for a lone apostrophe', function () {
    textSong();

    $this->getJson('/songs/search?q='.urlencode("'"))->assertJsonPath('total', 0);
});

it('accepts a guess without the apostrophe', function (array $attributes, string $guess) {
    $day = DailyChallenge::create(['song_id' => textSong($attributes)->id, 'date' => today()]);

    $this->getJson("/play/{$day->id}/state?".http_build_query(['guesses' => [$guess]]))->assertJsonPath('status', 'won');
})->with([
    'title' => [['title' => "Don't"], 'dont'],
    'title and artist' => [['title' => "Don't"], 'Dont — Grupo Farol'],
    'work' => [['work' => "JoJo's"], 'jojos'],
]);

it('ignores accents in the search, either way', function (string $artist, string $term) {
    textSong(['artist' => $artist]);

    $this->getJson('/songs/search?q='.urlencode($term))->assertJsonPath('total', 1);
})->with([
    'left out' => ['Zé Vaqueiro', 'ze vaqueiro'],
    'typed anyway' => ['Ze Vaqueiro', 'zé vaqueiro'],
    'capital' => ['Érika', 'erika'],
]);

it('keeps the marks that change a Japanese word', function () {
    textSong(['artist' => 'がくと']);

    expect(Song::matching(['artist'], 'かくと')->count())->toBe(0);
});

it('accepts a guess typed without accents', function () {
    $song = textSong(['title' => 'Coração']);

    expect($song->isNamedBy('coracao'))->toBeTrue();
    expect(textSong(['title' => 'Mø'])->isNamedBy('mo'))->toBeTrue();
});

it('accepts the work typed without accents', function () {
    $song = textSong(['work' => 'Pokémon', 'work_aliases' => ['Érase']]);

    expect($song->isFromWork('pokemon'))->toBeTrue()
        ->and($song->isFromWork('erase: tema'))->toBeTrue();
});

it('pairs every accented letter with one plain letter, as TRANSLATE takes them', function () {
    $constants = new ReflectionClass(Song::class);

    expect(mb_strlen($constants->getConstant('ACCENTED')))->toBe(mb_strlen($constants->getConstant('UNACCENTED')));
});
