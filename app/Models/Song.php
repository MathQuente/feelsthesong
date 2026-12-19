<?php

namespace App\Models;

use App\Support\GenreGroups;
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
 * @property string $category
 * @property bool $active
 * @property string|null $work the anime or game the song belongs to
 * @property string|null $franchise
 * @property list<string>|null $work_aliases
 * @property int|null $work_year
 * @property string|null $work_genre
 * @property array<string, string|null>|null $details
 */
class Song extends Model
{
    protected $attributes = [
        'category' => DailyChallenge::GENERAL,
        'active' => true,
    ];

    protected static function booted(): void
    {
        // Taking a song out frees the days still to come; the ones on air stay as players saw them.
        static::updated(function (Song $song) {
            if ($song->wasChanged('active') && ! $song->active) {
                $song->dailyChallenges()->upcoming()->delete();
            }
        });
    }

    private const EXCLUDED_GENRES = ['Islamic'];

    protected function casts(): array
    {
        return [
            'release_date' => 'date',
            'work_aliases' => 'json:unicode',
            'details' => 'json:unicode',
            'active' => 'boolean',
        ];
    }

    protected $fillable = [
        'itunes_id', 'title', 'artist', 'album',
        'length', 'release_date', 'genre', 'preview_url', 'artwork_url',
        'category', 'active', 'work', 'franchise', 'work_aliases', 'work_year', 'work_genre', 'details',
    ];

    public static function largeArtwork(string $url): string
    {
        return str_replace('100x100', '300x300', $url);
    }

    /**
     * Accepts "title" or "title — artist"; titles may contain the separator too.
     * Songs from an anime or game also accept its name, alone or as "name: title".
     */
    public function isNamedBy(string $guess): bool
    {
        $guess = Str::lower(trim($guess));
        $title = Str::lower(trim($this->title));

        // Names may contain ":" (Re:Zero), so compare prefixes instead of splitting.
        return $this->isFromWork($guess)
            || $guess === $title
            || (Str::contains($guess, ' — ') && Str::beforeLast($guess, ' — ') === $title);
    }

    /** Whether the game would use this song, or it is missing information. */
    public function isPlayable(): bool
    {
        return self::playable($this->category)->whereKey($this->getKey())->exists();
    }

    public function isFromWork(string $guess): bool
    {
        $guess = Str::lower(trim($guess));

        foreach ($this->workNames() as $name) {
            $name = Str::lower($name);

            if ($guess === $name || Str::startsWith($guess, "{$name}: ")) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function workNames(): array
    {
        return $this->work ? [$this->work, ...($this->work_aliases ?? [])] : [];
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
            : self::where('category', $this->category)->where('franchise', $this->franchise)->where('work', '!=', $this->work)->get();
    }

    /**
     * Narrows to a genre group, or to nothing at all when there is none. The draw and the
     * search both use it, so the answer of a round is always among the suggestions.
     *
     * @param  Builder<Song>  $query
     */
    public function scopeInGroup(Builder $query, ?string $group): void
    {
        if ($group !== null) {
            $query->whereIn('genre', GenreGroups::ALL[$group]['genres']);
        }
    }

    /**
     * Songs the game uses: all information present and genre not excluded. The
     * others stay in the database but are never scheduled or suggested.
     *
     * @param  Builder<Song>  $query
     */
    public function scopeComplete(Builder $query, string $category = DailyChallenge::GENERAL): void
    {
        $query->where('category', $category);

        $query->whereNotNull('artwork_url')
            ->whereNotIn('artwork_url', [''])
            ->where('album', '!=', '')
            ->whereNotIn('genre', ['', ...self::EXCLUDED_GENRES])
            ->where('length', '>', 0)
            // 1900 is the iTunes placeholder for an unknown date.
            ->where('release_date', '>=', '1901-01-01');
    }

    /**
     * Songs the game schedules: complete and not deactivated.
     *
     * @param  Builder<Song>  $query
     */
    public function scopePlayable(Builder $query, string $category = DailyChallenge::GENERAL): void
    {
        $query->complete($category)->where('active', true);
    }

    /**
     * Songs the search suggests: the playable ones, plus deactivated ones that were the answer of a
     * released day, since that day can still be played.
     *
     * @param  Builder<Song>  $query
     */
    public function scopeGuessable(Builder $query, string $category = DailyChallenge::GENERAL): void
    {
        $query->complete($category)->where(fn (Builder $songs) => $songs
            ->where('active', true)
            ->orWhereHas('dailyChallenges', fn (Builder $days) => $days->scopes(['released'])));
    }

    /** Instrumental, karaoke, sped up or remixed takes are not the song people know. */
    public static function isAlternateVersion(string $title): bool
    {
        return (bool) preg_match('/\b(instrumental|karaoke|remix(?:ed)?|rmx|sped[\s-]?up|slowed)\b/iu', $title);
    }

    /** True when a "title — artist" guess shares any performer with this song. */
    public function sharesArtistWith(string $guess): bool
    {
        if (! Str::contains($guess, ' — ')) {
            return false;
        }

        $names = fn (string $artists) => array_filter(array_map(
            // "Os Barões da Pisadinha" and "Barões da Pisadinha" are the same act.
            fn (string $name) => preg_replace('/^(?:the|os|as|o|a|los|las|el|la)\s+/', '', Str::lower(Str::ascii(trim($name)))),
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
        if ($this->category === DailyChallenge::ANIMES) {
            return [
                ['label' => 'Ano do anime', 'value' => (string) $this->work_year],
                ['label' => 'Gênero', 'value' => (string) $this->work_genre],
                ['label' => 'Status', 'value' => (string) ($this->details['status'] ?? '')],
                ['label' => 'Episódios', 'value' => (string) ($this->details['episodes'] ?? '')],
                ['label' => 'Artista', 'value' => $this->artist],
            ];
        }

        if ($this->category === DailyChallenge::GAMES) {
            return [
                ['label' => 'Ano', 'value' => (string) $this->work_year],
                ['label' => 'Gênero', 'value' => (string) $this->work_genre],
                ['label' => 'Plataformas', 'value' => (string) ($this->details['platforms'] ?? '')],
                ['label' => 'Desenvolvedora', 'value' => (string) ($this->details['developer'] ?? '')],
                ['label' => 'Compositor', 'value' => $this->artist],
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
