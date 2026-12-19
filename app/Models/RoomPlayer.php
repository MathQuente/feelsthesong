<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $room_id
 * @property string $session_key
 * @property string $nickname
 * @property int $score
 * @property int $joined_round
 * @property Carbon|null $left_at
 * @property Carbon|null $kicked_at
 * @property Carbon $last_seen_at
 */
class RoomPlayer extends Model
{
    /** Seconds without a request before a player counts as disconnected. */
    public const ONLINE = 30;

    protected $attributes = [
        'score' => 0,
        'joined_round' => 1,
    ];

    protected $fillable = [
        'room_id', 'session_key', 'nickname', 'score', 'joined_round', 'left_at', 'kicked_at', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'left_at' => 'datetime',
            'kicked_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at->gte(now()->subSeconds(self::ONLINE));
    }

    public function isSeated(): bool
    {
        return $this->left_at === null && $this->kicked_at === null;
    }
}
