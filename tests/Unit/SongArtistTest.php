<?php

use App\Models\Song;

it('matches the artist even when the guess adds or drops a leading article', function (string $guess) {
    $song = new Song(['title' => 'Bebê Vem Me Procurar', 'artist' => 'Barões da Pisadinha']);

    expect($song->sharesArtistWith($guess))->toBeTrue();
})->with([
    'extra article' => 'Outra Música — Os Barões da Pisadinha',
    'same name' => 'Outra Música — Barões da Pisadinha',
    'different case and accents' => 'Outra Música — OS BAROES DA PISADINHA',
]);

it('drops the article from the song side too', function () {
    $song = new Song(['title' => 'Faixa', 'artist' => 'The Weeknd']);

    expect($song->sharesArtistWith('Outra — Weeknd'))->toBeTrue()
        ->and($song->sharesArtistWith('Outra — Os Barões da Pisadinha'))->toBeFalse();
});

it('starts gospel songs 15 seconds in', function (string $genre, int $start) {
    expect((new Song(['genre' => $genre]))->previewStart())->toBe($start);
})->with([
    'christian' => ['Christian', 15],
    'gospel' => ['Gospel', 15],
    'ccm' => ['CCM', 15],
    'rock' => ['Rock', 0],
]);

it('keeps the title out of the album hint', function (string $title, string $album, string $hint) {
    $song = new Song(['title' => $title, 'artist' => 'Doja Cat', 'album' => $album]);

    expect($song->albumHint())->toBe($hint);
})->with([
    'same name' => ['Kiss Me More', 'Kiss Me More', 'Mesmo nome da música'],
    'single' => ['Kiss Me More', 'Kiss Me More - Single', 'Mesmo nome da música'],
    'ep with other case and accents' => ['Bebê', 'BEBE - EP', 'Mesmo nome da música'],
    'guest only in the title' => ['Kiss Me More (feat. SZA)', 'Kiss Me More - Single', 'Mesmo nome da música'],
    'other album' => ['Kiss Me More', 'Planet Her', 'Planet Her'],
]);

it('keeps the game out of the developer and composer hints', function (string $work, string $developer, string $composer, array $shown) {
    $song = new Song([
        'category' => 'games', 'work' => $work, 'artist' => $composer, 'details' => ['developer' => $developer],
    ]);
    $hints = array_column($song->hints(), 'value', 'label');

    expect([$hints['Desenvolvedora'], $hints['Compositor']])->toBe($shown);
})->with([
    'name inside the studio' => ['Sonic the Hedgehog 2', 'Sonic Team', 'Masato Nakamura', ['___ Team', 'Masato Nakamura']],
    'whole name and its series' => ['League of Legends', 'Riot Games', 'Woodkid, Arcane & League of Legends Music', ['Riot Games', 'Woodkid, ___ & ___ Music']],
    'nothing to hide' => ['Hades', 'Supergiant Games', 'Darren Korb', ['Supergiant Games', 'Darren Korb']],
]);

it('keeps the anime out of the character hint', function (string $work, string $character, string $shown) {
    $song = new Song(['category' => 'animes', 'work' => $work, 'artist' => '', 'details' => ['character' => $character]]);

    expect(array_column($song->hints(), 'value', 'label')['Personagem principal'])->toBe($shown);
})->with([
    'nothing to hide' => ['Lycoris Recoil', 'Takina Inoue', 'Takina Inoue'],
    'a word of the title' => ['Sakura Card Captors', 'Sakura Kinomoto', '___ Kinomoto'],
    'the honorific title' => ['Kaguya-sama: Love is War', 'Kaguya Shinomiya', '___ Shinomiya'],
    'nothing left' => ['Frieren', 'Frieren', 'Não informado'],
    'not filled in' => ['Bleach', '', 'Não informado'],
]);
