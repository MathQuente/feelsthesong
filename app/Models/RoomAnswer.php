<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $room_player_id
 * @property list<string|null> $guesses
 * @property string $status
 * @property int $points
 */
class RoomAnswer extends Model
{
    protected $attributes = [
        'guesses' => '[]',
        'status' => 'playing',
        'points' => 0,
    ];

    protected $fillable = [
        'room_round_id', 'room_player_id', 'guesses', 'status', 'points',
    ];

    protected function casts(): array
    {
        return ['guesses' => 'array'];
    }
}
