<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Throwable;

/**
 * A line of a batch with only the artist stands for their most played songs
 * that are neither in the catalogue nor in the batch already.
 *
 * @phpstan-import-type Row from BatchImport
 */
class ArtistLines
{
    public const PER_ARTIST = [10, 20, 50, 100];

    /** Deezer gives this many at most; most of the top ones may be in the catalogue already. */
    private const ASKED = 100;

    /** @param  Row  $row */
    public static function is(array $row): bool
    {
        return $row['state'] === 'invalid' && $row['artist'] === '' && $row['title'] === '';
    }

    /**
     * Each artist line gives way to its songs, in the same place. An artist Deezer does not
     * know, or did not answer about, stays as a line not found.
     *
     * @param  list<Row>  $rows
     * @param  list<Row>  $others  rows already in the batch, not to be offered again
     * @return array{rows: list<Row>, nothing: list<string>}
     */
    public static function expand(array $rows, int $each, array $others = []): array
    {
        if (! array_any($rows, self::is(...))) {
            return ['rows' => $rows, 'nothing' => []];
        }

        $taken = [];

        foreach (Song::where('category', DailyChallenge::GENERAL)->get(['artist', 'title']) as $song) {
            $taken[VersionPicker::baseTitle($song->title)][] = VersionPicker::fold($song->artist);
        }

        foreach ([...$others, ...array_filter($rows, fn (array $row) => ! self::is($row))] as $row) {
            $taken[VersionPicker::baseTitle($row['title'])][] = VersionPicker::fold($row['artist']);
        }

        $expanded = [];
        $seen = [];
        $nothing = [];
        $failed = false;

        foreach ($rows as $row) {
            if (! self::is($row)) {
                $expanded[] = $row;

                continue;
            }

            // The same artist written twice counts once.
            if (isset($seen[VersionPicker::fold($row['line'])])) {
                continue;
            }

            $seen[VersionPicker::fold($row['line'])] = true;

            try {
                $found = $failed ? null : Deezer::artist($row['line']);
                $tracks = $found === null ? [] : Deezer::top($found['id'], self::ASKED);
            } catch (Throwable) {
                // A store that stopped answering would hold the page for each artist left.
                $failed = true;
            }

            if ($failed || $found === null) {
                $expanded[] = [...$row, 'state' => $failed ? 'failed' : 'invalid'];

                continue;
            }

            $added = 0;

            foreach ($tracks as $track) {
                $artist = $track['artist']['name'];
                $title = VersionPicker::baseTitle($track['title']);
                $names = [VersionPicker::fold($found['name']), VersionPicker::fold($artist)];

                if (array_any($taken[$title] ?? [], fn (string $known) => array_any($names, fn (string $name) => self::sameArtist($known, $name)))) {
                    continue;
                }

                $taken[$title][] = VersionPicker::fold($artist);
                $expanded[] = BatchImport::row("{$artist} - {$track['title']}", $artist, $track['title']);

                if (++$added === $each) {
                    break;
                }
            }

            if ($added === 0) {
                $nothing[] = $found['name'];
            }
        }

        return ['rows' => $expanded, 'nothing' => $nothing];
    }

    /** The artist's name as a whole word, either way round, so "A & B" counts for "A". */
    private static function sameArtist(string $known, string $name): bool
    {
        return str_contains(" {$known} ", " {$name} ") || str_contains(" {$name} ", " {$known} ");
    }
}
