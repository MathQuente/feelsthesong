<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $itunes_id
 * @property string $title
 * @property string $artist
 * @property string $album
 * @property string $genre
 * @property int $length
 * @property Carbon $release_date
 * @property string $preview_url
 * @property string|null $artwork_url
 */
class Song extends Model
{
    protected function casts(): array
    {
        return [
            'release_date' => 'date',
        ];
    }

    protected $fillable = [
        'itunes_id', 'title', 'artist', 'album',
        'length', 'release_date', 'genre', 'preview_url', 'artwork_url',
    ];

    public static function largeArtwork(string $url): string
    {
        return str_replace('100x100', '300x300', $url);
    }

    /** Accepts "title" or "title — artist"; titles may contain the separator too. */
    public function isNamedBy(string $guess): bool
    {
        $guess = Str::lower(trim($guess));
        $title = Str::lower(trim($this->title));

        return $guess === $title
            || (Str::contains($guess, ' — ') && Str::beforeLast($guess, ' — ') === $title);
    }

    /** A title track would give the answer away through the album name; singles are shown. */
    private function albumHint(): string
    {
        // Guest artists in the album name would give away who sings.
        $album = trim(preg_replace('/\s*[(\[]\s*(feat|ft|with|part|participação)\b[^)\]]*[)\]]|\s+(feat|ft)\.\s.*?(?=\s+-\s+|$)/iu', '', $this->album));

        if (Str::endsWith($album, ' - Single')) {
            return $album;
        }

        $plain = fn (string $text) => Str::lower(Str::ascii($text));
        // "Song (feat. X)" and "Song - Remastered" are still "Song".
        $title = trim((preg_split('/\s*[(\[]|\s+-\s+/', $plain($this->title)) ?: [''])[0]);
        $leaks = $title !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($title, '/').'(?![a-z0-9])/', $plain($album));

        return $leaks ? 'Tem o nome da música' : $album;
    }

    /** @return list<array{label: string, value: string}> */
    public function hints(): array
    {
        return [
            ['label' => 'Gênero', 'value' => $this->genre],
            ['label' => 'Ano', 'value' => (string) $this->release_date->year],
            ['label' => 'Álbum', 'value' => $this->albumHint()],
            ['label' => 'Duração', 'value' => sprintf('%d:%02d', intdiv($this->length, 60), $this->length % 60)],
            ['label' => 'Artista', 'value' => $this->artist],
        ];
    }

    /** @return HasMany<DailyChallenge, $this> */
    public function dailyChallenges(): HasMany
    {
        return $this->hasMany(DailyChallenge::class);
    }
}
