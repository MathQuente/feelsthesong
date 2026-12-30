<?php

namespace App\Filament\Resources\Songs\Schemas;

use App\Filament\Resources\Songs\Pages\CreateSong;
use App\Filament\Resources\Songs\Pages\EditSong;
use App\Filament\Resources\Songs\WithdrawFromAired;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\AniListLookup;
use App\Support\AudioClip;
use App\Support\ItunesLookup;
use App\Support\OpeningTag;
use App\Support\PlainText;
use App\Support\VersionPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class SongForm
{
    public static function configure(Schema $schema, string $category): Schema
    {
        $isWork = $category !== DailyChallenge::GENERAL;

        return $schema->components([
            Callout::make('Esta música já está no ar')
                ->description('Mudar título, artista, obra ou apelidos muda o julgamento dos palpites já salvos no navegador de quem jogou. Tirar um apelido é o caso perigoso; acrescentar é seguro.')
                ->warning()
                ->visible(fn (?Song $record): bool => $record?->dailyChallenges()->released()->exists() ?? false)
                ->columnSpanFull(),

            Section::make('Enviar do computador')
                ->description(fn (?Song $record): string => $record?->hasUploadedAudio()
                    ? 'Esta música já tem um áudio enviado. Um arquivo novo substitui o atual.'
                    : 'Para músicas que o iTunes não tem. O jogo guarda só 30 segundos.')
                ->columns(2)
                ->collapsible()
                ->collapsed(fn (?Song $record): bool => ! $record?->hasUploadedAudio())
                ->columnSpanFull()
                ->schema([
                    // The file field starts empty: the original is not kept, only the clip.
                    View::make('filament.song-player')
                        ->visible(fn (?Song $record): bool => $record?->hasUploadedAudio() ?? false)
                        ->viewData(fn (Get $get): array => ['url' => $get('preview_url'), 'title' => 'Trecho atual (30 s)'])
                        ->columnSpanFull(),
                    FileUpload::make('audio_file')
                        ->key(self::fileFieldKey('audio_file'))
                        ->label('Arquivo de áudio')
                        ->helperText('MP3, M4A ou OGG de até 12 MB. O que o arquivo disser sobre a música preenche os campos vazios.')
                        // The server guesses the type from the content, and calls many audio files video or
                        // "application". ffprobe is who decides whether there is sound to cut.
                        ->acceptedFileTypes(['audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'video/mp4', 'application/ogg'])
                        ->validationMessages(['mimetypes' => 'Envie um arquivo MP3, M4A ou OGG.'])
                        ->maxSize(12288)
                        ->storeFiles(false)
                        ->live()
                        ->afterStateUpdated(fn (mixed $state, Get $get, Set $set) => self::fillFromTags($state, $get, $set))
                        ->columnSpanFull(),
                    TextInput::make('audio_start')
                        ->label('Começar no segundo')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->default(0)
                        ->helperText('Onde o trecho de 30 s começa. Use para pular uma introdução.'),
                    FileUpload::make('cover_file')
                        ->key(self::fileFieldKey('cover_file'))
                        ->label('Capa (opcional)')
                        ->helperText('Imagem de até 2 MB. Sem ela, entra a capa padrão.')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->storeFiles(false)
                        ->maxSize(2048),
                ]),

            Section::make('Faixa')->columns(2)->schema([
                TextInput::make('itunes_search')
                    ->label('Buscar no iTunes')
                    ->placeholder('Digite o nome da música ou do artista')
                    ->helperText('Escolha na lista que aparece e o painel preenche áudio, capa, álbum, duração e data.')
                    ->live(debounce: 800)
                    ->afterStateUpdated(fn (CreateSong|EditSong $livewire) => $livewire->itunesShown = $livewire::ITUNES_PAGE)
                    ->dehydrated(false)
                    ->autocomplete(false)
                    ->columnSpanFull(),
                View::make('filament.itunes-results')
                    ->viewData(function (Get $get, ?Song $record, CreateSong|EditSong $livewire) use ($category): array {
                        $results = ItunesLookup::cachedSearch(trim((string) $get('itunes_search')), ItunesLookup::STORES[$category]);
                        // A song registered in its censored take is the same one, unless it is the one being edited.
                        $ids = fn (array $song, string $key) => [(int) substr($key, 3), ...$song['replaces']];
                        $registered = Song::whereIn('itunes_id', collect($results)->flatMap($ids)->all())
                            ->when($record, fn ($songs) => $songs->whereKeyNot($record->getKey()))
                            ->pluck('itunes_id')->all();
                        $taken = collect($results)->filter(fn (array $song, string $key) => array_intersect($ids($song, $key), $registered) !== [])->keys()->all();
                        // The ones already in the catalogue cannot be picked: they go last.
                        $sorted = collect($results)->sortBy(fn (array $song, string $key) => in_array($key, $taken, true));

                        return [
                            'results' => $sorted->take($livewire->itunesShown)->all(),
                            'total' => count($results),
                            'taken' => $taken,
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
                    ->live()
                    ->helperText('Desativada, a música deixa de ser sorteada e agendada, e os dias futuros dela passam para outra. Os que já saíram só mudam se você ligar a chave que aparece abaixo; ficando com ela, ela segue na busca.')
                    ->columnSpanFull(),
                WithdrawFromAired::toggle()
                    ->visible(fn (Get $get, ?Song $record): bool => ! $get('active') && $record !== null && WithdrawFromAired::days([$record->id]) > 0)
                    ->helperText(fn (?Song $record): string => WithdrawFromAired::warning([(int) $record?->id]))
                    ->columnSpanFull(),
                TextInput::make('itunes_id')
                    ->label('Id do iTunes')
                    ->required(self::needsItunes(...))
                    ->numeric()
                    ->unique(ignoreRecord: true),
                TextInput::make('title')->label('Título')->maxLength(255)
                    ->required($category !== DailyChallenge::ANIMES)
                    ->helperText($category === DailyChallenge::ANIMES ? 'Vazio, fica o nome do anime.' : null),
                TextInput::make('artist')
                    ->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')
                    ->required($category !== DailyChallenge::ANIMES)
                    ->maxLength(1000),
                ...self::releaseFields($isWork),
                TextInput::make('length')->label('Duração (s)')->required(self::needsItunes(...))->numeric()->minValue(1),
                TextInput::make('preview_url')->label('Link do áudio')->required(self::needsItunes(...))->rule(self::address())->maxLength(255)->live(onBlur: true)->columnSpanFull(),
                View::make('filament.song-player')
                    ->viewData(fn (Get $get): array => [
                        'url' => $get('preview_url'),
                        'cover' => $get('artwork_url'),
                        'title' => $get('title'),
                    ])
                    ->columnSpanFull(),
                TextInput::make('artwork_url')->label('Link da capa')->rule(self::address())->maxLength(255)->columnSpanFull(),
            ]),

            ...self::workSections($category),
        ]);
    }

    /**
     * The anime or game of a song, shared by the form and the batch import. In a batch the
     * opening is chosen song by song, so it is left out.
     *
     * @return list<Section>
     */
    public static function workSections(string $category, bool $withOpening = true): array
    {
        $isWork = $category !== DailyChallenge::GENERAL;

        return [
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
                ->columns(2)
                ->visible($category === DailyChallenge::ANIMES)
                ->schema([
                    TextInput::make('details.status')->label('Status')->placeholder('Finalizado'),
                    TextInput::make('details.episodes')->label('Episódios')->placeholder('24'),
                    TextInput::make('details.character')->label('Personagem principal')->maxLength(200),
                    ...($withOpening ? [
                        Select::make('opening_type')->label('Tipo')->options(OpeningTag::TYPES),
                        TextInput::make('opening_number')->label('Número')->numeric()->integer()->minValue(1)->placeholder('1'),
                        TextInput::make('opening_note')->label('Temporada ou complemento')->maxLength(200)->columnSpanFull(),
                    ] : []),
                ]),

            Section::make('Detalhes do jogo')
                ->columns(2)
                ->visible($category === DailyChallenge::GAMES)
                ->schema([
                    TextInput::make('details.platforms')->label('Plataformas')->placeholder('PC, PlayStation, Xbox'),
                    TextInput::make('details.developer')->label('Desenvolvedora'),
                ]),
        ];
    }

    /**
     * Album, genre and date of the release. Anime and games never show them, so they only travel
     * along, keeping what iTunes or the file said.
     *
     * @return list<Field>
     */
    private static function releaseFields(bool $isWork): array
    {
        if ($isWork) {
            return [
                Hidden::make('album')->dehydrateStateUsing(fn (?string $state): string => (string) $state),
                Hidden::make('genre')->dehydrateStateUsing(fn (?string $state): string => (string) $state),
                // The date iTunes uses for "unknown".
                Hidden::make('release_date')->dehydrateStateUsing(fn (?string $state): string => $state ?: '1900-01-01'),
            ];
        }

        return [
            TextInput::make('album')->label('Álbum')->required()->maxLength(255)->live(onBlur: true),
            TextInput::make('genre')->label('Gênero do iTunes')->required()->maxLength(255),
            DatePicker::make('release_date')->label('Lançamento')->required()
                ->live(onBlur: true)
                ->hint(fn (Get $get): ?string => implode(' · ', self::yearWarnings($get)) ?: null)
                ->hintColor('warning')
                ->hintIcon(fn (Get $get): ?Heroicon => self::yearWarnings($get) ? Heroicon::OutlinedExclamationTriangle : null),
        ];
    }

    /** @return list<string> */
    private static function yearWarnings(Get $get): array
    {
        return VersionPicker::yearWarnings((string) $get('album'), (string) $get('release_date'));
    }

    /** Fills what is still empty with what the attached file says. */
    private static function fillFromTags(mixed $state, Get $get, Set $set): void
    {
        $file = Arr::first(Arr::wrap($state));

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        foreach (AudioClip::tags($file->getRealPath()) as $field => $value) {
            if (blank($get($field))) {
                $set($field, $value);
            }
        }
    }

    /** A web link, or one of this site's own paths, which an uploaded song uses. */
    private static function address(): \Closure
    {
        return fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
            if (! preg_match('~^/(audio|capa|brand)/[\w.-]+$~', (string) $value) && ! Str::isUrl((string) $value, ['http', 'https'])) {
                $fail('Informe um link válido.');
            }
        };
    }

    private static function needsItunes(Get $get, ?Song $record): bool
    {
        return blank($get('audio_file')) && ! $record?->hasUploadedAudio();
    }

    /** Fills what is still empty from AniList; the opening number it does not have. */
    private static function fillFromAniList(string $name, Get $get, Set $set): void
    {
        $anime = AniListLookup::find($name);

        if ($anime === null) {
            Notification::make()->warning()->title('Não achei esse anime no AniList.')->body('Preencha ano, gêneros, status, episódios e personagem à mão.')->send();

            return;
        }

        $fields = [
            'work_year' => $anime['year'],
            'work_genre' => $anime['genres'],
            'details.status' => $anime['status'],
            'details.episodes' => $anime['episodes'],
            'details.character' => $anime['character'],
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
        $sibling = Song::where('category', $category)->where('work', PlainText::clean($work))->first();

        if ($sibling === null) {
            // A new anime: AniList knows its year, genres, status, episodes and lead.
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

    /**
     * The browser keeps a file it has just sent even after the form is emptied or filled again,
     * so each save draws a new field.
     */
    private static function fileFieldKey(string $name): \Closure
    {
        return fn (object $livewire): string => $name.'-'.($livewire->filesSaved ?? 0);
    }
}
