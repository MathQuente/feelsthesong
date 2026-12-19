<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $visibility
 * @property string $category
 * @property string|null $genre
 * @property int $rounds
 * @property int $round_seconds
 * @property string $status
 * @property int|null $host_player_id
 * @property int $current_round
 */
class Room extends Model
{
    public const WAITING = 'waiting';

    public const PLAYING = 'playing';

    public const FINISHED = 'finished';

    public const SEATS = 8;

    protected $attributes = [
        'status' => self::WAITING,
        'current_round' => 0,
    ];

    protected $fillable = [
        'code', 'visibility', 'category', 'genre', 'rounds', 'round_seconds', 'status', 'host_player_id', 'current_round',
    ];

    /** @return HasMany<RoomPlayer, $this> */
    public function players(): HasMany
    {
        return $this->hasMany(RoomPlayer::class);
    }

    /**
     * Who holds a seat: neither gone nor removed.
     *
     * @return HasMany<RoomPlayer, $this>
     */
    public function seated(): HasMany
    {
        return $this->players()->whereNull('left_at')->whereNull('kicked_at')->orderBy('id');
    }

    /** @return HasMany<RoomRound, $this> */
    public function roomRounds(): HasMany
    {
        return $this->hasMany(RoomRound::class);
    }

    public function currentRound(): ?RoomRound
    {
        return $this->roomRounds()->where('number', $this->current_round)->first();
    }
}
