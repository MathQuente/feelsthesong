<?php

namespace App\Filament\Resources\Songs\Pages\Concerns;

use App\Support\ItunesLookup;
use Filament\Notifications\Notification;

/** @property array<string, mixed>|null $data */
trait PicksFromItunes
{
    public const ITUNES_PAGE = 20;

    /** How many of the results under the search field are listed. */
    public int $itunesShown = self::ITUNES_PAGE;

    public function showMoreItunes(): void
    {
        $this->itunesShown += self::ITUNES_PAGE;
    }

    /** Called by the results listed under the iTunes search field. */
    public function pickItunes(string $key): void
    {
        if (! preg_match('/^([a-z]{2}):(\d+)$/', $key, $parts)) {
            Notification::make()->danger()->title('Escolha inválida.')->send();

            return;
        }

        $attributes = ItunesLookup::attributesFor((int) $parts[2], $parts[1]);

        if ($attributes === null) {
            Notification::make()->danger()->title('Não consegui buscar essa música no iTunes. Tente de novo.')->send();

            return;
        }

        foreach ([...$attributes, 'itunes_search' => ''] as $field => $value) {
            data_set($this->data, $field, $value);
        }
    }
}
