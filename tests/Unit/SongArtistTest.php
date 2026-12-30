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

it('does not mask an album named after the song, and drops its guests', function (string $title, string $album, string $hint) {
    $song = new Song(['title' => $title, 'artist' => 'Doja Cat', 'album' => $album]);

    expect($song->maskedAlbum())->toBe($hint);
})->with([
    'same name' => ['Kiss Me More', 'Kiss Me More', 'Kiss Me More'],
    'single' => ['Kiss Me More', 'Kiss Me More - Single', 'Kiss Me More'],
    'ep with other case and accents' => ['Bebê', 'BEBE - EP', 'BEBE'],
    'guest in title and album' => ['Kiss Me More (feat. SZA)', 'Kiss Me More (feat. SZA) - Single', 'Kiss Me More'],
    'guest after com' => ['Bebê (com Gusttavo Lima)', 'Bebê (com Gusttavo Lima) - Single', 'Bebê'],
    'brackets that are part of the name' => ['Quit Playing Games (With My Heart)', 'Quit Playing Games (With My Heart)', 'Quit Playing Games (With My Heart)'],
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

it('names the guests beside the artist', function (string $title, string $artist, string $hint) {
    $song = new Song(['title' => $title, 'artist' => $artist]);

    expect($song->artistHint())->toBe($hint);
})->with([
    'feat' => ['2U (feat. Justin Bieber)', 'David Guetta', 'David Guetta (feat. Justin Bieber)'],
    'featuring in square brackets' => ['2U [Featuring Justin Bieber]', 'David Guetta', 'David Guetta (feat. Justin Bieber)'],
    'with' => ['Me Gusta (with Cardi B & Myke Towers)', 'Anitta', 'Anitta (feat. Cardi B & Myke Towers)'],
    'com' => ['Fulana (com Gusttavo Lima)', 'Camilo', 'Camilo (feat. Gusttavo Lima)'],
    'participação' => ['Baile (Participação especial de MC Pupio)', 'Ludmilla', 'Ludmilla (feat. MC Pupio)'],
    'a name with a comma' => ['Outra (feat. Tyler, The Creator)', 'Kali Uchis', 'Kali Uchis (feat. Tyler, The Creator)'],
    'already the artist' => ['Down On Me (feat. 50 Cent)', 'Jeremih & 50 Cent', 'Jeremih & 50 Cent'],
    'already inside the artist' => ['You (feat. Lil Wayne)', 'Lloyd featuring Lil Wayne', 'Lloyd featuring Lil Wayne'],
    'said twice' => ['Din Din Din (Participação especial de MC Pupio e MC Doguinha) [feat. Mc Doguinha & MC Pupio]', 'Ludmilla', 'Ludmilla (feat. MC Pupio e MC Doguinha)'],
    'half already there' => ['Paraíso (feat. Pabllo Vittar & Anitta)', 'Lucas Lucco & Pabllo Vittar', 'Lucas Lucco & Pabllo Vittar (feat. Pabllo Vittar & Anitta)'],
    'part of a song' => ['Another Brick (Part 2)', 'Pink Floyd', 'Pink Floyd'],
    'words that are not a guest' => ['Quit Playing Games (With My Heart)', 'Backstreet Boys', 'Backstreet Boys'],
    'a name inside another' => ['Outra (feat. Ana)', 'Banana', 'Banana (feat. Ana)'],
]);

it('counts a guest of any form as a performer of the song', function (string $title, string $artist) {
    $song = new Song(['title' => $title, 'artist' => $artist]);

    expect($song->sharesArtistWith('Lollipop — Lil Wayne'))->toBeTrue();
})->with([
    'named twice' => ['You (feat. Lil Wayne)', 'Lloyd featuring Lil Wayne'],
    'after with' => ['Me Gusta (with Lil Wayne)', 'Anitta'],
]);

it('counts each guest of a list joined by "e" or "x"', function (string $title, string $guess, bool $shares) {
    $song = new Song(['title' => $title, 'artist' => 'Ludmilla']);

    expect($song->sharesArtistWith("Qualquer — {$guess}"))->toBe($shares);
})->with([
    'first of two' => ['Din Din Din (Participação especial de MC Pupio e MC Doguinha)', 'MC Pupio', true],
    'second of two' => ['Din Din Din (Participação especial de MC Pupio e MC Doguinha)', 'MC Doguinha', true],
    'joined by x' => ['Baile (feat. MC Pupio x MC Doguinha)', 'MC Doguinha', true],
    'nobody there' => ['Baile (feat. MC Pupio e MC Doguinha)', 'Anitta', false],
]);

it('keeps a duo in the artist field whole', function () {
    $song = new Song(['title' => 'Flor', 'artist' => 'Henrique e Juliano']);

    expect($song->sharesArtistWith('Qualquer — Henrique'))->toBeFalse()
        ->and($song->sharesArtistWith('Qualquer — Henrique e Juliano'))->toBeTrue();
});

it('counts a duo that is a guest, guessed as the duo', function () {
    $song = new Song(['title' => 'Flor (feat. Henrique e Juliano)', 'artist' => 'George Henrique & Rodrigo']);

    expect($song->sharesArtistWith('Qualquer — Henrique e Juliano'))->toBeTrue();
});

it('accepts a guess with a hyphen, and one saved with the longer dash', function (string $title, string $artist, string $guess) {
    $song = new Song(['title' => $title, 'artist' => $artist]);

    expect($song->isNamedBy($guess))->toBeTrue();
})->with([
    'hyphen' => ['Dynamite', 'BTS', 'Dynamite - BTS'],
    'longer dash' => ['Dynamite', 'BTS', 'Dynamite — BTS'],
    'hyphen in the title' => ['Battle - Reprise', 'BTS', 'Battle - Reprise - BTS'],
    'hyphen in the artist' => ['Dynamite', 'BTS - Unit', 'Dynamite - BTS - Unit'],
]);

it('reads the artist of a guess written with a hyphen', function () {
    $song = new Song(['title' => 'Dynamite', 'artist' => 'BTS']);

    expect($song->sharesArtistWith('Butter - BTS'))->toBeTrue()
        ->and($song->sharesArtistWith('Butter - Jai Paul'))->toBeFalse();
});

it('recognizes an artist typed alone', function () {
    $song = new Song(['title' => 'Meia Noite', 'artist' => 'Zé Vaqueiro']);

    expect($song->sharesArtistWith('Zé vaqueiro'))->toBeTrue()
        ->and($song->sharesArtistWith('ze vaqueiro'))->toBeTrue()
        ->and($song->sharesArtistWith('Vaqueiro'))->toBeFalse()
        ->and($song->sharesArtistWith('Meia Noite'))->toBeFalse();
});

it('forgives accents, punctuation, spacing and the version', function (string $title, string $guess) {
    expect((new Song(['title' => $title, 'artist' => 'Zé']))->isNamedBy($guess))->toBeTrue();
})->with([
    ['Coração', 'Coracao'],
    ['Ai, Se Eu Te Pego', 'ai se eu te pego'],
    ['Será?', 'Será'],
    ['Meia-Noite', 'meia  noite'],
    ['Meia Noite (Ao Vivo)', 'Meia Noite'],
    ['Envolver (feat. X)', 'Envolver'],
    ['Numb - Live', 'Numb'],
    ['Numb (X Remix)', 'Numb - Zé'],
    ['Coração', 'Coracao - ze'],
]);

it('keeps other songs apart', function (string $title, string $guess) {
    expect((new Song(['title' => $title, 'artist' => 'Zé']))->isNamedBy($guess))->toBeFalse();
})->with([
    ['Heart (With My Soul)', 'Heart'],
    ['Numb (Encore)', 'Numb'],
    ['?', '!'],
    ['Meia Noite', 'Meia'],
]);
