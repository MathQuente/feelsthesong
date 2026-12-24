<?php

namespace App\Support\Discovery;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\AniListLookup;
use App\Support\OpeningTag;
use App\Support\PlainText;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** Openings and endings, listed by AnimeThemes, of the anime most followed on AniList. */
class AnimeSource implements Source
{
    private const PAGES = 6;

    private const PER_ANIME = 2;

    private const TYPES = ['OP' => OpeningTag::OPENING, 'ED' => OpeningTag::ENDING];

    public function batches(): iterable
    {
        $catalogued = Song::where('category', DailyChallenge::ANIMES)->whereNotNull('work')->get();

        // One page of 50 is not enough for a whole month, so the next is read when it runs out.
        foreach (collect(range(1, self::PAGES))->shuffle() as $page) {
            foreach (collect(self::popular($page))->reject(fn (array $anime) => self::isLaterSeason($anime))->shuffle() as $anime) {
                // AniList allows about 30 requests a minute.
                Sleep::for(2)->seconds();

                $themes = collect(self::themes($anime['id']))->shuffle()->take(self::PER_ANIME);

                if ($themes->isEmpty()) {
                    continue;
                }

                $names = array_values(array_filter([$anime['title']['english'] ?? null, $anime['title']['romaji'] ?? null]));
                $work = self::work($names, $catalogued);

                if ($work === null) {
                    continue;
                }

                yield [
                    'lines' => array_column($themes->all(), 'line'),
                    'work' => $work,
                    'openings' => array_column($themes->all(), 'opening'),
                ];
            }
        }
    }

    /**
     * Series only: the songs of a film would go under a name of their own.
     *
     * @return list<array{id: int, title: array<string, string|null>, relations?: array{edges?: list<array{relationType: string, node: array{type: string, format: string|null}}>}}>
     */
    private static function popular(int $page): array
    {
        return Http::timeout(15)->post('https://graphql.anilist.co', [
            'query' => 'query($page: Int) { Page(page: $page, perPage: 50) { media(type: ANIME, format: TV, sort: POPULARITY_DESC, isAdult: false) { id title { romaji english } relations { edges { relationType node { type format } } } } } }',
            'variables' => ['page' => $page],
        ])->throw()->json('data.Page.media') ?? [];
    }

    /**
     * Seasons after the first share its name in the catalogue, and number their openings apart.
     *
     * @param  array{relations?: array{edges?: list<array{relationType: string, node: array{type: string, format: string|null}}>}}  $anime
     */
    private static function isLaterSeason(array $anime): bool
    {
        return collect($anime['relations']['edges'] ?? [])->contains(
            fn (array $edge) => $edge['relationType'] === 'PREQUEL' && $edge['node']['type'] === 'ANIME' && $edge['node']['format'] === 'TV',
        );
    }

    /** @return list<array{line: string, opening: string}> */
    private static function themes(int $id): array
    {
        $themes = Http::timeout(20)->withUserAgent('anime-theme-list')->acceptJson()->post('https://graphql.animethemes.moe/', [
            'query' => 'query($id: Int!) { findAnimeByExternalSite(site: ANILIST, id: [$id]) { animethemes { type sequence song { title { romaji } performances { artist { ... on Artist { name { main } } } } } } } }',
            'variables' => ['id' => $id],
        ])->throw()->json('data.findAnimeByExternalSite.0.animethemes') ?? [];

        $found = [];

        foreach ($themes as $theme) {
            $artist = data_get($theme, 'song.performances.0.artist.name.main');
            $title = data_get($theme, 'song.title.romaji');

            if ($artist && $title && isset(self::TYPES[$theme['type']])) {
                $found[] = ['line' => "{$artist} - {$title}", 'opening' => (string) OpeningTag::join(self::TYPES[$theme['type']], $theme['sequence'] ?? 1, null)];
            }
        }

        return $found;
    }

    /**
     * The anime as the catalogue names it, or as AniList describes a new one.
     *
     * @param  list<string>  $names
     * @param  Collection<int, Song>  $catalogued
     * @return array<string, mixed>|null
     */
    private static function work(array $names, Collection $catalogued): ?array
    {
        $folded = array_map(fn (string $name) => Str::lower(PlainText::clean($name)), $names);

        $known = $catalogued->first(
            fn (Song $song) => array_intersect($folded, array_map(fn (string $name) => Str::lower($name), [(string) $song->work, ...($song->work_aliases ?? [])])) !== [],
        );

        if ($known !== null) {
            return WorkColumns::of($known);
        }

        $found = $names === [] ? null : AniListLookup::find($names[0]);

        if ($found === null) {
            return null;
        }

        return [
            'work' => $names[0],
            'franchise' => null,
            'work_aliases' => array_values(array_diff($found['aliases'], [$names[0]])),
            'work_year' => $found['year'],
            'work_genre' => $found['genres'],
            'details' => array_filter(['status' => $found['status'], 'episodes' => $found['episodes'], 'character' => $found['character']]),
        ];
    }
}
