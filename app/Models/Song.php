<?php

namespace App\Models;

use App\Support\GenreGroups;
use App\Support\GenreLabel;
use App\Support\NameMask;
use App\Support\PlainText;
use App\Support\ScheduleGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Pdo\Sqlite;

/**
 * @property Carbon|null $auto_added_at
 * @property int $id
 * @property int|null $itunes_id
 * @property string|null $next_day loaded by the panel table: the first day from today on
 * @property string|null $last_day loaded by the panel table: the latest day already past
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

    /** Where an uploaded clip and cover are served from, followed by their token. */
    public const AUDIO_PATH = '/audio/';

    public const COVER_PATH = '/capa/';

    public const DEFAULT_COVER = '/brand/capa.svg';

    public function hasUploadedAudio(): bool
    {
        return str_starts_with($this->preview_url, self::AUDIO_PATH);
    }

    /** @return HasOne<SongMedia, $this> */
    public function media(): HasOne
    {
        return $this->hasOne(SongMedia::class);
    }

    protected static function booted(): void
    {
        // A clip or cover the song stopped using is not kept, nor served.
        static::updated(function (Song $song) {
            $unused = [];

            if ($song->wasChanged('preview_url') && ! $song->hasUploadedAudio()) {
                $unused += ['audio' => null, 'audio_token' => null];
            }

            if ($song->wasChanged('artwork_url') && ! str_starts_with((string) $song->artwork_url, self::COVER_PATH)) {
                $unused += ['cover' => null, 'cover_token' => null];
            }

            if ($unused !== []) {
                $song->media()->update($unused);
                $song->media()->whereNull('audio')->whereNull('cover')->delete();
            }
        });

        // Taking a song out hands its days still to come to another song, or frees them when none is
        // left; the ones on air stay as players saw them.
        static::updated(function (Song $song) {
            if (! $song->wasChanged('active') || $song->active) {
                return;
            }

            foreach ($song->dailyChallenges()->upcoming()->get() as $day) {
                $replacement = ScheduleGenerator::replacementFor($day);

                $replacement ? $day->update(['song_id' => $replacement->id]) : $day->delete();
            }
        });
    }

    public const EXCLUDED_GENRES = ['Islamic'];

    /** Other names an artist puts on records; a trailing "*" also hides the word containing it. */
    private const ARTIST_ALIASES = [
        'Eminem' => ['Marshall Mathers', 'Marshall'],
        'Lil Wayne' => ['Carter'],
        'Feid' => ['Ferxxo*'],
        'Beyoncé' => ['Sasha Fierce'],
    ];

    private const WORK_ALIASES = ['League of Legends' => ['Arcane']];

    protected function casts(): array
    {
        return [
            'auto_added_at' => 'datetime',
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

    /** Names are stored in plain form, however the store wrote them. */
    public function setAttribute($key, $value)
    {
        if (in_array($key, ['title', 'artist', 'album', 'work', 'franchise'], true) && is_string($value)) {
            $value = PlainText::clean($value);
        }

        if ($key === 'work_aliases' && is_array($value)) {
            $value = array_map(fn ($alias) => is_string($alias) ? PlainText::clean($alias) : $alias, $value);
        }

        return parent::setAttribute($key, $value);
    }

    public static function largeArtwork(string $url): string
    {
        return str_replace('100x100', '300x300', $url);
    }

    /** The longer dash, in saved rounds and in some titles, counts as the hyphen that separates the artist. */
    private static function withHyphen(string $guess): string
    {
        return str_replace(' — ', ' - ', $guess);
    }

    private const ACCENTED = 'áàâãäåāąéèêëēęěíìîïīóòôõöōőøúùûüūűůçćčñńýÿšśşžźżřğłÁÀÂÃÄÅĀĄÉÈÊËĒĘĚÍÌÎÏĪÓÒÔÕÖŌŐØÚÙÛÜŪŰŮÇĆČÑŃÝŸŠŚŞŽŹŻŘĞŁ';

    private const UNACCENTED = 'aaaaaaaaeeeeeeeiiiiioooooooouuuuuuucccnnyyssszzzrglAAAAAAAAEEEEEEEIIIIIOOOOOOOOUUUUUUUCCCNNYYSSSZZZRGL';

    /** Players leave accents and apostrophes out: "ze" is "Zé", "dont" is "don't". */
    private static function asTyped(string $value): string
    {
        static $map = null;
        $map ??= array_combine(mb_str_split(self::ACCENTED), str_split(self::UNACCENTED));

        return str_replace("'", '', strtr($value, $map));
    }

    /** A version named after the title: players answer with the song, not the take. */
    private const VERSION_SUFFIXES = [
        '/\s*[(\[]\s*(?:(?i:ao vivo|live|featuring|feat|ft|part\.|participa[çc][ãa]o)\b|with\s|com\s)[^)\]]*[)\]]/u',
        '/\s*[(\[][^)\]]*\bremix[)\]]/iu',
        '/\s+[-–—]\s+(?:ao vivo|live|[^-–—]*\bremix)\b[^-–—]*$/iu',
    ];

    /** Accents, punctuation and spacing do not make a guess wrong. */
    private static function comparable(string $value): string
    {
        $value = Str::lower(self::asTyped(trim($value)));
        $plain = (string) preg_replace('/[\x{0300}-\x{036f}\'’]/u', '', (string) \Normalizer::normalize($value, \Normalizer::FORM_D));
        $plain = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $plain));

        // A title made only of signs is compared as written.
        return $plain === '' ? $value : $plain;
    }

    /**
     * Accepts "title" or "title - artist"; titles and artists may contain the separator too.
     * Songs from an anime or game also accept its name, alone or as "name: title".
     */
    public function isNamedBy(string $guess): bool
    {
        $guess = self::withHyphen(trim($guess));

        // Names may contain ":" (Re:Zero), so compare prefixes instead of splitting.
        if ($this->isFromWork($guess)) {
            return true;
        }

        $title = self::withoutRemaster($this->title);
        $short = trim((string) preg_replace(self::VERSION_SUFFIXES, '', $title));
        $titles = array_map(self::comparable(...), array_filter([$title, $short], fn (string $name) => $name !== ''));
        // A round saved in a browser may still carry the name from before it was cleaned.
        $named = fn (string $name) => in_array(self::comparable(self::withoutRemaster($name)), $titles, true);

        return $named($guess)
            || self::comparable($guess) === self::comparable("{$title} - {$this->artist}")
            || (Str::contains($guess, ' - ') && $named(Str::beforeLast($guess, ' - ')));
    }

    /** The searchable columns, quoted here so that every piece of the raw clause is a literal. */
    private const MATCHABLE = [
        'title' => '"title"',
        'artist' => '"artist"',
        'work' => '"work"',
        'work_aliases' => '"work_aliases"',
    ];

    /**
     * Songs where any column contains the term, ignoring case, accents and apostrophes. `%`, `_` and `\` in the term are literal.
     *
     * @param  Builder<Song>  $query
     * @param  list<'title'|'artist'|'work'|'work_aliases'>  $columns
     */
    public function scopeMatching(Builder $query, array $columns, string $term): void
    {
        $term = self::asTyped(PlainText::clean($term));
        $pattern = '%'.addcslashes($term, '%_\\').'%';
        $connection = $query->getModel()->getConnection();
        $postgres = $connection->getDriverName() === 'pgsql';

        // With nothing left to look for, the pattern would match every song.
        if ($term === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        if (! $postgres) {
            $pdo = $connection->getPdo();
            $fold = static fn (?string $value) => self::asTyped((string) $value);
            $pdo instanceof Sqlite ? $pdo->createFunction('as_typed', $fold, 1) : $pdo->sqliteCreateFunction('as_typed', $fold, 1);
        }

        $query->where(function (Builder $matches) use ($columns, $pattern, $postgres) {
            foreach ($columns as $column) {
                $name = self::MATCHABLE[$column];
                // SQLite has no TRANSLATE, so it folds in PHP. ESCAPE is explicit: it has no default.
                $folded = $postgres
                    ? 'REPLACE(TRANSLATE('.$name.'::text, \''.self::ACCENTED.'\', \''.self::UNACCENTED.'\'), \'\'\'\', \'\') ILIKE ?'
                    : 'as_typed('.$name.') LIKE ?';

                $matches->orWhereRaw($folded.' ESCAPE \'\\\'', [$pattern]);
            }
        });
    }

    /** Whether the game would use this song, or it is missing information. */
    public function isPlayable(): bool
    {
        return self::playable($this->category)->whereKey($this->getKey())->exists();
    }

    public function isFromWork(string $guess): bool
    {
        $guess = self::asTyped(Str::lower(trim($guess)));

        foreach ($this->workNames() as $name) {
            $name = self::asTyped(Str::lower($name));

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
            ->whereNotIn('genre', self::EXCLUDED_GENRES)
            ->where('length', '>', 0);

        // Only the general mode shows these: an anime or a game is told apart by its own data.
        if ($category === DailyChallenge::GENERAL) {
            $query->where('album', '!=', '')
                ->where('genre', '!=', '')
                // 1900 is the iTunes placeholder for an unknown date.
                ->where('release_date', '>=', '1901-01-01');
        }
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

    /** Words that mark a take of a song, not the song itself, when they sit in a tag of the title. */
    private const ALTERNATE_TAGS = 'live|ao vivo|en vivo|en directo|dal vivo|radio|single|extended|club|short|edit|stereo|mix|stripped|demo|sessions?|rehearsal';

    public const ACOUSTIC_TAGS = 'acoustic|ac[úu]stic[oa]|unplugged';

    /** "Remastered" says nothing to a player, so it stays out of the names. */
    public static function withoutRemaster(string $title): string
    {
        if (stripos($title, 'remaster') === false) {
            return $title;
        }

        $clean = trim((string) preg_replace([
            '/\s*[(\[][^)\]]*\bremaster\w*[^)\]]*[)\]]/iu',
            '/\s+[-–]\s+[^-–()\[\]]*\bremaster\w*[^()\[\]]*$/iu',
        ], '', $title));

        return $clean === '' ? $title : $clean;
    }

    /** Instrumental, karaoke, playback, live, edited, acoustic, sped up or remixed takes are not the song people know. */
    public static function isAlternateVersion(string $title, string $album = '', bool $acousticAllowed = false): bool
    {
        $words = $acousticAllowed ? self::ALTERNATE_TAGS : self::ALTERNATE_TAGS.'|'.self::ACOUSTIC_TAGS;
        $tags = '(?:[(\[][^)\]]*|\s[-–]\s+[^()\[\]]*)\b(?:'.$words.')\b';

        $noVoice = 'instrumental|backing[\s-]?tracks?|off[\s-]?vocal';

        // Japanese has no spaces to bound a word.
        if (preg_match('/カラオケ|インスト|オフ・?ボーカル/u', $title.' '.$album)) {
            return true;
        }

        return (bool) preg_match('/\b(inst(?=\.|\s*[)\]])|'.$noVoice.'|karaoke|playback|remix(?:ed)?|rmx|sped[\s-]?up|slowed)\b/iu', $title)
            || (bool) preg_match("/{$tags}/iu", $title)
            || (bool) preg_match('/\b('.$noVoice.'|playback|ao vivo|en vivo)\b|\(live\b|\s[-–]\s+live\b|\blive\s+(at|in|from|on)\b|\blive\)/iu', $album);
    }

    /** Seconds of the preview to skip: gospel songs tend to open with a long intro. */
    public function previewStart(): int
    {
        return in_array($this->genre, [...GenreGroups::ALL['gospel']['genres'], 'CCM'], true) ? 15 : 0;
    }

    /** True when a "title - artist" guess, or an artist typed alone, shares any performer with this song. */
    public function sharesArtistWith(string $guess): bool
    {
        $guess = self::withHyphen($guess);

        $names = fn (string $artists) => array_filter(array_map(
            // "Os Barões da Pisadinha" and "Barões da Pisadinha" are the same act.
            fn (string $name) => preg_replace('/^(?:the|os|as|o|a|los|las|el|la)\s+/', '', Str::lower(Str::ascii(trim($name)))),
            preg_split('/\s*(?:&|,|\bfeat\.|\bft\.)\s*/iu', $artists) ?: [],
        ));

        // Only the guests of the title are also split on "e" and "x": in the artist field
        // they join duos, such as "Henrique e Juliano".
        $performers = fn (string $title, string $artist) => $names(implode(' & ', [
            $artist,
            // Whole as well as split: a guest may be the duo itself.
            ...self::guests($title),
            ...preg_replace('/\s[ex]\s/iu', ' & ', self::guests($title)),
        ]));

        return array_intersect(
            Str::contains($guess, ' - ')
                ? $performers(Str::beforeLast($guess, ' - '), Str::afterLast($guess, ' - '))
                : $names($guess),
            $performers(self::withHyphen($this->title), $this->artist),
        ) !== [];
    }

    /**
     * What opens a list of guests inside brackets. "with" and "com" only in lower case:
     * "(With My Heart)" is part of the name of a song.
     */
    private const GUEST_TAG = '(?:(?i:featuring\b|feat\b\.?|ft\b\.?|part\.|participa[çc][ãa]o(?:\s+especial)?(?:\s+de\b)?)|with\s|com\s)';

    /**
     * Guests often appear only in the title: "Song (feat. X)".
     *
     * @return list<string> Each bracket as written, without its opening word.
     */
    private static function guests(string $title): array
    {
        preg_match_all('/[(\[]\s*'.self::GUEST_TAG.'\s*([^)\]]+)/u', $title, $found);

        return array_map(trim(...), $found[1]);
    }

    private static function withGuests(string $title, string $artist): string
    {
        return implode(' & ', [$artist, ...self::guests($title)]);
    }

    /** The artist and whoever only the title names. */
    public function artistHint(): string
    {
        $fold = fn (string $value) => Str::lower(Str::ascii($value));
        $added = [];

        foreach (self::guests($this->title) as $group) {
            $said = $fold(implode(' & ', [$this->artist, ...$added]));
            $names = array_filter(preg_split('/\s*(?:&|,|\s[ex]\s)\s*/iu', $group) ?: []);
            $isNew = fn (string $name) => ! preg_match('/(?<![\pL\pN])'.preg_quote($fold($name), '/').'(?![\pL\pN])/u', $said);

            if (array_filter($names, $isNew) !== []) {
                $added[] = $group;
            }
        }

        return $added === [] ? $this->artist : $this->artist.' (feat. '.implode(' & ', $added).')';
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
            '/\s*[(\[]\s*'.self::GUEST_TAG.'[^)\]]*[)\]]/u',
            '/\s+(feat|ft)\.\s.*?(?=\s+-\s+|$)/iu',
            '/\s*[(\[][^)\]]*\b(deluxe|edition|edição|remaster(ed|izado)?|version|versão|single|EP)\b[^)\]]*[)\]]/iu',
            '/\s+-\s+(single|EP)\s*$/iu',
        ];

        return trim((string) preg_replace($noise, '', $this->album));
    }

    /** The album without the artists it names, which tells apart the albums that name them; null when nothing else is left. */
    public function maskedAlbum(): ?string
    {
        $album = $this->albumName();
        $names = array_filter(array_map('trim', preg_split('/\s*(?:&|,|\bfeat\.|\bft\.)\s*/iu', $this->artist) ?: []));
        $fold = fn (string $value) => Str::lower(Str::ascii(trim($value)));

        if (collect($names)->contains(fn (string $name) => $fold($name) === $fold($album))) {
            return null;
        }

        foreach ($names as $name) {
            // Accents are ignored when the folded text keeps its length, so offsets still line up.
            $folded = Str::ascii($album);
            $useFolded = mb_strlen($folded) === mb_strlen($album);
            $text = $useFolded ? $folded : $album;
            $needle = preg_quote($useFolded ? Str::ascii($name) : $name, '/');

            foreach (["/\s*[-–—:|]\s*{$needle}\s*\$/iu", "/^\s*{$needle}\s*[-–—:|]\s*/iu", "/\s*[(\[]\s*{$needle}\s*[)\]]/iu"] as $pattern) {
                if (preg_match($pattern, $text, $found, PREG_OFFSET_CAPTURE)) {
                    $start = mb_strlen(substr($text, 0, $found[0][1]));
                    $album = mb_substr($album, 0, $start).mb_substr($album, $start + mb_strlen($found[0][0]));

                    break;
                }
            }
        }

        $album = trim((string) preg_replace('/^[\s\-–—:|]+|[\s\-–—:|]+$/u', '', $album));

        $performers = preg_split('/\s*(?:&|,|\bfeat\.|\bft\.|\s[ex]\s)\s*/iu', self::withGuests($this->title, $this->artist)) ?: [];
        $aliases = array_merge([], ...array_values(array_intersect_key(self::ARTIST_ALIASES, array_flip($performers))));
        $masked = NameMask::apply($album, $performers, $aliases);

        return $masked !== '' && ($masked === $album || NameMask::hasWords($masked))
            ? $masked
            : null;
    }

    /** A studio or composer named after the game would give it away. */
    private function hideWork(string $value): string
    {
        $names = array_values(array_filter([...$this->workNames(), $this->franchise]));

        return NameMask::apply($value, $names, self::WORK_ALIASES[$this->work] ?? []);
    }

    /** @return list<array{label: string, value: string}> */
    public function hints(): array
    {
        if ($this->category === DailyChallenge::ANIMES) {
            $character = $this->hideWork((string) ($this->details['character'] ?? ''));

            return [
                ['label' => 'Data de lançamento', 'value' => (string) $this->work_year],
                ['label' => 'Gênero', 'value' => (string) $this->work_genre],
                ['label' => 'Episódios', 'value' => (string) ($this->details['episodes'] ?? '')],
                ['label' => 'Status', 'value' => (string) ($this->details['status'] ?? '')],
                ['label' => 'Personagem principal', 'value' => NameMask::hasWords($character) ? $character : 'Não informado'],
            ];
        }

        if ($this->category === DailyChallenge::GAMES) {
            return [
                ['label' => 'Data de lançamento', 'value' => (string) $this->work_year],
                ['label' => 'Gênero', 'value' => (string) $this->work_genre],
                ['label' => 'Plataformas', 'value' => (string) ($this->details['platforms'] ?? '')],
                ['label' => 'Compositor', 'value' => $this->hideWork($this->artist)],
                ['label' => 'Desenvolvedora', 'value' => $this->hideWork((string) ($this->details['developer'] ?? ''))],
            ];
        }

        return [
            ['label' => 'Gênero', 'value' => GenreLabel::for($this->genre)],
            ['label' => 'Ano', 'value' => (string) ($this->releaseYear() ?? 'Não informado')],
            ['label' => 'Álbum', 'value' => $this->albumName()],
            ['label' => 'Duração', 'value' => sprintf('%d:%02d', intdiv($this->length, 60), $this->length % 60)],
            ['label' => 'Artista', 'value' => $this->artistHint()],
        ];
    }

    /** @return HasMany<DailyChallenge, $this> */
    public function dailyChallenges(): HasMany
    {
        return $this->hasMany(DailyChallenge::class);
    }
}
