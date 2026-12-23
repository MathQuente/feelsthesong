<?php

use App\Models\Song;
use App\Support\VersionPicker;

function pickerSong(array $attributes = []): Song
{
    return (new Song)->forceFill($attributes + [
        'itunes_id' => 1, 'title' => 'Chão de Giz', 'artist' => 'Zé Ramalho', 'album' => 'Zé Ramalho', 'length' => 285,
    ]);
}

function deezerTrack(string $title, string $artist, string $album, int $length, int $rank): array
{
    return ['title' => $title, 'artist' => ['name' => $artist], 'album' => ['title' => $album], 'duration' => $length, 'rank' => $rank];
}

function storeTrack(int $id, string $album, int $length, array $attributes = []): array
{
    return $attributes + [
        'trackId' => $id, 'trackName' => 'Chão de Giz', 'artistName' => 'Zé Ramalho', 'collectionName' => $album,
        'trackTimeMillis' => $length * 1000, 'releaseDate' => '1997-01-01', 'previewUrl' => 'https://a.apple.com/p',
    ];
}

it('keeps only this song by this artist, the most played first', function () {
    $found = VersionPicker::candidates(pickerSong(), [
        deezerTrack('Chão de Giz', 'Zé Ramalho', 'Box', 285, 100),
        deezerTrack('Chão de Giz (Remasterizado)', 'Zé Ramalho', 'Antologia Acústica', 271, 700),
        deezerTrack('Chão de Giz', 'Zé Ramalho Cover', 'Tributo', 285, 900),
        deezerTrack('Avôhai', 'Zé Ramalho', 'Box', 285, 900),
        deezerTrack('Chão de Giz (Instrumental)', 'Zé Ramalho', 'Box', 285, 900),
        deezerTrack('Chão de Giz (Remix)', 'Zé Ramalho', 'Box', 285, 900),
    ]);

    expect(array_column($found, 'rank'))->toBe([700, 100]);
});

it('never targets a live take, but says when one leads', function () {
    $song = pickerSong();
    $found = VersionPicker::candidates($song, [
        deezerTrack('Chão de Giz Ao Vivo', 'Zé Ramalho', 'O Grande Encontro', 288, 900),
        deezerTrack('Chão de Giz', 'Zé Ramalho', 'Zé Ramalho 2005 (Ao Vivo)', 299, 800),
        deezerTrack('Chão de Giz', 'Zé Ramalho', 'Antologia Acústica', 271, 700),
        deezerTrack('Chão de Giz', 'Zé Ramalho', 'Box', 285, 400),
    ]);
    $target = VersionPicker::target($song, $found);

    expect($target['target']['album'])->toBe('Antologia Acústica')
        ->and($target['current_rank'])->toBe(400)
        ->and($target['live_leads'])->toBeTrue();
});

it('matches a featured song by its main artist', function () {
    $song = pickerSong(['title' => 'Titanium (feat. Sia)', 'artist' => 'David Guetta, Sia']);

    expect(VersionPicker::candidates($song, [deezerTrack('Titanium', 'David Guetta', 'Nothing but the Beat', 245, 1)]))->toHaveCount(1);
});

it('picks the remaster first, then the album that does not name the artist', function () {
    $song = pickerSong();
    $target = ['title' => 'Chão de Giz', 'artist' => 'Zé Ramalho', 'album' => 'Zé Ramalho Sucessos', 'length' => 285];
    $named = storeTrack(2, 'Zé Ramalho Sucessos', 285);
    $clean = storeTrack(3, 'Cidades e Lendas', 286);
    $remaster = storeTrack(4, 'Zé Ramalho (Remastered)', 284);

    expect(VersionPicker::track($song, [$named, $clean, $remaster], $target)['trackId'])->toBe(4)
        ->and(VersionPicker::track($song, [$named, $clean], $target)['trackId'])->toBe(3)
        ->and(VersionPicker::track($song, [storeTrack(8, 'Anthology 3 (Remastered)', 285)], $target))->toBeNull()
        ->and(VersionPicker::track($song, [storeTrack(5, 'Box', 200)], $target))->toBeNull()
        ->and(VersionPicker::track($song, [storeTrack(6, 'Box', 285, ['artistName' => 'Fagner'])], $target))->toBeNull()
        ->and(VersionPicker::track($song, [storeTrack(7, 'Box (Ao Vivo)', 285)], $target))->toBeNull();
});

it('replaces the same recording only for a remaster or an album that keeps the artist secret', function () {
    $song = pickerSong(['album' => 'Cidades e Lendas']);

    expect(VersionPicker::improves($song, storeTrack(2, 'Outra Coletânea', 285)))->toBeFalse()
        ->and(VersionPicker::improves($song, storeTrack(1, 'Cidades e Lendas (Remastered)', 285)))->toBeFalse()
        ->and(VersionPicker::improves($song, storeTrack(2, 'Cidades (Remastered)', 285)))->toBeTrue()
        ->and(VersionPicker::improves($song, storeTrack(2, 'Antologia Acústica', 271)))->toBeTrue()
        // An acoustic take of the same length is still another recording.
        ->and(VersionPicker::improves($song, storeTrack(2, 'Antologia Acústica', 285)))->toBeTrue()
        ->and(VersionPicker::improves(pickerSong(['album' => 'Zé Ramalho Sucessos']), storeTrack(2, 'Cidades e Lendas', 285)))->toBeTrue();
});

it('doubts a narrow lead, a current version Deezer does not know and a crowd', function () {
    $song = pickerSong();
    $other = storeTrack(2, 'Antologia Acústica', 271);

    expect(VersionPicker::doubts($song, $other, 700, 300))->toBe([])
        ->and(VersionPicker::doubts($song, $other, 700, 680))->toBe(['popularidade quase igual'])
        ->and(VersionPicker::doubts($song, $other, 700, null))->toBe(['a versão atual não foi achada no Deezer'])
        ->and(VersionPicker::doubts($song, storeTrack(2, 'Acústico MTV', 271), 700, 300))->toBe(['acústico que pode ter plateia']);
});

it('takes "remastered" out of a name and nothing else', function (string $title, string $clean) {
    expect(Song::withoutRemaster($title))->toBe($clean);
})->with([
    ['Africa (Remastered)', 'Africa'],
    ['Africa (2011 Remaster)', 'Africa'],
    ['Africa - Remastered 2009', 'Africa'],
    ['Tempo Perdido [Remasterizado]', 'Tempo Perdido'],
    ['Under Pressure (feat. David Bowie) [Remastered]', 'Under Pressure (feat. David Bowie)'],
    ['Lua de Cristal - Ao Vivo', 'Lua de Cristal - Ao Vivo'],
    ['Remastered', 'Remastered'],
]);

it('accepts a guess carrying the name from before it was cleaned', function () {
    expect(pickerSong(['title' => 'Africa'])->isNamedBy('Africa (Remastered) — Toto'))->toBeTrue()
        ->and(pickerSong(['title' => 'Africa (Remastered)'])->isNamedBy('africa'))->toBeTrue();
});

it('still turns acoustic takes away unless asked', function () {
    expect(Song::isAlternateVersion('Flor (Acústico)'))->toBeTrue()
        ->and(Song::isAlternateVersion('Flor (Acústico)', '', true))->toBeFalse()
        ->and(Song::isAlternateVersion('Flor (Live)', '', true))->toBeTrue();
});

it('keeps brackets that only contain a tag inside another word', function (string $title) {
    expect(VersionPicker::baseTitle($title))->not->toBe(VersionPicker::baseTitle('Hold On'));
})->with(['Hold On (Monochrome)', 'Hold On (Olive)', 'Hold On (Conversation)', 'Hold On (Bonuses)', 'Hold On (Comet)']);

it('still drops the version tags', function (string $title) {
    expect(VersionPicker::baseTitle($title))->toBe('hold on');
})->with(['Hold On (With Ana)', 'Hold On (Com Ana)', 'Hold On (feat. Ana)', 'Hold On (Part. Ana)', 'Hold On - Remastered 2009', 'Hold On (Ao Vivo)']);
