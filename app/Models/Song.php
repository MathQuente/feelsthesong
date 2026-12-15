<?php

namespace App\Models;

use App\Support\GenreLabel;
use Illuminate\Database\Eloquent\Builder;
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
    private const EXCLUDED_GENRES = ['Islamic'];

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

    /**
     * Songs the game uses: all information present and genre not excluded. The
     * others stay in the database but are never scheduled or suggested.
     *
     * @param  Builder<Song>  $query
     */
    public function scopePlayable(Builder $query): void
    {
        $query->whereNotNull('artwork_url')
            ->whereNotIn('artwork_url', [''])
            ->where('album', '!=', '')
            ->whereNotIn('genre', ['', ...self::EXCLUDED_GENRES])
            ->where('length', '>', 0)
            // 1900 is the iTunes placeholder for an unknown date.
            ->where('release_date', '>=', '1901-01-01');
    }

    /** True when a "title — artist" guess shares any performer with this song. */
    public function sharesArtistWith(string $guess): bool
    {
        if (! Str::contains($guess, ' — ')) {
            return false;
        }

        $names = fn (string $artists) => array_filter(array_map(
            fn (string $name) => Str::lower(trim($name)),
            preg_split('/\s*(?:&|,|\bfeat\.|\bft\.)\s*/iu', $artists) ?: [],
        ));

        // Guests often appear only in the title: "Song (feat. X)".
        $performers = function (string $title, string $artist) use ($names): array {
            preg_match('/[(\[]\s*(?:feat|ft|part)\b\.?\s*([^)\]]+)/iu', $title, $guests);

            return $names($artist.(isset($guests[1]) ? ' & '.$guests[1] : ''));
        };

        return array_intersect(
            $performers(Str::beforeLast($guess, ' — '), Str::afterLast($guess, ' — ')),
            $performers($this->title, $this->artist),
        ) !== [];
    }

    /** iTunes uses 1900 when it does not know the date. */
    public function releaseYear(): ?int
    {
        return $this->release_date->year > 1900 ? $this->release_date->year : null;
    }

    /** The album name without guest artists or release labels ("- EP", "(Deluxe Edition)"). */
    public function albumName(): string
    {
        $noise = [
            '/\s*[(\[]\s*(feat|ft|with|part|participação)\b[^)\]]*[)\]]/iu',
            '/\s+(feat|ft)\.\s.*?(?=\s+-\s+|$)/iu',
            '/\s*[(\[][^)\]]*\b(deluxe|edition|edição|remaster(ed|izado)?|version|versão|single|EP)\b[^)\]]*[)\]]/iu',
            '/\s+-\s+(single|EP)\s*$/iu',
        ];

        return trim((string) preg_replace($noise, '', $this->album));
    }

    /** @return list<array{label: string, value: string}> */
    public function hints(): array
    {
        return [
            ['label' => 'Gênero', 'value' => GenreLabel::for($this->genre)],
            ['label' => 'Ano', 'value' => (string) ($this->releaseYear() ?? 'Não informado')],
            ['label' => 'Álbum', 'value' => $this->albumName()],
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
