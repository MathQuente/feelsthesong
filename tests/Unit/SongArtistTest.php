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
