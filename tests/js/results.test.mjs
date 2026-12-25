import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import { useGameState } from '../../resources/js/composables/useGameState.ts';

let storage;
let answer;
let ended;

const settle = () => new Promise((resolve) => setImmediate(resolve));
const state = (status) => ({
    status,
    attempts: 0,
    near: [],
    hints: [],
    song: null,
});
const play = () =>
    useGameState(() => ({
        key: 'round',
        stateUrl: '/play/1/state?',
        onEnded: (guesses) => ended.push(guesses),
    }));

beforeEach(() => {
    storage = new Map();
    ended = [];
    answer = 'playing';
    globalThis.window = {
        localStorage: {
            getItem: (k) => storage.get(k) ?? null,
            setItem: (k, value) => storage.set(k, value),
            removeItem: (k) => storage.delete(k),
        },
    };
    globalThis.fetch = async () => ({
        ok: true,
        status: 200,
        json: async () => state(answer),
    });
});

for (const status of ['won', 'lost']) {
    test(`reports a round ${status} while being played`, async () => {
        const game = play();
        answer = status;
        game.submit('a');
        await settle();

        assert.deepEqual(ended, [['a']]);
    });
}

test('says nothing while the round is open', async () => {
    play().submit('a');
    await settle();

    assert.deepEqual(ended, []);
});

test('says nothing about a saved round being restored', async () => {
    storage.set('round', JSON.stringify({ guesses: ['a'] }));
    answer = 'won';
    play();
    await settle();

    assert.deepEqual(ended, []);
});

for (const status of ['won', 'lost']) {
    test(`says nothing when another tab already ${status} the round`, async () => {
        const game = play();
        storage.set('round', JSON.stringify({ guesses: ['b'], status }));
        answer = 'won';
        game.submit('a');
        await settle();

        assert.deepEqual(ended, []);
    });
}
