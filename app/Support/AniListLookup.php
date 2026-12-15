<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Year, genres, status and episodes of an anime from AniList, with its seasons added up. */
class AniListLookup
{
    private const FIELDS = 'id format status episodes genres startDate { year } nextAiringEpisode { episode } title { romaji english native } relations { edges { relationType node { id type format } } }';

    private const GENRES = [
        'Action' => 'Ação', 'Adventure' => 'Aventura', 'Comedy' => 'Comédia', 'Drama' => 'Drama', 'Fantasy' => 'Fantasia',
        'Sci-Fi' => 'Ficção científica', 'Romance' => 'Romance', 'Supernatural' => 'Sobrenatural', 'Slice of Life' => 'Cotidiano',
        'Sports' => 'Esporte', 'Mystery' => 'Mistério', 'Horror' => 'Terror', 'Psychological' => 'Psicológico',
        'Thriller' => 'Suspense', 'Mecha' => 'Mecha', 'Music' => 'Música', 'Mahou Shoujo' => 'Garota mágica',
    ];

    /** The most seasons added up, so a long franchise cannot make the form wait. */
    private const MAX_SEASONS = 8;

    /**
     * @return array{year: int|null, genres: string, status: string, episodes: string, aliases: list<string>}|null
     */
    public static function find(string $name): ?array
    {
        $first = self::query('query($s: String) { Media(search: $s, type: ANIME, sort: SEARCH_MATCH) { '.self::FIELDS.' } }', ['s' => $name]);

        if ($first === null) {
            return null;
        }

        $seasons = [$first];
        $seen = [$first['id']];

        for ($i = 0; $i < count($seasons) && count($seasons) < self::MAX_SEASONS; $i++) {
            foreach ($seasons[$i]['relations']['edges'] ?? [] as $edge) {
                $node = $edge['node'];

                if ($edge['relationType'] !== 'SEQUEL' || $node['type'] !== 'ANIME' || ! in_array($node['format'], ['TV', 'TV_SHORT', 'ONA'], true) || in_array($node['id'], $seen, true)) {
                    continue;
                }

                $seen[] = $node['id'];
                $next = self::query('query($id: Int) { Media(id: $id) { '.self::FIELDS.' } }', ['id' => $node['id']]);

                if ($next !== null && $next['status'] !== 'NOT_YET_RELEASED') {
                    $seasons[] = $next;
                }
            }
        }

        $airing = collect($seasons)->contains(fn (array $season) => $season['status'] === 'RELEASING');
        $episodes = collect($seasons)->sum(fn (array $season) => $season['episodes'] ?? max(0, ($season['nextAiringEpisode']['episode'] ?? 1) - 1));

        return [
            'year' => collect($seasons)->pluck('startDate.year')->filter()->min(),
            'genres' => implode(', ', array_slice(self::translate($first['genres']), 0, 3)),
            'status' => $airing ? 'Em exibição' : 'Finalizado',
            'episodes' => $airing ? "{$episodes} até agora" : (string) $episodes,
            'aliases' => array_values(array_unique(array_filter([$first['title']['romaji'], $first['title']['english'], $first['title']['native']]))),
        ];
    }

    /**
     * Keeps AniList's order (most relevant first) and drops the genres without a name here.
     *
     * @param  list<string>  $genres
     * @return list<string>
     */
    private static function translate(array $genres): array
    {
        $names = [];

        foreach ($genres as $genre) {
            if (isset(self::GENRES[$genre])) {
                $names[] = self::GENRES[$genre];
            }
        }

        return $names;
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>|null
     */
    private static function query(string $query, array $variables): ?array
    {
        try {
            return Http::timeout(6)->post('https://graphql.anilist.co', ['query' => $query, 'variables' => $variables])->throw()->json('data.Media');
        } catch (Throwable) {
            return null;
        }
    }
}
