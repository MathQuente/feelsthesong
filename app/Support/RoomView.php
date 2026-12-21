<?php

namespace App\Support;

use App\Models\Room;
use App\Models\RoomAnswer;
use App\Models\RoomPlayer;
use App\Models\RoomRound;
use Illuminate\Support\Facades\Cache;

/**
 * What one player may see of a room. Every field is picked by hand: a song id or a
 * whole model would give the answer away, since the search lists ids next to titles.
 */
class RoomView
{
    public function __construct(private readonly RoomEngine $engine) {}

    /** @return array<string, mixed> */
    public function for(Room $room, ?RoomPlayer $me): array
    {
        $seated = $room->seated()->get();
        $member = $me?->isSeated() ? $me : null;
        $round = $room->status === Room::PLAYING ? $room->currentRound() : null;
        $answers = $round ? $round->answers()->get()->keyBy('room_player_id') : collect();
        $revealed = $round && $round->ended_at !== null;

        return [
            'server_now' => now()->getTimestampMs(),
            'code' => $room->code,
            'name' => self::name($room, $seated->firstWhere('id', $room->host_player_id)),
            'visibility' => $room->visibility,
            'category' => $room->category,
            'genre' => $room->genre ? ['key' => $room->genre, 'label' => GenreGroups::ALL[$room->genre]['label']] : null,
            'seconds' => $room->round_seconds,
            'status' => $room->status,
            'round' => $room->current_round,
            'rounds' => $room->status === Room::WAITING
                ? min($room->rounds, $this->engine->poolSize($room->category, $room->genre))
                : $room->roomRounds()->count(),
            'wanted_rounds' => $room->rounds,
            'removed' => $me?->kicked_at !== null,
            'me' => $member ? [
                'id' => $member->id,
                'nickname' => $member->nickname,
                'score' => $member->score,
                'host' => $member->id === $room->host_player_id,
                'playing' => ! $round || $member->joined_round <= $round->number,
            ] : null,
            'players' => $seated->map(function (RoomPlayer $player) use ($room, $round, $answers, $revealed) {
                $plays = $round && $player->joined_round <= $round->number;
                $answer = $answers->get($player->id);

                return [
                    'id' => $player->id,
                    'nickname' => $player->nickname,
                    'score' => $player->score,
                    'host' => $player->id === $room->host_player_id,
                    'online' => $player->isOnline(),
                    'progress' => $plays ? [
                        'attempts' => count($answer->guesses ?? []),
                        'status' => $answer->status ?? 'playing',
                    ] : null,
                    'gained' => $plays && $revealed ? ($answer->points ?? 0) : null,
                ];
            })->all(),
            'current' => $round && $member ? $this->current($round, $member, $answers->get($member->id)) : null,
        ];
    }

    public static function name(Room $room, ?RoomPlayer $host): string
    {
        return 'Sala de '.($host->nickname ?? $room->code);
    }

    /** @return array<string, mixed> */
    private function current(RoomRound $round, RoomPlayer $me, ?RoomAnswer $answer): array
    {
        $revealed = $round->ended_at !== null;
        $plays = $me->joined_round <= $round->number;
        $guesses = $answer->guesses ?? [];
        // Every poll asks again, and judging a miss reads the whole catalogue of a mode.
        $result = $plays ? Cache::remember(
            "room-judge:{$round->song_id}:".md5((string) json_encode($guesses)),
            now()->addMinutes(5),
            fn () => RoundJudge::judge($round->song, $guesses),
        ) : null;

        return [
            'number' => $round->number,
            'phase' => $revealed ? 'reveal' : 'guessing',
            'ends_at' => $round->ends_at?->getTimestampMs(),
            'next_at' => $round->ended_at?->addSeconds(RoomRound::REVEAL)->getTimestampMs(),
            'preview_url' => $plays || $revealed ? $round->song->preview_url : null,
            'preview_start' => $round->song->previewStart(),
            'me' => $result ? [
                'guesses' => $guesses,
                'status' => $result['status'],
                'attempts' => $result['attempts'],
                'near' => $result['near'],
                'hints' => $result['hints'],
                'points' => $answer->points ?? 0,
            ] : null,
            // Only when the round is over for everyone, never just for who finished.
            'song' => $revealed ? RoundJudge::reveal($round->song) : null,
        ];
    }
}
