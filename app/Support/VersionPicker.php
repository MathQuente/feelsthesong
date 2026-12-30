<?php

namespace App\Support;

use App\Models\Song;
use Illuminate\Support\Str;

/**
 * Picks the best known version of a song: Deezer says which recording is played
 * the most, iTunes provides the audio. Reads only what it is given.
 */
class VersionPicker
{
    /** Two durations this close are the same recording. */
    private const SAME_LENGTH = 3;

    /** A lead smaller than this on Deezer is not worth changing a song for. */
    private const MIN_GAIN = 100_000;

    private const COMPILATION = 'sucess|\\bhits\\b|collection|cole[çt]|soundtrack|music from|trilha|\\bbest\\b|sele[çc][ãa]o|essencia|maxx?imum|antologia(?! ac)|\\bbox\\b|\\bperfil\\b';

    /** More ways to say "compilation", only for the year warning: the version review keeps the list above. */
    private const RELEASED_AGAIN = '\\bmelhor(es)?\\b|[ée]xitos|\\bacervo\\b|\\bra[ií]zes d|\\bmill?enn?ium\\b|\\bd?as antigas\\b|\\b\\d+ anos\\b|greatest|\\bsingles\\b|\\b\\d+ grandes\\b';

    /**
     * The Deezer search results that are this song by this artist, the most played first.
     * Live takes stay in, flagged, so the report can say how often they lead.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return list<array{title: string, artist: string, album: string, length: int, rank: int, live: bool}>
     */
    public static function candidates(Song $song, array $results): array
    {
        return array_values(collect($results)
            ->map(fn (array $track) => [
                'title' => (string) ($track['title'] ?? ''),
                'artist' => (string) ($track['artist']['name'] ?? ''),
                'album' => (string) ($track['album']['title'] ?? ''),
                'length' => (int) ($track['duration'] ?? 0),
                'rank' => (int) ($track['rank'] ?? 0),
            ])
            ->filter(fn (array $track) => self::isSameSong($song, $track['title'], $track['artist']))
            ->map(fn (array $track) => $track + ['live' => self::isLive($track['title'], $track['album'])])
            ->filter(fn (array $track) => $track['live'] || ! self::isOtherTake($track['title'], $track['album']))
            ->sortByDesc('rank')
            ->all());
    }

    /**
     * Which recording to use, and how the current one stands among the candidates.
     *
     * @param  list<array{title: string, artist: string, album: string, length: int, rank: int, live: bool}>  $candidates
     * @return array{target: array{title: string, artist: string, album: string, length: int, rank: int, live: bool}|null, current_rank: int|null, live_leads: bool}
     */
    public static function target(Song $song, array $candidates): array
    {
        $current = self::version($song);
        $studio = array_values(array_filter($candidates, fn (array $track) => ! $track['live']));
        $mine = array_values(array_filter($studio, fn (array $track) => self::isSameRecording($current, $track)));

        return [
            'target' => $studio[0] ?? null,
            'current_rank' => $mine[0]['rank'] ?? null,
            'live_leads' => $candidates !== [] && $candidates[0]['live'],
        ];
    }

    /**
     * The iTunes track of the target recording: a remaster first, then an album that
     * does not name the artist, then the album Deezer plays.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @param  array{title: string, artist: string, album: string, length: int}  $target
     * @return array<string, mixed>|null
     */
    public static function track(Song $song, array $results, array $target): ?array
    {
        return collect(self::sameSong($song, $results))
            ->filter(fn (array $track) => self::isSameRecording($target, self::fromItunes($track)))
            ->sortByDesc(fn (array $track) => [
                self::isRemaster($track),
                ! self::namesArtist($song, (string) ($track['collectionName'] ?? '')),
                self::fold((string) ($track['collectionName'] ?? '')) === self::fold($target['album']),
                // The song already in use wins a tie, so nothing changes for nothing.
                $track['trackId'] === $song->itunes_id,
            ])
            ->first();
    }

    /**
     * Every iTunes take of the song, the likeliest first: an original album before a
     * compilation, then one that does not name the artist, then the older.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return list<array<string, mixed>>
     */
    public static function versions(Song $song, array $results): array
    {
        return array_values(collect(self::sameSong($song, $results))
            ->sortBy(fn (array $track) => [
                self::isCompilation((string) ($track['collectionName'] ?? '')),
                self::namesArtist($song, (string) ($track['collectionName'] ?? '')),
                ! self::isRemaster($track),
                (string) $track['releaseDate'],
            ])
            ->all());
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     * @return array<int, array<string, mixed>>
     */
    private static function sameSong(Song $song, array $results): array
    {
        return array_filter($results, fn (array $track) => isset($track['previewUrl'], $track['trackId'], $track['releaseDate'])
            && self::isSameSong($song, (string) ($track['trackName'] ?? ''), (string) ($track['artistName'] ?? ''))
            && ! self::isOtherTake((string) ($track['trackName'] ?? ''), (string) ($track['collectionName'] ?? '')));
    }

    public static function isCompilation(string $album): bool
    {
        return (bool) preg_match('/'.self::COMPILATION.'/iu', $album);
    }

    /**
     * Why the release year of a store should be checked.
     *
     * @return list<string>
     */
    public static function yearWarnings(string $album, string $releaseDate): array
    {
        $year = (int) substr($releaseDate, 0, 4);
        // Stores sell as singles of today, so an old year on one is often a mistake. 1900 means unknown.
        $oldSingle = preg_match('/\s-\s(single|ep)$/i', $album) && $year > 1900 && $year < 2008;
        $releasedAgain = preg_match('/'.self::COMPILATION.'|'.self::RELEASED_AGAIN.'/iu', $album);

        return array_values(array_filter([
            $oldSingle ? 'single/EP com ano antigo: confira o ano' : null,
            $releasedAgain ? 'coletânea ou trilha: o ano pode ser mais novo' : null,
        ]));
    }

    /** Acoustic takes made for television are often recorded with an audience. */
    public static function mayHaveCrowd(string $text): bool
    {
        return (bool) preg_match('/\b(mtv|unplugged)\b/iu', $text);
    }

    /**
     * Only a recording clearly better known than the one in use replaces it. The same
     * recording gains nothing, and an unknown rank cannot be compared.
     */
    public static function worthSwapping(int $rank, ?int $currentRank): bool
    {
        return $currentRank !== null && $rank - $currentRank >= self::MIN_GAIN;
    }

    /**
     * Why a proposal should not be ticked for the user: by ear, the older recording and
     * the original album have usually been the ones to keep.
     *
     * @return list<string>
     */
    public static function doubts(Song $song, string $album, string $releaseDate): array
    {
        $doubts = [];
        $year = $song->releaseYear();

        if ($year !== null && (int) substr($releaseDate, 0, 4) > $year) {
            $doubts[] = 'a nova é mais recente';
        }

        if (self::isCompilation($album)) {
            $doubts[] = 'a nova é de coletânea ou trilha';
        }

        if (self::mayHaveCrowd($song->title.' '.$album)) {
            $doubts[] = 'acústico que pode ter plateia';
        }

        return $doubts;
    }

    /** @param  array<string, mixed>  $track */
    public static function isRemaster(array $track): bool
    {
        return str_contains(self::fold(($track['trackName'] ?? '').' '.($track['collectionName'] ?? '')), 'remaster');
    }

    /** The name without the tags that tell versions of one song apart. */
    public static function baseTitle(string $title): string
    {
        $tags = 'remaster\w*|'.Song::ACOUSTIC_TAGS.'|ao vivo|live|version|vers[ãa]o|feat|ft\.|part\.|participa[çc][ãa]o|with|com|mono|stereo|bonus|b[ôo]nus|deluxe';
        $title = (string) preg_replace([
            "/\\s*[(\\[][^)\\]]*(?<!\\pL)(?:{$tags})(?!\\pL)[^)\\]]*[)\\]]/iu",
            "/\\s+[-–]\\s+[^-–]*(?<!\\pL)(?:{$tags})(?!\\pL).*$/iu",
            '/\s+(?:feat\.|ft\.)\s.*$/iu',
            '/\s+(?:ao vivo|ac[úu]stico)$/iu',
        ], '', $title);

        return self::fold($title);
    }

    /** Acoustic takes count; an "Anthology" holds rehearsals and discarded takes under the plain name. */
    private static function isOtherTake(string $title, string $album): bool
    {
        return Song::isAlternateVersion($title, $album, true) || preg_match('/\b(anthology|sessions|demos|outtakes)\b/iu', $album);
    }

    private static function isSameSong(Song $song, string $title, string $artist): bool
    {
        return self::baseTitle($title) === self::baseTitle($song->title) && self::isSameArtist($song->artist, $artist);
    }

    /** The whole name, or the main artist of a list: a looser match would let cover acts in. */
    public static function isSameArtist(string $ours, string $theirs): bool
    {
        $main = fn (string $names) => preg_split('/\s*(?:,|\bfeat\.|\bft\.|\bfeaturing\b)\s*/iu', $names)[0] ?? $names;
        $fold = fn (string $name) => preg_replace('/^(?:the|os|as|o|a) /', '', self::fold((string) preg_replace('/\s+(?:&|e|and)\s+/iu', ' ', $name)));

        return $fold($ours) === $fold($theirs) || $fold($main($ours)) === $fold($main($theirs));
    }

    /**
     * @param  array{title: string, album: string, length: int}  $one
     * @param  array{title: string, album: string, length: int}  $other
     */
    private static function isSameRecording(array $one, array $other): bool
    {
        $acoustic = fn (array $version) => (bool) preg_match('/\b('.Song::ACOUSTIC_TAGS.')\b/iu', $version['title'].' '.$version['album']);

        return abs($one['length'] - $other['length']) <= self::SAME_LENGTH && $acoustic($one) === $acoustic($other);
    }

    private static function isLive(string $title, string $album): bool
    {
        return (bool) preg_match('/\b(ao vivo|en vivo)\b|[(\[][^)\]]*\blive\b|\s[-–]\s+live\b|\blive\s+(at|in|from|on)\b/iu', "{$title} {$album}");
    }

    private static function namesArtist(Song $song, string $album): bool
    {
        $masked = (new Song(['title' => $song->title, 'artist' => $song->artist, 'album' => $album]))->maskedAlbum();

        return $masked === null || str_contains($masked, '___');
    }

    /** @return array{title: string, artist: string, album: string, length: int} */
    private static function version(Song $song): array
    {
        return ['title' => $song->title, 'artist' => $song->artist, 'album' => $song->album, 'length' => (int) $song->length];
    }

    /**
     * @param  array<string, mixed>  $track
     * @return array{title: string, artist: string, album: string, length: int}
     */
    private static function fromItunes(array $track): array
    {
        return [
            'title' => (string) ($track['trackName'] ?? ''),
            'artist' => (string) ($track['artistName'] ?? ''),
            'album' => (string) ($track['collectionName'] ?? ''),
            'length' => (int) round(($track['trackTimeMillis'] ?? 0) / 1000),
        ];
    }

    /** A name as compared: no accents, case or punctuation. */
    public static function fold(string $value): string
    {
        // Transliterating would wipe these out, and every such name would be the same one.
        $value = preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $value) ? $value : Str::ascii($value);

        return trim((string) preg_replace('/[^\pL\pM\pN]+/u', ' ', Str::lower($value)));
    }
}
