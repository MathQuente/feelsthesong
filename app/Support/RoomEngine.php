<?php

namespace App\Support;

use App\Events\RoomUpdated;
use App\Models\DailyChallenge;
use App\Models\Room;
use App\Models\RoomAnswer;
use App\Models\RoomPlayer;
use App\Models\RoomRound;
use App\Models\Song;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The rules of a room. The server owns the clock and there is no worker: every
 * request of a room first moves it forward to where it should be by now.
 */
class RoomEngine
{
    /** A player away from the lobby this long loses the seat, and may join again. */
    private const LOBBY_PATIENCE = 180;

    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @param array{visibility: string, category: string, genre: string|null, rounds: int, seconds: int} $options */
    public function create(array $options, string $key, string $nickname): Room
    {
        // Rooms nobody came back to.
        Room::whereDoesntHave('players', fn ($players) => $players->where('last_seen_at', '>=', now()->subDay()))->delete();

        $this->requireSongs($options);

        return DB::transaction(function () use ($options, $key, $nickname) {
            $room = Room::create(['code' => $this->newCode()] + $this->columns($options));
            $host = $room->players()->create(['session_key' => $key, 'nickname' => $nickname, 'last_seen_at' => now()]);
            $room->update(['host_player_id' => $host->id]);

            return $room;
        });
    }

    /**
     * Moves the room to the present, applies what the player asked and tells the others.
     *
     * @param  (Closure(Room, ?RoomPlayer): mixed)|null  $action
     * @return bool Whether the room is still open.
     */
    public function handle(Room $room, ?string $key, ?Closure $action = null): bool
    {
        $code = $room->code;
        $changed = false;
        $open = true;

        try {
            Cache::lock("room:{$room->id}", 10)->block(5, function () use ($room, $key, $action, &$changed, &$open) {
                // Apart from the action: a refused one must not undo the clock.
                $changed = DB::transaction(function () use ($room, $key, &$open) {
                    // The last player may have left while this request waited for the lock.
                    if (! Room::whereKey($room->id)->exists()) {
                        $open = false;

                        return false;
                    }

                    $room->refresh();
                    $this->player($room, $key)?->update(['last_seen_at' => now()]);

                    return $this->advance($room);
                });

                $open = $open && Room::whereKey($room->id)->exists();

                if ($action && $open) {
                    DB::transaction(function () use ($room, $key, $action) {
                        $action($room, $this->player($room, $key));
                        $this->advance($room);
                    });
                    $changed = true;
                    $open = Room::whereKey($room->id)->exists();
                }
            });
        } finally {
            if ($changed) {
                // After the lock, so whoever hears it reads the new state.
                rescue(fn () => RoomUpdated::dispatch($code));
            }
        }

        return $open;
    }

    public function player(Room $room, ?string $key): ?RoomPlayer
    {
        return $key === null ? null : $room->players()->where('session_key', $key)->first();
    }

    /** Takes a seat, comes back to it, or changes the nickname of who already has one. */
    public function join(Room $room, ?RoomPlayer $me, string $key, string $nickname): void
    {
        abort_if($me?->kicked_at !== null, 403, 'O dono removeu você desta sala.');

        $others = $room->seated()->where('session_key', '!=', $key)->get();

        if (! $me?->isSeated() && $others->count() >= Room::SEATS) {
            throw ValidationException::withMessages(['room' => 'Essa sala já tem '.Room::SEATS.' jogadores.']);
        }

        if ($others->contains(fn (RoomPlayer $other) => mb_strtolower($other->nickname) === mb_strtolower($nickname))) {
            throw ValidationException::withMessages(['nickname' => 'Já tem alguém com esse apelido na sala.']);
        }

        if ($me) {
            $me->update(['nickname' => $nickname, 'left_at' => null, 'last_seen_at' => now()]);

            return;
        }

        $room->players()->create([
            'session_key' => $key,
            'nickname' => $nickname,
            // A round already running is not joined halfway.
            'joined_round' => $room->status === Room::PLAYING ? $room->current_round + 1 : 1,
            'last_seen_at' => now(),
        ]);
    }

    public function start(Room $room, ?RoomPlayer $me): void
    {
        $this->requireHost($room, $me);
        $this->require($room->status === Room::WAITING, 'A partida já começou.');

        $online = $room->seated()->get()->filter->isOnline();
        $this->require($online->count() >= 2, 'Precisa de pelo menos 2 jogadores.');

        $songs = $this->pool($room->category, $room->genre)->shuffle()->take($room->rounds)->values();
        $this->require($songs->isNotEmpty(), 'Ainda não há músicas neste tema.');

        foreach ($songs as $index => $song) {
            $room->roomRounds()->create(['number' => $index + 1, 'song_id' => $song->id]);
        }

        $room->players()->update(['joined_round' => 1]);
        $room->update(['status' => Room::PLAYING]);
        $this->openRound($room, 1);
    }

    /** @param array{visibility: string, category: string, genre: string|null, rounds: int, seconds: int} $options */
    public function configure(Room $room, ?RoomPlayer $me, array $options): void
    {
        $this->requireHost($room, $me);
        $this->require($room->status === Room::WAITING, 'Só dá para mudar a sala antes da partida.');
        $this->requireSongs($options);

        $room->update($this->columns($options));
    }

    /**
     * @param  array{visibility: string, category: string, genre: string|null, rounds: int, seconds: int}  $options
     * @return array<string, mixed>
     */
    private function columns(array $options): array
    {
        return [
            'visibility' => $options['visibility'],
            'category' => $options['category'],
            'genre' => $options['genre'],
            'rounds' => $options['rounds'],
            'round_seconds' => $options['seconds'],
        ];
    }

    /** @param array{category: string, genre: string|null} $options */
    private function requireSongs(array $options): void
    {
        if ($this->poolSize($options['category'], $options['genre']) === 0) {
            throw ValidationException::withMessages(['category' => 'Ainda não há músicas neste tema.']);
        }
    }

    /** A null guess is a skip. */
    public function guess(Room $room, ?RoomPlayer $me, int $number, ?string $guess): void
    {
        abort_unless((bool) $me?->isSeated(), 403);

        $round = $room->currentRound();
        $this->require(
            $room->status === Room::PLAYING && $round && $round->number === $number && $round->ended_at === null,
            'Essa rodada já acabou.',
        );
        $this->require($me->joined_round <= $number, 'Você joga a partir da próxima rodada.');

        $answer = RoomAnswer::firstOrNew(['room_round_id' => $round->id, 'room_player_id' => $me->id]);
        $this->require($answer->status === 'playing', 'Você já terminou esta rodada.');

        $guesses = [...$answer->guesses, $guess];
        $result = RoundJudge::judge($round->song, $guesses);
        $points = $result['status'] === 'won'
            ? RoomScore::points($result['attempts'], (int) now()->diffInSeconds($round->ends_at), $room->round_seconds)
            : 0;

        $answer->fill(['guesses' => $guesses, 'status' => $result['status'], 'points' => $points])->save();
        $me->increment('score', $points);
    }

    public function leave(Room $room, ?RoomPlayer $me): void
    {
        $me?->update(['left_at' => now()]);
    }

    public function kick(Room $room, ?RoomPlayer $me, int $playerId): void
    {
        $this->requireHost($room, $me);
        $this->require($room->status === Room::WAITING && $playerId !== $me?->id, 'Não dá para remover agora.');

        if ($room->players()->whereKey($playerId)->update(['kicked_at' => now()]) > 0) {
            Log::info('room.player_removed', ['room' => $room->code, 'by' => $me?->id, 'player' => $playerId]);
        }
    }

    public function rematch(Room $room, ?RoomPlayer $me): void
    {
        $this->requireHost($room, $me);
        $this->require($room->status === Room::FINISHED, 'A partida ainda não acabou.');

        $room->roomRounds()->delete();
        $room->players()->update(['score' => 0, 'joined_round' => 1]);
        $room->update(['status' => Room::WAITING, 'current_round' => 0]);
    }

    /** How many rounds the theme has songs for, without loading them. */
    public function poolSize(string $category, ?string $genre): int
    {
        $songs = $this->drawable($category, $genre);

        return $category === DailyChallenge::GENERAL ? $songs->count() : $songs->distinct()->count('work');
    }

    /**
     * The songs a room may draw: in animes and games, one for each work.
     *
     * @return Collection<int, Song>
     */
    public function pool(string $category, ?string $genre): Collection
    {
        $songs = $this->drawable($category, $genre)->get(['id', 'work'])->toBase();

        return $category === DailyChallenge::GENERAL ? $songs : $songs->shuffle()->unique('work')->values();
    }

    /** @return Builder<Song> */
    private function drawable(string $category, ?string $genre): Builder
    {
        return Song::playable($category)->inGroup($genre)
            ->when($category !== DailyChallenge::GENERAL, fn (Builder $songs) => $songs->whereNotNull('work'));
    }

    /** @return bool Whether the others need to hear about it. */
    private function advance(Room $room): bool
    {
        $changed = false;

        if ($room->status === Room::WAITING) {
            $changed = $room->seated()->where('last_seen_at', '<', now()->subSeconds(self::LOBBY_PATIENCE))
                ->update(['left_at' => now()]) > 0;
        }

        $seated = $room->seated()->get();

        if ($seated->isEmpty()) {
            $room->delete();

            return true;
        }

        $changed = $this->passHost($room, $seated) || $changed;

        $round = $room->status === Room::PLAYING ? $room->currentRound() : null;

        if (! $round) {
            return $changed;
        }

        if ($round->ended_at === null) {
            return $this->closeRound($round, $seated) || $changed;
        }

        if (now()->lt($round->ended_at->addSeconds(RoomRound::REVEAL))) {
            return $changed;
        }

        if ($round->number >= $room->roomRounds()->count()) {
            $room->update(['status' => Room::FINISHED]);
        } else {
            $this->openRound($room, $round->number + 1);
        }

        return true;
    }

    /** @param \Illuminate\Database\Eloquent\Collection<int, RoomPlayer> $seated */
    private function passHost(Room $room, $seated): bool
    {
        $host = $seated->firstWhere('id', $room->host_player_id);

        if ($host?->isOnline()) {
            return false;
        }

        // The oldest one connected; with nobody connected, an away host keeps the room.
        $next = $seated->first(fn (RoomPlayer $player) => $player->isOnline()) ?? $host ?? $seated->first();

        if ($next?->id === $room->host_player_id) {
            return false;
        }

        $room->update(['host_player_id' => $next?->id]);

        return true;
    }

    /** @param \Illuminate\Database\Eloquent\Collection<int, RoomPlayer> $seated */
    private function closeRound(RoomRound $round, $seated): bool
    {
        if (now()->gte($round->ends_at)) {
            $round->update(['ended_at' => $round->ends_at]);

            return true;
        }

        $finished = $round->answers()->where('status', '!=', 'playing')->pluck('room_player_id');
        $waited = $seated->where('joined_round', '<=', $round->number);

        if ($waited->pluck('id')->diff($finished)->isNotEmpty()) {
            return false;
        }

        $round->update(['ended_at' => now()]);

        return true;
    }

    private function openRound(Room $room, int $number): void
    {
        $room->roomRounds()->where('number', $number)->update([
            'starts_at' => now(),
            'ends_at' => now()->addSeconds($room->round_seconds),
        ]);
        $room->update(['current_round' => $number]);
    }

    private function requireHost(Room $room, ?RoomPlayer $me): void
    {
        abort_unless($me?->isSeated() && $me->id === $room->host_player_id, 403, 'Só o dono da sala pode fazer isso.');
    }

    /** @phpstan-assert true $condition */
    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['room' => $message]);
        }
    }

    private function newCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Room::where('code', $code)->exists());

        return $code;
    }
}
