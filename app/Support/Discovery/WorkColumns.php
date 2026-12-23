<?php

namespace App\Support\Discovery;

use App\Models\Song;
use Illuminate\Support\Arr;

/** What every song of one anime or game shares, copied from one already in the catalogue. */
class WorkColumns
{
    /** @return array<string, mixed> */
    public static function of(Song $song): array
    {
        return [
            'work' => $song->work,
            'franchise' => $song->franchise,
            'work_aliases' => $song->work_aliases,
            'work_year' => $song->work_year,
            'work_genre' => $song->work_genre,
            'details' => Arr::except($song->details ?? [], ['opening']),
        ];
    }
}
