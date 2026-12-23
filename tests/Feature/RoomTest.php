<?php

use App\Events\RoomUpdated;
use App\Models\Room;
use App\Models\Song;
use App\Support\RoomEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([RoomUpdated::class]);
    $this->freezeSecond();
});

function roomSong(int $id, array $extra = []): Song
{
    return Song::create($extra + [
        'itunes_id' => $id, 'title' => "Segredo {$id}", 'artist' => "Conjunto {$id}", 'album' => 'Disco', 'genre' => 'MPB',
        'length' => 200, 'release_date' => '2008-01-01', 'preview_url' => "https://example.com/{$id}.m4a", 'artwork_url' => 'https://example.com/a.jpg',
    ]);
}

function asPlayer(string $player)
{
    return test()->withSession(['player_key' => $player]);
}

function openRoom(array $extra = [], string $host = 'ana'): string
{
    return asPlayer($host)->postJson('/salas', $extra + [
        'nickname' => ucfirst($host), 'visibility' => 'public', 'category' => 'geral', 'rounds' => 5, 'seconds' => 60,
    ])->assertCreated()->json('code');
}

function joinRoom(string $code, string $player, ?string $nickname = null)
{
    return asPlayer($player)->postJson("/salas/{$code}/entrar", ['nickname' => $nickname ?? ucfirst($player)]);
}

function roomState(string $code, string $player): array
{
    return asPlayer($player)->getJson("/salas/{$code}/estado")->assertOk()->json();
}

function startedRoom(array $extra = []): string
{
    foreach (range(1, 6) as $id) {
        roomSong($id);
    }

    $code = openRoom($extra);
    joinRoom($code, 'bia')->assertOk();
    asPlayer('ana')->postJson("/salas/{$code}/iniciar")->assertOk();

    return $code;
}

/** The song of the round on air, read from the database as no player can. */
function answerOf(string $code): Song
{
    $room = Room::where('code', $code)->firstOrFail();

    return $room->roomRounds()->where('number', $room->current_round)->firstOrFail()->song;
}

function guessIn(string $code, string $player, ?string $guess, int $round = 1)
{
    return asPlayer($player)->postJson("/salas/{$code}/palpite", ['guess' => $guess, 'round' => $round]);
}

function rightGuess(string $code): string
{
    $song = answerOf($code);

    return "{$song->title} — {$song->artist}";
}

it('creates a room with a six character code and its creator as host', function () {
    roomSong(1);
    $code = openRoom();

    expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{6}$/');

    $state = roomState($code, 'ana');
    expect($state['status'])->toBe('waiting')
        ->and($state['name'])->toBe('Sala de Ana')
        ->and($state['me']['host'])->toBeTrue()
        ->and($state['players'])->toHaveCount(1);
});

it('refuses a room with unknown options or no songs', function () {
    $options = ['nickname' => 'Ana', 'visibility' => 'public', 'category' => 'geral', 'rounds' => 5, 'seconds' => 60];

    asPlayer('ana')->postJson('/salas', $options)->assertUnprocessable()->assertJsonValidationErrors('category');

    roomSong(1);
    asPlayer('ana')->postJson('/salas', ['rounds' => 7, 'seconds' => 10, 'nickname' => 'A'] + $options)
        ->assertUnprocessable()->assertJsonValidationErrors(['rounds', 'seconds', 'nickname']);
});

it('lists only public rooms with a free seat and someone online', function () {
    roomSong(1);
    $public = openRoom(host: 'ana');
    openRoom(['visibility' => 'private'], 'bia');

    $this->get('/salas')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Rooms/Index')->has('rooms', 1)->where('rooms.0.code', $public));

    foreach (range(1, 7) as $number) {
        joinRoom($public, "p{$number}")->assertOk();
    }
    $this->get('/salas')->assertInertia(fn (Assert $page) => $page->has('rooms', 0));

    asPlayer('p1')->postJson("/salas/{$public}/sair")->assertOk();
    $this->travel(31)->seconds();
    $this->get('/salas')->assertInertia(fn (Assert $page) => $page->has('rooms', 0));
});

it('refuses a repeated nickname and a ninth player', function () {
    roomSong(1);
    $code = openRoom();

    joinRoom($code, 'bia', ' ANA ')->assertUnprocessable()->assertJsonValidationErrors('nickname');

    foreach (range(1, 7) as $number) {
        joinRoom($code, "p{$number}")->assertOk();
    }

    joinRoom($code, 'bia')->assertUnprocessable()->assertJsonValidationErrors('room');
});

it('lets a member change the nickname without taking a second seat', function () {
    roomSong(1);
    $code = openRoom();

    joinRoom($code, 'ana', 'Aninha')->assertOk();

    $players = roomState($code, 'ana')['players'];
    expect($players)->toHaveCount(1)->and($players[0]['nickname'])->toBe('Aninha');
});

it('starts only by the host and with two players', function () {
    roomSong(1);
    $code = openRoom();

    asPlayer('ana')->postJson("/salas/{$code}/iniciar")->assertUnprocessable();

    joinRoom($code, 'bia')->assertOk();
    asPlayer('bia')->postJson("/salas/{$code}/iniciar")->assertForbidden();
    asPlayer('ana')->postJson("/salas/{$code}/iniciar")->assertOk();

    expect(roomState($code, 'bia')['status'])->toBe('playing');
});

it('draws songs without repeating and only as many as there are', function () {
    $ids = [roomSong(1)->id, roomSong(2)->id];
    roomSong(3, ['genre' => 'K-Pop']);
    $code = openRoom(['genre' => 'mpb']);
    joinRoom($code, 'bia');
    asPlayer('ana')->postJson("/salas/{$code}/iniciar")->assertOk();

    expect(Room::first()->roomRounds()->pluck('song_id')->sort()->values()->all())->toBe($ids)
        ->and(roomState($code, 'ana')['rounds'])->toBe(2);
});

it('hides the answer until the round ends, even from who already solved it', function () {
    $code = startedRoom();
    $answer = answerOf($code);

    guessIn($code, 'ana', "{$answer->title} — {$answer->artist}")->assertOk();

    foreach (['ana', 'bia', 'stranger'] as $player) {
        $state = roomState($code, $player);
        // A player's own guess may carry the title back.
        unset($state['current']['me']['guesses']);
        $json = json_encode($state);

        expect($state['current']['song'] ?? null)->toBeNull()
            ->and($json)->not->toContain('song_id')
            ->and($json)->not->toContain($answer->artist);

        foreach (Room::first()->roomRounds()->where('number', '>', 1)->get() as $later) {
            expect($json)->not->toContain("\/{$later->song_id}.m4a");
        }
    }

    expect(json_encode(roomState($code, 'bia')))->not->toContain($answer->title)
        ->and(roomState($code, 'stranger')['current'])->toBeNull();
});

it('shows the progress of others but never their guesses', function () {
    $code = startedRoom();

    guessIn($code, 'ana', 'palpite secreto')->assertOk();

    $state = roomState($code, 'bia');
    expect(json_encode($state))->not->toContain('palpite secreto')
        ->and(collect($state['players'])->firstWhere('nickname', 'Ana')['progress'])->toBe(['attempts' => 1, 'status' => 'playing'])
        ->and(array_column($state['players'], 'gained'))->toBe([null, null])
        ->and(roomState($code, 'ana')['current']['me']['guesses'])->toBe(['palpite secreto']);
});

it('pays a first try win in full plus the time bonus', function () {
    $code = startedRoom();

    guessIn($code, 'ana', rightGuess($code))->assertOk();

    expect(roomState($code, 'ana')['me']['score'])->toBe(1500);
});

it('pays less for more attempts and less time left', function () {
    $code = startedRoom();

    guessIn($code, 'ana', 'errada')->assertOk();
    guessIn($code, 'ana', null)->assertOk();
    $this->travel(30)->seconds();
    guessIn($code, 'ana', rightGuess($code))->assertOk();

    // Third attempt (650) with half of the clock (250).
    expect(roomState($code, 'ana')['me']['score'])->toBe(900);
});

it('pays nothing after six misses and takes no seventh guess', function () {
    $code = startedRoom();

    foreach (range(1, 6) as $ignored) {
        guessIn($code, 'ana', null)->assertOk();
    }

    guessIn($code, 'ana', rightGuess($code))->assertUnprocessable();
    expect(roomState($code, 'ana')['me']['score'])->toBe(0)
        ->and(roomState($code, 'ana')['current']['song'] ?? null)->toBeNull();
});

it('takes a single guess per request', function () {
    $code = startedRoom();

    asPlayer('ana')->postJson("/salas/{$code}/palpite", ['guess' => ['', '', '', '', '', ''], 'round' => 1])
        ->assertUnprocessable();
});

it('ends the round when everyone is done and reveals it for ten seconds', function () {
    $code = startedRoom();
    $answer = answerOf($code);

    guessIn($code, 'ana', rightGuess($code));
    expect(roomState($code, 'ana')['current']['phase'])->toBe('guessing');
    guessIn($code, 'bia', rightGuess($code));

    $state = roomState($code, 'bia');
    expect($state['current']['phase'])->toBe('reveal')
        ->and($state['current']['song']['title'])->toBe($answer->title)
        ->and(collect($state['players'])->firstWhere('nickname', 'Bia')['gained'])->toBe(1500);

    $this->travel(9)->seconds();
    expect(roomState($code, 'ana')['round'])->toBe(1);
    $this->travel(1)->seconds();
    expect(roomState($code, 'ana')['round'])->toBe(2);
});

it('ends the round when the clock runs out and refuses late guesses', function () {
    $code = startedRoom(['seconds' => 45]);
    $late = rightGuess($code);

    $this->travel(45)->seconds();
    guessIn($code, 'ana', $late)->assertUnprocessable();

    expect(roomState($code, 'ana')['current']['phase'])->toBe('reveal')
        ->and(roomState($code, 'ana')['me']['score'])->toBe(0);
});

it('does not apply a guess of a past round to the next one', function () {
    $code = startedRoom();
    guessIn($code, 'ana', rightGuess($code));
    guessIn($code, 'bia', rightGuess($code));
    $this->travel(10)->seconds();

    guessIn($code, 'ana', 'atrasada', round: 1)->assertUnprocessable();
    expect(roomState($code, 'ana')['current']['me']['guesses'])->toBe([]);
});

it('makes a late player wait for the next round', function () {
    $code = startedRoom();
    joinRoom($code, 'caio')->assertOk();

    $state = roomState($code, 'caio');
    expect($state['me']['playing'])->toBeFalse()
        ->and($state['current']['preview_url'])->toBeNull();
    guessIn($code, 'caio', 'x')->assertUnprocessable();

    // The round does not wait for who joined late.
    guessIn($code, 'ana', rightGuess($code));
    guessIn($code, 'bia', rightGuess($code));
    $this->travel(10)->seconds();

    expect(roomState($code, 'caio')['me']['playing'])->toBeTrue();
});

it('gives back the seat and the points to who reloads or comes back', function () {
    $code = startedRoom();
    guessIn($code, 'bia', rightGuess($code));

    asPlayer('bia')->postJson("/salas/{$code}/sair")->assertOk();
    joinRoom($code, 'bia')->assertOk();

    $state = roomState($code, 'bia');
    expect($state['me']['score'])->toBe(1500)
        ->and($state['current']['me']['status'])->toBe('won')
        ->and($state['players'])->toHaveCount(2);
});

it('hands the room to the oldest player online when the host is gone', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');
    joinRoom($code, 'caio');

    asPlayer('ana')->postJson("/salas/{$code}/sair")->assertOk();
    expect(roomState($code, 'bia')['me']['host'])->toBeTrue();

    foreach (range(1, 8) as $ignored) {
        $this->travel(5)->seconds();
        roomState($code, 'caio');
    }
    expect(roomState($code, 'caio')['me']['host'])->toBeTrue();
});

it('drops from the lobby who is away for over three minutes', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');

    $this->travel(181)->seconds();

    expect(roomState($code, 'ana')['players'])->toHaveCount(1);
});

it('closes the room when the last player leaves', function () {
    roomSong(1);
    $code = openRoom();

    asPlayer('ana')->postJson("/salas/{$code}/sair")->assertOk();

    expect(Room::count())->toBe(0);
    asPlayer('ana')->getJson("/salas/{$code}/estado")->assertNotFound();
});

it('lets only the host remove a player, who cannot return', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');
    $bia = roomState($code, 'bia')['me']['id'];
    $ana = roomState($code, 'ana')['me']['id'];

    asPlayer('bia')->postJson("/salas/{$code}/remover", ['player' => $ana])->assertForbidden();
    asPlayer('ana')->postJson("/salas/{$code}/remover", ['player' => $bia])->assertOk();

    expect(roomState($code, 'bia')['removed'])->toBeTrue();
    joinRoom($code, 'bia')->assertForbidden();
});

it('logs who was removed without the nicknames', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');
    $bia = roomState($code, 'bia')['me']['id'];
    $ana = roomState($code, 'ana')['me']['id'];
    Log::spy();

    asPlayer('ana')->postJson("/salas/{$code}/remover", ['player' => $bia])->assertOk();

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'room.player_removed'
        && $context === ['room' => $code, 'by' => $ana, 'player' => $bia])->once();
});

it('finishes after the last round and starts over with zeroed scores', function () {
    $code = startedRoom();

    foreach (range(1, 5) as $round) {
        guessIn($code, 'ana', rightGuess($code), $round)->assertOk();
        guessIn($code, 'bia', 'errada', $round)->assertOk();
        // The clock of the round, then the ten seconds of the answer, with both still connected.
        foreach (range(1, 7) as $ignored) {
            $this->travel(10)->seconds();
            roomState($code, 'ana');
            roomState($code, 'bia');
        }
    }

    expect(roomState($code, 'ana')['status'])->toBe('finished');
    asPlayer('bia')->postJson("/salas/{$code}/revanche")->assertForbidden();
    asPlayer('ana')->postJson("/salas/{$code}/revanche")->assertOk();

    $state = roomState($code, 'ana');
    expect($state['status'])->toBe('waiting')
        ->and(array_column($state['players'], 'score'))->toBe([0, 0]);
});

it('tells the room that something changed, without any data', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');

    Event::assertDispatched(RoomUpdated::class, fn (RoomUpdated $event) => $event->code === $code
        && $event->broadcastWith() === [] && $event->broadcastOn()->name === "room.{$code}");
});

it('keeps the pages of a room and reports an unknown code', function () {
    roomSong(1);
    $code = openRoom();

    $this->get("/salas/{$code}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Rooms/Show')->where('code', $code)->where('found', true));
    $this->get('/salas/ZZZZZZ')->assertOk()->assertInertia(fn (Assert $page) => $page->where('found', false));
});

it('removes rooms abandoned for a day when a new one is created', function () {
    roomSong(1);
    openRoom();

    $this->travel(25)->hours();
    openRoom(host: 'bia');

    expect(Room::count())->toBe(1);
});

it('ignores a room closed while the request waited for it', function () {
    roomSong(1);
    $code = openRoom();
    $stale = Room::where('code', $code)->firstOrFail();
    Room::whereKey($stale->id)->delete();

    expect(app(RoomEngine::class)->handle($stale, 'ana'))->toBeFalse();
});

it('counts one round for each work in animes and games', function () {
    roomSong(1, ['category' => 'games', 'work' => 'Jogo']);
    roomSong(2, ['category' => 'games', 'work' => 'Jogo']);
    roomSong(3, ['category' => 'games', 'work' => 'Outro']);
    $code = openRoom(['category' => 'games']);

    expect(roomState($code, 'ana')['rounds'])->toBe(2);
});

it('keeps the seat of a lobby player for three minutes of silence', function () {
    roomSong(1);
    $code = openRoom();

    // The host left the page to send the link, and the friend opens it later.
    $this->travel(180)->seconds();
    expect(roomState($code, 'bia')['players'])->toHaveCount(1);

    $this->travel(1)->seconds();
    asPlayer('bia')->getJson("/salas/{$code}/estado");
    asPlayer('bia')->getJson("/salas/{$code}/estado")->assertNotFound();
});

it('explains a refused nickname in Portuguese', function () {
    asPlayer('ana')->postJson('/salas', [
        'nickname' => str_repeat('a', 30), 'visibility' => 'public', 'category' => 'geral', 'rounds' => 5, 'seconds' => 60,
    ])->assertJsonValidationErrors(['nickname' => 'O campo apelido não pode ter mais de 20 caracteres.']);
});

it('offers no more rooms past the last page', function () {
    roomSong(1);
    $code = openRoom();
    $room = Room::where('code', $code)->firstOrFail();

    foreach (range(1, 200) as $i) {
        $copy = $room->replicate()->fill(['code' => sprintf('X%05d', $i)]);
        $copy->save();
        $copy->players()->create(['session_key' => "p{$i}", 'nickname' => 'Teste', 'last_seen_at' => now()]);
    }

    $this->get('/salas?pagina=9')->assertInertia(fn (Assert $page) => $page->where('more', true));
    $this->get('/salas?pagina=10')->assertInertia(fn (Assert $page) => $page->has('rooms', 200)->where('more', false));
});

function roomSettings(array $extra = []): array
{
    return $extra + ['visibility' => 'private', 'category' => 'geral', 'genre' => 'mpb', 'rounds' => 10, 'seconds' => 90];
}

it('lets the host change every option while the room waits, and tells the others', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');
    Event::fake([RoomUpdated::class]);

    asPlayer('ana')->postJson("/salas/{$code}/configurar", roomSettings())->assertOk()
        ->assertJsonPath('visibility', 'private');

    $state = roomState($code, 'bia');
    expect($state['genre']['key'])->toBe('mpb')
        ->and($state['wanted_rounds'])->toBe(10)
        ->and($state['seconds'])->toBe(90);
    Event::assertDispatched(RoomUpdated::class);
});

it('keeps a genre only in the general theme', function () {
    roomSong(1);
    roomSong(2, ['category' => 'animes', 'work' => 'Desenho']);
    $code = openRoom();

    asPlayer('ana')->postJson("/salas/{$code}/configurar", roomSettings(['category' => 'animes']))->assertOk()
        ->assertJsonPath('category', 'animes')->assertJsonPath('genre', null);
});

it('lets only the host change the options', function () {
    roomSong(1);
    $code = openRoom();
    joinRoom($code, 'bia');

    asPlayer('bia')->postJson("/salas/{$code}/configurar", roomSettings())->assertForbidden();
    asPlayer('caio')->postJson("/salas/{$code}/configurar", roomSettings())->assertForbidden();

    expect(roomState($code, 'ana')['visibility'])->toBe('public');
});

it('does not change the options during or right after a match', function () {
    $code = startedRoom();

    asPlayer('ana')->postJson("/salas/{$code}/configurar", roomSettings())->assertUnprocessable();
    Room::where('code', $code)->update(['status' => Room::FINISHED]);
    asPlayer('ana')->postJson("/salas/{$code}/configurar", roomSettings())->assertUnprocessable();

    expect(roomState($code, 'ana')['seconds'])->toBe(60);
});

it('refuses unknown options or a theme without songs when changing them', function () {
    roomSong(1);
    $code = openRoom();

    asPlayer('ana')->postJson("/salas/{$code}/configurar", roomSettings(['rounds' => 7, 'seconds' => 10, 'visibility' => 'x', 'genre' => 'x']))
        ->assertUnprocessable()->assertJsonValidationErrors(['rounds', 'seconds', 'visibility', 'genre']);
    asPlayer('ana')->postJson("/salas/{$code}/configurar", roomSettings(['category' => 'games']))
        ->assertUnprocessable()->assertJsonValidationErrors('category');

    expect(roomState($code, 'ana')['category'])->toBe('geral');
});

it('lists the genre of the room in its settings even with few songs', function () {
    roomSong(1);
    $code = openRoom(['genre' => 'mpb']);

    asPlayer('ana')->get("/salas/{$code}")->assertInertia(fn (Assert $page) => $page->where('genres.0.key', 'mpb'));
});
