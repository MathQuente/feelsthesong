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

    /** A lead smaller than this is not worth changing a song for. */
    private const CLOSE_RANK = 0.1;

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
        return collect($results)
            ->filter(fn (array $track) => isset($track['previewUrl'], $track['trackId'], $track['releaseDate'])
                && self::isSameSong($song, (string) ($track['trackName'] ?? ''), (string) ($track['artistName'] ?? ''))
                && ! self::isOtherTake((string) ($track['trackName'] ?? ''), (string) ($track['collectionName'] ?? ''))
                && self::isSameRecording($target, self::fromItunes($track)))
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
     * Whether the chosen track is worth the swap. The same recording is only replaced
     * for a remaster or for an album that does not give the artist away.
     *
     * @param  array<string, mixed>  $track
     */
    public static function improves(Song $song, array $track): bool
    {
        if ($track['trackId'] === $song->itunes_id) {
            return false;
        }

        if (! self::isSameRecording(self::version($song), self::fromItunes($track))) {
            return true;
        }

        return (self::isRemaster($track) && ! str_contains(self::fold($song->title.' '.$song->album), 'remaster'))
            || (self::namesArtist($song, $song->album) && ! self::namesArtist($song, (string) ($track['collectionName'] ?? '')));
    }

    /**
     * Why a proposal should not be ticked for the user.
     *
     * @param  array<string, mixed>  $track
     * @return list<string>
     */
    public static function doubts(Song $song, array $track, int $rank, ?int $currentRank): array
    {
        $doubts = [];
        $sameRecording = self::isSameRecording(self::version($song), self::fromItunes($track));

        if (! $sameRecording && $currentRank === null) {
            $doubts[] = 'a versão atual não foi achada no Deezer';
        }

        if (! $sameRecording && $currentRank !== null && $rank < $currentRank * (1 + self::CLOSE_RANK)) {
            $doubts[] = 'popularidade quase igual';
        }

        if (preg_match('/\b(mtv|unplugged)\b/iu', ($track['trackName'] ?? '').' '.($track['collectionName'] ?? ''))) {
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
    private static function isSameArtist(string $ours, string $theirs): bool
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
        $hint = (new Song(['title' => $song->title, 'artist' => $song->artist, 'album' => $album]))->albumHint();

        return $hint === 'Mesmo nome do artista' || str_contains($hint, '___');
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

    private static function fold(string $value): string
    {
        return trim((string) preg_replace('/[^\pL\pN]+/u', ' ', Str::lower(Str::ascii($value))));
    }
}
