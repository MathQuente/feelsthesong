<?php

namespace App\Support;

/** The "Abertura 2 · Season" text of an anime song, as the three fields the panel edits. */
class OpeningTag
{
    public const OPENING = 'Abertura';

    public const ENDING = 'Encerramento';

    public const TYPES = [self::OPENING => 'Abertura', self::ENDING => 'Ending'];

    /** @return array{opening_type: string|null, opening_number: int|null, opening_note: string|null} */
    public static function split(?string $tag): array
    {
        $found = preg_match('/^('.self::OPENING.'|'.self::ENDING.')(?: (\d+))?(?: · (.+))?$/u', (string) $tag, $parts);

        return [
            'opening_type' => $found ? $parts[1] : null,
            'opening_number' => $found && ($parts[2] ?? '') !== '' ? (int) $parts[2] : null,
            // Text in another shape is kept whole, so saving never loses it.
            'opening_note' => $found ? ($parts[3] ?? null) : ($tag ?: null),
        ];
    }

    public static function join(?string $type, int|string|null $number, ?string $note): ?string
    {
        if (blank($type)) {
            return $note ?: null;
        }

        return $type.(filled($number) ? " {$number}" : '').(filled($note) ? " · {$note}" : '');
    }
}
