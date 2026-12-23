<?php

use App\Models\DailyChallenge;
use App\Models\Room;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** The content of a meta tag, decoded. */
function meta(string $url, string $property): ?string
{
    $html = test()->get($url)->assertOk()->getContent();

    return preg_match('/<meta (?:property|name)="'.preg_quote($property, '/').'" content="([^"]*)"/', $html, $found)
        ? html_entity_decode($found[1], ENT_QUOTES)
        : null;
}

function metaDay(string $date, string $category = 'geral', int $id = 1): DailyChallenge
{
    $song = Song::create([
        'itunes_id' => $id, 'title' => "Segredo {$id}", 'artist' => "Conjunto {$id}", 'album' => 'Disco', 'genre' => 'MPB',
        'length' => 200, 'release_date' => '2008-01-01', 'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg', 'category' => $category, 'work' => $category === 'geral' ? null : "Obra {$id}",
    ]);

    return DailyChallenge::create(['song_id' => $song->id, 'date' => $date, 'category' => $category]);
}

it('numbers only the preview of a link to one day', function () {
    metaDay(today()->subDay()->toDateString(), 'animes', 1);
    metaDay(today()->toDateString(), 'animes', 2);

    expect(meta('/play/animes/2', 'og:title'))->toBe('Animes #2 - FeelsTheSong')
        ->and(meta('/play/animes', 'og:title'))->toBe('Desafio do dia - Animes - FeelsTheSong');
});

it('uses the picture of the theme', function (string $url, string $picture) {
    foreach (['geral', 'animes', 'games'] as $id => $category) {
        metaDay(today()->toDateString(), $category, $id + 1);
    }

    expect(meta($url, 'og:image'))->toBe(url("/brand/og-{$picture}.png"))
        ->and(public_path("brand/og-{$picture}.png"))->toBeFile();
})->with([
    ['/', 'geral'], ['/play', 'geral'], ['/play/animes', 'animes'], ['/play/games/infinito', 'games'],
    ['/play/animes/dias', 'animes'], ['/salas', 'sala'],
]);

it('describes the room behind an invite link, escaping the nickname', function () {
    metaDay(today()->toDateString());

    $code = $this->withSession(['player_key' => 'ana'])->postJson('/salas', [
        'nickname' => '"><script>', 'visibility' => 'private', 'category' => 'geral', 'rounds' => 5, 'seconds' => 60,
    ])->assertCreated()->json('code');

    expect(meta("/salas/{$code}", 'og:title'))->toBe('Sala de "><script> - FeelsTheSong')
        ->and(meta("/salas/{$code}", 'og:description'))->toContain($code)
        ->and($this->get("/salas/{$code}")->getContent())->not->toContain('content="Sala de "><script>');
});

it('falls back to the site preview for a room that does not exist', function () {
    expect(meta('/salas/ZZZZZZ', 'og:title'))->toBe('FeelsTheSong')
        ->and(Room::count())->toBe(0);
});

it('never puts the answer in the head of a page', function (string $category) {
    metaDay(today()->toDateString(), $category);
    $path = $category === 'geral' ? '/play/1' : "/play/{$category}/1";
    $head = Str::before($this->get($path)->assertOk()->getContent(), '</head>');

    expect($head)->toContain('og:title')->not->toContain('Segredo 1')->not->toContain('Conjunto 1')->not->toContain('Obra 1');
})->with(['geral', 'animes', 'games']);
