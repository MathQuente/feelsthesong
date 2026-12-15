<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyChallenge extends Model
{
    protected $fillable = [
        'song_id', 'date',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function isReleased(): bool
    {
        return $this->date->lte(today());
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }
}
