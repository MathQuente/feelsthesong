<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Http\Request;

/** The genres a player can pick in the general mode, each joining several iTunes names. */
class GenreGroups
{
    /** With fewer songs a genre repeats too soon to be offered. */
    public const MINIMUM = 20;

    public const ALL = [
        'pop' => ['label' => 'Pop', 'genres' => ['Pop']],
        'rock' => ['label' => 'Rock', 'genres' => ['Rock', 'Hard Rock', 'Metal', 'Alternative', 'Punk', 'Pop/Rock', 'Rock y Alternativo']],
        'rap' => ['label' => 'Rap', 'genres' => ['Hip-Hop/Rap', 'Rap', 'Hip-Hop', 'Latin Rap', 'UK Hip-Hop', 'Korean Hip-Hop']],
        'sertanejo' => ['label' => 'Sertanejo', 'genres' => ['Sertanejo']],
        'kpop' => ['label' => 'K-Pop', 'genres' => ['K-Pop']],
        'mpb' => ['label' => 'MPB', 'genres' => ['MPB', 'Bossa Nova']],
        'forro' => ['label' => 'Forró', 'genres' => ['Forró']],
        'brega' => ['label' => 'Brega', 'genres' => ['Brega']],
        'pagode' => ['label' => 'Pagode e Samba', 'genres' => ['Pagode', 'Samba']],
        'funk' => ['label' => 'Funk', 'genres' => ['Funk', 'Baile Funk']],
        'latina' => ['label' => 'Latina', 'genres' => ['Urbano latino', 'Latin', 'Pop Latino', 'Música tropical', 'Música Mexicana', 'Contemporary Latin', 'Latin Jazz']],
        'gospel' => ['label' => 'Gospel', 'genres' => ['Christian', 'Gospel', 'Praise & Worship']],
        'eletronica' => ['label' => 'Eletrônica', 'genres' => ['Dance', 'Electronic', 'House', 'Electronica', 'Eletrônica', 'Dubstep', 'Trance', 'Techno', 'Downtempo']],
        'rnb' => ['label' => 'R&B', 'genres' => ['R&B/Soul', 'Soul', 'Neo-Soul', 'Contemporary R&B']],
    ];

    /** The genre asked for, or null for all songs: only the general mode has genres. */
    public static function from(Request $request, string $category): ?string
    {
        $key = $request->query('genero');

        return $category === DailyChallenge::GENERAL && is_string($key) && isset(self::ALL[$key]) ? $key : null;
    }

    /**
     * The genres with enough songs, plus the chosen one so the page can always show it.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function options(?string $chosen): array
    {
        $counts = Song::playable()->toBase()->selectRaw('genre, count(*) as total')->groupBy('genre')->pluck('total', 'genre');
        $options = [];

        foreach (self::ALL as $key => $group) {
            if ($key === $chosen || $counts->only($group['genres'])->sum() >= self::MINIMUM) {
                $options[] = ['key' => $key, 'label' => $group['label']];
            }
        }

        return $options;
    }
}
