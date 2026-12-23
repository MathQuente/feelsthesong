<?php

namespace App\Filament\Resources\DailyChallenges\Schemas;

use App\Models\Song;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class DailyChallengeForm
{
    public static function configure(Schema $schema, string $category): Schema
    {
        return $schema->components([
            DatePicker::make('date')
                ->label('Dia')
                ->required()
                ->minDate(today()->addDay())
                ->helperText('Só dias a partir de amanhã: o que já foi ao ar não muda.')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('category', $category))
                ->validationMessages(['unique' => 'Este modo já tem um desafio nesse dia.']),
            Select::make('song_id')
                ->label('Música')
                ->required()
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => self::search($category, $search))
                ->getOptionLabelUsing(fn ($value): ?string => ($song = Song::whereKey($value)->first()) ? self::label($song) : null)
                ->rules([
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($category) {
                        if (! Song::playable($category)->whereKey($value)->exists()) {
                            $fail('Esta música é de outro modo ou está fora do jogo (faltam dados).');
                        }
                    },
                ])
                // Days gone by do not count: a song may have come back after its first.
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where(fn ($days) => $days->whereDate('date', '>=', today())))
                ->validationMessages(['unique' => 'Esta música já tem um dia marcado.'])
                ->helperText('Só músicas completas deste modo, que ainda não têm dia.'),
        ])->columns(1);
    }

    /**
     * Songs of the mode that still have no day, matching the title, work or artist.
     *
     * @return array<int, string>
     */
    public static function search(string $category, string $term): array
    {
        return Song::playable($category)->whereDoesntHave('dailyChallenges')
            ->matching(['title', 'work', 'artist'], $term)
            ->limit(50)->get()
            ->mapWithKeys(fn (Song $song) => [$song->id => self::label($song)])->all();
    }

    public static function label(Song $song): string
    {
        return ($song->work ? "{$song->work}: " : '').$song->title.($song->artist === '' ? '' : " — {$song->artist}");
    }
}
