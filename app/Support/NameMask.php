<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Hides names that would give the answer away, inside a hint shown to players. */
class NameMask
{
    public const MASK = '___';

    /** Words too common to give a name away on their own. */
    private const GENERIC = [
        'banda', 'band', 'grupo', 'trio', 'quarteto', 'forro', 'samba', 'pagode', 'sertanejo', 'funk', 'music', 'musica',
        'team', 'project', 'studio', 'studios', 'game', 'games', 'super', 'world', 'soft', 'software', 'interactive',
        'entertainment', 'orchestra', 'with', 'love', 'little', 'black', 'white', 'blue', 'gold', 'boys', 'girls',
        'nova', 'novo', 'para', 'como', 'vida', 'tempo',
    ];

    private const ARTICLES = ['the', 'os', 'as', 'o', 'a', 'los', 'las', 'el', 'la'];

    /**
     * @param  list<string>  $names  hidden whole, and by each word long enough to identify them
     * @param  list<string>  $aliases  hidden only whole; a trailing "*" also hides the word containing it
     */
    public static function apply(string $text, array $names, array $aliases = []): string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $found, PREG_OFFSET_CAPTURE);
        $tokens = array_map(fn (array $token) => [self::fold($token[0]), $token[1], strlen($token[0])], $found[0]);
        $hidden = [];
        $wholes = [];
        $words = [];
        $inside = [];

        foreach ($names as $name) {
            $parts = self::words($name);

            if (count($parts) > 1 && in_array($parts[0], self::ARTICLES, true)) {
                array_shift($parts);
            }

            $wholes[] = implode('', $parts);
            array_push($words, ...array_filter($parts, fn (string $word) => strlen($word) >= 4 && ! in_array($word, self::GENERIC, true)));
        }

        foreach ($aliases as $alias) {
            str_ends_with($alias, '*')
                ? $inside[] = implode('', self::words($alias))
                : $wholes[] = implode('', self::words($alias));
        }

        // Comparing joined words makes "CPM22" the same as "CPM 22".
        $wholes = array_filter($wholes, fn (string $whole) => strlen($whole) >= 2);

        foreach ($tokens as $first => [$word]) {
            if (in_array($word, $words, true) || Str::contains($word, $inside)) {
                $hidden[$first] = $first;
            }

            $joined = '';

            for ($last = $first; $last < count($tokens); $last++) {
                $joined .= $tokens[$last][0];

                if (in_array($joined, $wholes, true)) {
                    $hidden[$first] = max($hidden[$first] ?? $first, $last);
                }
            }
        }

        ksort($hidden);
        $spans = [];
        $covered = -1;

        foreach ($hidden as $first => $last) {
            if ($first > $covered) {
                $spans[] = [$tokens[$first][1], $tokens[$last][1] + $tokens[$last][2]];
                $covered = $last;
            } elseif ($last > $covered) {
                $spans[count($spans) - 1][1] = $tokens[$last][1] + $tokens[$last][2];
                $covered = $last;
            }
        }

        foreach (array_reverse($spans) as [$start, $end]) {
            $text = substr_replace($text, self::MASK, $start, $end - $start);
        }

        return $text;
    }

    /** Whether something worth reading is left besides masks, articles and punctuation. */
    public static function hasWords(string $masked): bool
    {
        return array_diff(self::words(str_replace(self::MASK, ' ', $masked)), self::ARTICLES, ['de', 'da', 'do', 'e', 'and']) !== [];
    }

    /** @return list<string> */
    private static function words(string $value): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $value, $found);

        return array_map(self::fold(...), $found[0]);
    }

    private static function fold(string $word): string
    {
        return Str::lower(Str::ascii($word));
    }
}
