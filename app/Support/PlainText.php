<?php

namespace App\Support;

use Normalizer;

/** Text as a keyboard writes it, so that what a player types finds what the stores sent. */
class PlainText
{
    public static function clean(string $value): string
    {
        // NFC only: NFKC would also rewrite the wide characters that are part of Japanese names.
        $composed = Normalizer::normalize($value, Normalizer::FORM_C);

        if ($composed === false) {
            return $value;
        }

        $composed = strtr($composed, ['‘' => "'", '’' => "'", 'ʼ' => "'", '´' => "'", '“' => '"', '”' => '"']);

        return trim((string) preg_replace('/\s+/u', ' ', $composed));
    }
}
