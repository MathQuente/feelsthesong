<?php

use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function searchable(int $id, string $title, array $attributes = []): Song
{
    return Song::create($attributes + [
        'itunes_id' => $id,
        'title' => $title,
        'artist' => 'Artista',
        'album' => 'Disco',
        'genre' => 'Pop',
        'length' => 100,
        'release_date' => '2010-01-01',
        'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/a.jpg',
    ]);
}

function hit(string $method, string $url, string $ip = '203.0.113.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeader('X-Forwarded-For', $ip)
        ->json($method, $url);
}

function exhaust(string $method, string $url, int $limit, string $ip = '203.0.113.1'): void
{
    foreach (range(1, $limit) as $_) {
        expect(hit($method, $url, $ip)->status())->not->toBe(429);
    }
}

it('refuses a search term that is not a short string', function () {
    $this->getJson('/songs/search?q[]=a')->assertUnprocessable();
    $this->getJson('/songs/search?q='.str_repeat('a', 201))->assertUnprocessable();
});

it('searches ignoring case and treats wildcards as plain characters', function () {
    searchable(1, 'Farol');
    searchable(2, '100% Real');
    searchable(3, 'Back\\Slash');

    $this->getJson('/songs/search?q=farol')->assertJsonPath('total', 1);
    $this->getJson('/songs/search?q=%25')->assertJsonPath('total', 1)->assertJsonPath('results.0.title', '100% Real');
    $this->getJson('/songs/search?q=f_rol')->assertJsonPath('total', 0);
    $this->getJson('/songs/search?q='.urlencode('k\\s'))->assertJsonPath('total', 1);
});

it('searches the aliases of a work ignoring case', function () {
    searchable(1, 'Faixa', ['category' => 'games', 'work' => 'The Elder Scrolls V', 'work_aliases' => ['Skyrim']]);

    $this->getJson('/songs/search?category=games&q=SKYRIM')->assertJsonPath('total', 1);
    $this->getJson('/songs/search?category=games&q=sky_im')->assertJsonPath('total', 0);
});

it('limits the search by address', function () {
    exhaust('GET', '/songs/search', 240);

    hit('GET', '/songs/search')->assertTooManyRequests();
});

it('limits the endless draw and the judging by address', function () {
    exhaust('GET', '/infinite/next', 30);
    hit('GET', '/infinite/next')->assertTooManyRequests();

    exhaust('GET', '/infinite/state', 60);
    hit('GET', '/infinite/state')->assertTooManyRequests();
    hit('GET', '/play/1/state')->assertTooManyRequests();
});

it('limits the room list and the room actions by address', function () {
    exhaust('GET', '/salas', 120);
    hit('GET', '/salas')->assertTooManyRequests();

    foreach (['iniciar', 'sair', 'remover', 'revanche'] as $index => $action) {
        $ip = '198.51.100.'.($index + 1);
        exhaust('POST', "/salas/ABCDEF/{$action}", 30, $ip);
        hit('POST', "/salas/ABCDEF/{$action}", $ip)->assertTooManyRequests();
    }
});

it('tells players behind the same proxy apart', function () {
    exhaust('GET', '/infinite/next', 30, '203.0.113.1');

    hit('GET', '/infinite/next', '203.0.113.1')->assertTooManyRequests();
    hit('GET', '/infinite/next', '203.0.113.2')->assertOk();
});

it('ignores addresses a client puts in front of the one the proxy appended', function () {
    exhaust('GET', '/infinite/next', 30, '1.1.1.1, 203.0.113.1');

    hit('GET', '/infinite/next', '2.2.2.2, 203.0.113.1')->assertTooManyRequests();
});
