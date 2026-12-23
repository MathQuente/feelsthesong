<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\Discovery\AnimeSource;
use App\Support\Discovery\GameSource;
use App\Support\Discovery\GeneralSource;
use App\Support\Discovery\Source;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/** Keeps a mode from running out of days: new songs first, and the oldest ones again as a last resort. */
class AgendaTopUp
{
    /** With fewer days ahead than this, new songs are looked for... */
    public const LOW = 60;

    /** ...until there are this many. */
    public const TARGET = 90;

    /** With fewer than this and nothing new, songs that already had their day come back. */
    public const LAST_RESORT = 14;

    /** The most songs looked up in one run. */
    private const MAX_LOOKUPS = 150;

    /** How many times one run waits for iTunes before leaving the rest for the next day. */
    private const PAUSES = 3;

    private const SOURCES = [
        DailyChallenge::GENERAL => GeneralSource::class,
        DailyChallenge::ANIMES => AnimeSource::class,
        DailyChallenge::GAMES => GameSource::class,
    ];

    /** How many days after today already have a song. */
    public static function ahead(string $category): int
    {
        return DailyChallenge::where('category', $category)->upcoming()->count();
    }

    /**
     * @param  bool  $force  look for songs even when there are days enough
     * @return array{ran: bool, found: int, repeated: int, scheduled: int} a dry run only says what it found
     */
    public static function run(string $category, bool $dryRun = false, bool $force = false): array
    {
        $result = ['ran' => false, 'found' => 0, 'repeated' => 0, 'scheduled' => 0];

        if (! $force && self::ahead($category) >= self::LOW) {
            return $result;
        }

        $result['ran'] = true;

        if (! $dryRun) {
            $result['scheduled'] += ScheduleGenerator::generate($category)['count'];
        }

        $need = max(self::TARGET - self::ahead($category), $force ? 10 : 0);

        if ($need > 0) {
            $result['found'] = self::discover($category, app(self::SOURCES[$category]), $need, $dryRun);
        }

        if (! $dryRun) {
            $result['scheduled'] += ScheduleGenerator::generate($category)['count'];
            $result['repeated'] = self::repeat($category);
        }

        return $result;
    }

    /** @return int how many songs were added, or would be */
    private static function discover(string $category, Source $source, int $need, bool $dryRun): int
    {
        $known = Song::where('category', $category)->get(['artist', 'title'])
            ->mapWithKeys(fn (Song $song) => [BatchImport::name($song->artist, $song->title) => true])->all();
        $found = 0;
        $lookups = 0;
        $pauses = 0;

        try {
            foreach ($source->batches() as $batch) {
                $lines = [];
                $openings = [];

                foreach ($batch['lines'] as $i => $line) {
                    [$artist, $title] = [...explode(' - ', $line, 2), ''];

                    if (! isset($known[BatchImport::name($artist, $title)])) {
                        $known[BatchImport::name($artist, $title)] = true;
                        $lines[] = $line;
                        $openings[] = ($batch['openings'] ?? [])[$i] ?? null;
                    }
                }

                if ($lines === []) {
                    continue;
                }

                $rows = BatchImport::parse(implode("\n", $lines));
                $lookups += count($rows);

                while (($step = BatchImport::step($rows, $category)) !== 'done') {
                    if ($step === 'paused') {
                        if (++$pauses > self::PAUSES) {
                            break;
                        }

                        Sleep::for(60)->seconds();
                    }
                }

                // Only a sure match goes in: nobody is there to judge a doubtful one.
                $repeated = BatchImport::repeated($rows, [], $category, $batch['work']['work'] ?? null);
                $ready = array_keys(array_filter($rows, fn (array $row) => $row['state'] === 'ready'
                    && self::isSafe(BatchImport::version($row, 0), $category)));
                $ticked = array_slice(array_values(array_diff($ready, array_keys($repeated))), 0, $need - $found);

                if (! $dryRun && $ticked !== []) {
                    // Together: a song without the mark would be missing from the panel's list.
                    $found += DB::transaction(function () use ($rows, $ticked, $category, $batch, $openings) {
                        $saved = BatchImport::save($rows, [], $ticked, $category, $batch['work'], $openings);
                        Song::whereKey($saved)->update(['auto_added_at' => now()]);

                        return count($saved);
                    });
                } else {
                    $found += count($ticked);
                }

                if ($found >= $need || $lookups >= self::MAX_LOOKUPS || $pauses > self::PAUSES) {
                    break;
                }
            }
        } catch (Throwable $problem) {
            // A source out of reach is tried again tomorrow; the schedule must still be filled.
            report($problem);
        }

        return $found;
    }

    /**
     * What the panel would only warn about stays out: an album of remixes and, in general music,
     * a compilation or a recording that may have an audience.
     *
     * @param  array<string, mixed>  $version
     */
    private static function isSafe(array $version, string $category): bool
    {
        // A genre the game never schedules would count as found and get no day.
        if (in_array($version['genre'], Song::EXCLUDED_GENRES, true) || preg_match('/remix/i', (string) $version['album'])) {
            return false;
        }

        return $category !== DailyChallenge::GENERAL
            || (! VersionPicker::isCompilation($version['album']) && ! VersionPicker::mayHaveCrowd($version['title'].' '.$version['album']));
    }

    /** Fills up to the last resort with the songs that had their day longest ago. */
    private static function repeat(string $category): int
    {
        $ahead = self::ahead($category);

        if ($ahead >= self::LAST_RESORT) {
            return 0;
        }

        $start = ScheduleGenerator::nextAvailableDate($category);
        // One more when the mode had already run out and today is among the days to fill.
        $songs = ScheduleGenerator::oldest($category, self::LAST_RESORT - $ahead + ($start->isToday() ? 1 : 0));

        if ($songs->isNotEmpty()) {
            ScheduleGenerator::insert(ScheduleSpacer::order($songs, ScheduleGenerator::spacingKey($category)), $category, $start);
        }

        return $songs->count();
    }
}
