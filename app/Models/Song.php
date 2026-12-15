<?php

namespace App\Models;

use App\Support\GenreLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property string|null $anime
 * @property string|null $franchise
 * @property list<string>|null $anime_aliases
 * @property int|null $anime_year
 * @property string|null $anime_genre
 * @property string|null $anime_status
 * @property string|null $anime_episodes
 * @property string|null $anime_opening
 */
class Song extends Model
{
    private const EXCLUDED_GENRES = ['Islamic'];

    protected function casts(): array
    {
        return [
            'release_date' => 'date',
            'anime_aliases' => 'json:unicode',
        ];
    }

    protected $fillable = [
        'itunes_id', 'title', 'artist', 'album',
        'length', 'release_date', 'genre', 'preview_url', 'artwork_url',
        'anime', 'franchise', 'anime_aliases', 'anime_year', 'anime_genre', 'anime_status', 'anime_episodes', 'anime_opening',
    ];

    public static function largeArtwork(string $url): string
    {
        return str_replace('100x100', '300x300', $url);
    }

    /**
     * Accepts "title" or "title — artist"; titles may contain the separator too.
     * Anime songs also accept the anime, alone or as "anime: opening".
     */
    public function isNamedBy(string $guess): bool
    {
        $guess = Str::lower(trim($guess));
        $title = Str::lower(trim($this->title));

        // Names may contain ":" (Re:Zero), so compare prefixes instead of splitting.
        return $this->isFromAnime($guess)
            || $guess === $title
            || (Str::contains($guess, ' — ') && Str::beforeLast($guess, ' — ') === $title);
    }

    public function isFromAnime(string $guess): bool
    {
        $guess = Str::lower(trim($guess));

        foreach ($this->animeNames() as $name) {
            $name = Str::lower($name);

            if ($guess === $name || Str::startsWith($guess, "{$name}: ")) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function animeNames(): array
    {
        return $this->anime ? [$this->anime, ...($this->anime_aliases ?? [])] : [];
    }

    /**
     * The other series of this song's franchise.
     *
     * @return Collection<int, Song>
     */
    public function franchiseSiblings(): Collection
    {
        return $this->franchise === null
            ? new Collection
            : self::where('franchise', $this->franchise)->where('anime', '!=', $this->anime)->get();
    }

    /**
     * Songs the game uses: all information present and genre not excluded. The
     * others stay in the database but are never scheduled or suggested.
     *
     * @param  Builder<Song>  $query
     */
    public function scopePlayable(Builder $query, string $category = DailyChallenge::GENERAL): void
    {
        if ($category === DailyChallenge::ANIMES) {
            $query->whereNotNull('anime');
        } else {
            $query->whereNull('anime');
        }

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
        if ($this->anime) {
            return [
                ['label' => 'Ano do anime', 'value' => (string) $this->anime_year],
                ['label' => 'Gênero', 'value' => (string) $this->anime_genre],
                ['label' => 'Status', 'value' => (string) $this->anime_status],
                ['label' => 'Episódios', 'value' => (string) $this->anime_episodes],
                ['label' => 'Artista', 'value' => $this->artist],
            ];
        }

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
