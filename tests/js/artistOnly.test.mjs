import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isArtistOnly, isRepeated } from '../../resources/js/lib/artistOnly.ts';

const tracks = [
    { title: 'Meia Noite', artist: 'Zé Vaqueiro' },
    { title: 'Faixa', artist: 'Anitta & The Weeknd' },
    { title: 'Skank', artist: 'Skank' },
];

test('an artist alone is blocked', () => {
    for (const guess of ['Zé vaqueiro', ' ze vaqueiro ', 'Weeknd']) {
        assert.equal(isArtistOnly(guess, tracks), true, guess);
    }
});

test('songs and partial names go through', () => {
    for (const guess of [
        'Meia Noite',
        'Meia Noite - Zé Vaqueiro',
        'Vaqueiro',
        'Skank',
    ]) {
        assert.equal(isArtistOnly(guess, tracks), false, guess);
    }
});

test('a repeated guess is seen whatever the accents and signs', () => {
    const previous = ['Coração - Zé', null];

    assert.equal(isRepeated('coracao  ze', previous), true);
    assert.equal(isRepeated('Outra', previous), false);
});
