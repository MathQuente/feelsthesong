<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Room;

/**
 * What a shared link shows. Link preview robots do not run JavaScript, so it is written by the
 * server. It never names a song, an artist or a work: that would be the answer.
 */
class PageMeta
{
    private const DESCRIPTIONS = [
        DailyChallenge::GENERAL => 'Ouça um trecho e adivinhe a música em 6 tentativas.',
        DailyChallenge::ANIMES => 'Ouça a música e adivinhe o anime em 6 tentativas.',
        DailyChallenge::GAMES => 'Ouça a trilha e adivinhe o jogo em 6 tentativas.',
    ];

    private const LABELS = [
        DailyChallenge::GENERAL => 'Música',
        DailyChallenge::ANIMES => 'Animes',
        DailyChallenge::GAMES => 'Games',
    ];

    /** @return array{title: string, description: string, image: string} */
    public static function make(?string $title = null, ?string $description = null, string $image = DailyChallenge::GENERAL): array
    {
        $app = config()->string('app.name');
        $picture = $image === 'sala' || isset(self::LABELS[$image]) ? $image : DailyChallenge::GENERAL;

        return [
            'title' => $title === null ? $app : "{$title} - {$app}",
            'description' => $description ?? self::DESCRIPTIONS[DailyChallenge::GENERAL],
            'image' => url("/brand/og-{$picture}.png"),
        ];
    }

    /**
     * A page of one mode. The general mode goes unnamed.
     *
     * @return array{title: string, description: string, image: string}
     */
    public static function mode(string $title, string $category): array
    {
        $suffix = $category === DailyChallenge::GENERAL ? '' : ' - '.self::LABELS[$category];

        return self::make($title.$suffix, self::DESCRIPTIONS[$category], $category);
    }

    /**
     * The link to one day, which shows one challenge and so may carry its number. A day added before it in
     * the panel moves the numbers.
     *
     * @return array{title: string, description: string, image: string}
     */
    public static function day(string $category, int $number): array
    {
        return self::make(self::LABELS[$category]." #{$number}", self::DESCRIPTIONS[$category], $category);
    }

    /** @return array{title: string, description: string, image: string} */
    public static function room(?Room $room): array
    {
        if ($room === null) {
            return self::make(image: 'sala');
        }

        return self::make(
            RoomView::name($room, $room->seated->firstWhere('id', $room->host_player_id)),
            "Entre com o código {$room->code} e dispute com seus amigos.",
            'sala',
        );
    }
}
