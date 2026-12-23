<?php

use App\Models\SongRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ask(array $fields = [])
{
    return test()->postJson('/pedidos', $fields + ['category' => 'animes', 'title' => 'Frieren']);
}

it('shows the form', function () {
    $this->get('/pedidos')->assertOk()->assertInertia(fn ($page) => $page->component('Requests'));
});

it('keeps a request as it was typed, and nothing about who sent it', function () {
    ask(['title' => '  <script>alert(1)</script> ', 'detail' => 'abertura 2', 'note' => ''])->assertOk()->assertExactJson(['ok' => true]);

    expect(SongRequest::sole()->only('category', 'title', 'detail', 'note', 'status'))->toBe([
        'category' => 'animes', 'title' => '<script>alert(1)</script>', 'detail' => 'abertura 2', 'note' => null, 'status' => 'new',
    ]);
});

it('refuses what does not fit', function (array $fields, string $field) {
    ask($fields)->assertJsonValidationErrorFor($field);

    expect(SongRequest::count())->toBe(0);
})->with([
    'no name' => [['title' => '   '], 'title'],
    'a long name' => [['title' => str_repeat('a', 121)], 'title'],
    'a long detail' => [['detail' => str_repeat('a', 121)], 'detail'],
    'a long note' => [['note' => str_repeat('a', 301)], 'note'],
    'an unknown mode' => [['category' => 'filmes'], 'category'],
    'a list for a name' => [['title' => ['a']], 'title'],
    'a list for a mode' => [['category' => ['a'], 'title' => ''], 'category'],
]);

it('accepts the longest of each field', function () {
    ask(['title' => str_repeat('é', 120), 'detail' => str_repeat('é', 120), 'note' => str_repeat('é', 300)])->assertOk();

    expect(SongRequest::count())->toBe(1);
});

it('answers a robot that fills the hidden field as if it worked, and keeps nothing', function () {
    ask(['ref_extra' => 'http://spam.example'])->assertOk()->assertExactJson(['ok' => true]);

    expect(SongRequest::count())->toBe(0);
});

it('stops taking requests while too many wait for an answer', function () {
    SongRequest::insert(array_fill(0, SongRequest::MAX_NEW - 1, ['category' => 'geral', 'title' => 'x', 'status' => 'new']));
    // Answered ones do not take room.
    SongRequest::create(['category' => 'geral', 'title' => 'y', 'status' => SongRequest::ADDED]);

    ask()->assertOk();
    ask()->assertStatus(422)->assertJsonPath('errors.queue.0', 'Recebemos muitos pedidos. Tente de novo outro dia.');

    expect(SongRequest::where('status', SongRequest::NEW)->count())->toBe(SongRequest::MAX_NEW);
});

it('limits how fast one address can ask', function () {
    foreach (range(1, 10) as $i) {
        ask()->assertOk();
    }

    ask()->assertTooManyRequests()->assertJsonMissingPath('errors');
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2']);
    ask()->assertOk();
});

it('limits how many one address can ask in a day, and says so', function () {
    foreach (range(1, 20) as $i) {
        ask()->assertOk();

        if ($i % 10 === 0) {
            $this->travel(61)->seconds();
        }
    }

    ask()->assertTooManyRequests()->assertJsonPath('errors.limit.0', 'Você já enviou muitos pedidos hoje. Tente amanhã.');

    $this->travel(1)->days();
    ask()->assertOk();
});
