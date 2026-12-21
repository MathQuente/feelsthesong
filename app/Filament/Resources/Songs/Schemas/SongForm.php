<?php

namespace App\Filament\Resources\Songs\Schemas;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\AniListLookup;
use App\Support\ItunesLookup;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class SongForm
{
    /** The iTunes stores searched for each mode: some openings only exist in the Japanese one. */
    private const STORES = [
        DailyChallenge::GENERAL => ['br', 'us'],
        DailyChallenge::ANIMES => ['br', 'us', 'jp'],
        DailyChallenge::GAMES => ['us'],
    ];

    public static function configure(Schema $schema, string $category): Schema
    {
        $isWork = $category !== DailyChallenge::GENERAL;

        return $schema->components([
            Callout::make('Esta música já está no ar')
                ->description('Mudar título, artista, obra ou apelidos muda o julgamento dos palpites já salvos no navegador de quem jogou. Tirar um apelido é o caso perigoso; acrescentar é seguro.')
                ->warning()
                ->visible(fn (?Song $record): bool => $record?->dailyChallenges()->released()->exists() ?? false)
                ->columnSpanFull(),

            Section::make('Faixa')->columns(2)->schema([
                TextInput::make('itunes_search')
                    ->label('Buscar no iTunes')
                    ->placeholder('Digite o nome da música ou do artista')
                    ->helperText('Escolha na lista que aparece e o painel preenche áudio, capa, álbum, duração e data.')
                    ->live(debounce: 800)
                    ->dehydrated(false)
                    ->autocomplete(false)
                    ->columnSpanFull(),
                View::make('filament.itunes-results')
                    ->viewData(function (Get $get) use ($category): array {
                        $results = ItunesLookup::cachedSearch(trim((string) $get('itunes_search')), self::STORES[$category]);

                        return [
                            'results' => $results,
                            'taken_ids' => Song::whereIn('itunes_id', array_map(fn (string $key) => (int) substr($key, 3), array_keys($results)))->pluck('itunes_id')->all(),
                        ];
                    })
                    ->visible(fn (Get $get): bool => mb_strlen(trim((string) $get('itunes_search'))) >= 2)
                    ->columnSpanFull(),
                TextInput::make('itunes_url')
                    ->label('Ou cole o link da música')
                    ->placeholder('Link da música no Apple Music ou id do iTunes')
                    ->helperText('Só se a busca não achar. O link é só lido, nunca aberto.')
                    ->dehydrated(false)
                    ->columnSpanFull()
                    ->suffixAction(
                        Action::make('lookup')
                            ->label('Buscar')
                            ->icon(Heroicon::OutlinedMagnifyingGlass)
                            ->action(fn (Get $get, Set $set) => self::fillFromLink((string) $get('itunes_url'), $set)),
                    ),
                Toggle::make('active')
                    ->label('Ativa')
                    ->default(true)
                    ->helperText('Desativada, a música sai da busca e da agenda. Os dias futuros dela passam para outra música ainda sem dia; os que já foram ao ar ficam.')
                    ->columnSpanFull(),
                TextInput::make('itunes_id')
                    ->label('Id do iTunes')
                    ->required()
                    ->numeric()
                    ->unique(ignoreRecord: true),
                TextInput::make('title')->label('Título')->required()->maxLength(255),
                TextInput::make('artist')
                    ->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')
                    ->required()
                    ->maxLength(1000),
                TextInput::make('album')->label('Álbum')->required()->maxLength(255),
                TextInput::make('genre')->label('Gênero do iTunes')->required()->maxLength(255),
                TextInput::make('length')->label('Duração (s)')->required()->numeric()->minValue(1),
                DatePicker::make('release_date')->label('Lançamento')->required(),
                TextInput::make('preview_url')->label('Link do áudio')->required()->url()->maxLength(255)->live(onBlur: true)->columnSpanFull(),
                View::make('filament.song-player')
                    ->viewData(fn (Get $get): array => [
                        'url' => $get('preview_url'),
                        'cover' => $get('artwork_url'),
                        'title' => $get('title'),
                    ])
                    ->columnSpanFull(),
                TextInput::make('artwork_url')->label('Link da capa')->url()->maxLength(255)->columnSpanFull(),
            ]),

            Section::make('Obra')
                ->description('O anime ou o jogo a que a música pertence.')
                ->columns(2)
                ->visible($isWork)
                ->schema([
                    TextInput::make('work')
                        ->label('Nome')
                        ->required($isWork)
                        ->maxLength(255)
                        ->helperText($category === DailyChallenge::ANIMES ? 'Anime que já existe: copia os dados dele. Anime novo: busca no AniList.' : 'Escolha uma obra que já existe para copiar franquia, ano, gêneros e detalhes.')
                        ->datalist(fn (): array => Song::where('category', $category)->whereNotNull('work')->distinct()->orderBy('work')->pluck('work')->all())
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => self::copyFromWork($category, (string) $state, $get, $set)),
                    TextInput::make('franchise')->label('Franquia')->helperText('Séries da mesma franquia ficam amarelas no jogo.')->maxLength(255),
                    TagsInput::make('work_aliases')->label('Outros nomes')->helperText('Também vencem o palpite e aparecem na busca.')->columnSpanFull(),
                    TextInput::make('work_year')->label('Ano')->numeric()->minValue(1950)->maxValue(2100),
                    TextInput::make('work_genre')->label('Gêneros')->maxLength(255),
                ]),

            Section::make('Detalhes do anime')
                ->columns(3)
                ->visible($category === DailyChallenge::ANIMES)
                ->schema([
                    TextInput::make('details.status')->label('Status')->placeholder('Finalizado'),
                    TextInput::make('details.episodes')->label('Episódios')->placeholder('24'),
                    TextInput::make('details.opening')->label('Abertura')->placeholder('Abertura 1'),
                ]),

            Section::make('Detalhes do jogo')
                ->columns(2)
                ->visible($category === DailyChallenge::GAMES)
                ->schema([
                    TextInput::make('details.platforms')->label('Plataformas')->placeholder('PC, PlayStation, Xbox'),
                    TextInput::make('details.developer')->label('Desenvolvedora'),
                ]),
        ]);
    }

    /** Fills what is still empty from AniList; the opening number it does not have. */
    private static function fillFromAniList(string $name, Get $get, Set $set): void
    {
        $anime = AniListLookup::find($name);

        if ($anime === null) {
            Notification::make()->warning()->title('Não achei esse anime no AniList.')->body('Preencha ano, gêneros, status e episódios à mão.')->send();

            return;
        }

        $fields = [
            'work_year' => $anime['year'],
            'work_genre' => $anime['genres'],
            'details.status' => $anime['status'],
            'details.episodes' => $anime['episodes'],
            'work_aliases' => array_values(array_diff($anime['aliases'], [$name])),
        ];

        foreach ($fields as $field => $value) {
            if (blank($get($field))) {
                $set($field, $value);
            }
        }
    }

    /** Fills what is still empty from another song of the same anime or game. */
    private static function copyFromWork(string $category, string $work, Get $get, Set $set): void
    {
        $sibling = Song::where('category', $category)->where('work', $work)->first();

        if ($sibling === null) {
            // A new anime: AniList knows its year, genres, status and episodes.
            if ($category === DailyChallenge::ANIMES && mb_strlen(trim($work)) >= 2) {
                self::fillFromAniList(trim($work), $get, $set);
            }

            return;
        }

        $fields = [
            'franchise' => $sibling->franchise,
            'work_aliases' => $sibling->work_aliases,
            'work_year' => $sibling->work_year,
            'work_genre' => $sibling->work_genre,
            ...collect($sibling->details ?? [])->except('opening')->mapWithKeys(fn ($value, $key) => ["details.{$key}" => $value])->all(),
        ];

        foreach ($fields as $field => $value) {
            if (blank($get($field))) {
                $set($field, $value);
            }
        }
    }

    private static function fillFromLink(string $input, Set $set): void
    {
        $parsed = ItunesLookup::parse($input);

        if ($parsed === null) {
            Notification::make()->danger()->title('Cole o link de uma música (com ?i=) ou o id do iTunes.')->send();

            return;
        }

        self::fillFromItunes($parsed, $set);
    }

    /** @param  array{id: int, country: string}  $parsed */
    private static function fillFromItunes(array $parsed, Set $set): void
    {
        $attributes = ItunesLookup::attributesFor($parsed['id'], $parsed['country']);

        if ($attributes === null) {
            Notification::make()->danger()->title('Não achei essa música nessa loja do iTunes. Tente de novo ou use a busca.')->send();

            return;
        }

        foreach ($attributes as $field => $value) {
            $set($field, $value);
        }
    }
}
