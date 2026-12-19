<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $number
 * @property int $song_id
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $ended_at
 * @property-read Song $song
 */
class RoomRound extends Model
{
    /** How long the answer stays on screen. */
    public const REVEAL = 10;

    protected $fillable = [
        'room_id', 'number', 'song_id', 'starts_at', 'ends_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Song, $this> */
    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }

    /** @return HasMany<RoomAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(RoomAnswer::class);
    }
}
