import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import { useGameState } from '../../resources/js/composables/useGameState.ts';
import { useSkipQueue } from '../../resources/js/lib/skipQueue.ts';

let storage;
let requests;

beforeEach(() => {
    storage = new Map();
    requests = [];
    globalThis.window = {
        localStorage: {
            getItem: (key) => storage.get(key) ?? null,
            setItem: (key, value) => storage.set(key, value),
        },
    };
    globalThis.fetch = (url) =>
        new Promise((resolve, reject) => requests.push({ url, resolve, reject }));
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

async function answer(request, attempts, status = 'playing') {
    request.resolve({
        ok: true,
        status: 200,
        json: async () => ({
            status,
            attempts,
            hints: Array.from({ length: Math.min(attempts, 5) }, () => ({})),
            near: [],
            song: null,
        }),
    });
    await settle();
}

const game = () => useGameState(() => ({ key: 'round', stateUrl: '/state?' }));

async function fail(request) {
    request.reject(new Error('offline'));
    await settle();
}

test('a skip shows before the server answers, and another may follow', async () => {
    const round = game();

    round.skip();
    round.skip();

    assert.equal(round.attempts.value, 2);
    assert.deepEqual(round.guesses.value, [null, null]);
    assert.equal(round.busy.value, false);
    assert.equal(requests.length, 2);

    await answer(requests[0], 1);
    assert.equal(round.attempts.value, 2);
    await answer(requests[1], 2);
    assert.equal(round.hints.value.length, 2);
});

test('a failed skip goes back to what the server confirmed', async () => {
    const round = game();

    round.skip();
    await answer(requests[0], 1);
    round.skip();
    round.skip();
    await fail(requests[2]);

    assert.equal(round.attempts.value, 1);
    assert.deepEqual(round.guesses.value, [null]);
    assert.equal(round.failed.value, true);
});

test('giving up waits for every skip and for the server', async () => {
    const round = game();

    for (let i = 0; i < 6; i++) {
        round.skip();
    }

    assert.equal(requests.length, 5);
    assert.equal(round.attempts.value, 5);
    assert.equal(round.giveUpLocked.value, true);

    await answer(requests[4], 5);
    assert.equal(round.giveUpLocked.value, false);
    round.skip();

    assert.equal(round.attempts.value, 5);
    assert.equal(round.busy.value, true);
});

test('nothing is skipped while a saved round is being restored', async () => {
    storage.set('round', JSON.stringify({ guesses: [null, null] }));
    const round = game();

    round.skip();
    assert.equal(requests.length, 1);

    await fail(requests[0]);
    round.skip();
    assert.equal(requests.length, 1);
});

test('queued skips go one at a time, for the round they were clicked in', async () => {
    const sent = [];
    const queue = useSkipQueue(
        (round) => new Promise((resolve) => sent.push({ round, resolve })),
    );

    queue.skip(3, 0);
    queue.skip(3, 1);
    await settle();

    assert.equal(queue.shown(3, 0), 2);
    assert.equal(queue.shown(4, 0), 0);
    assert.equal(sent.length, 1);

    sent[0].resolve(true);
    await settle();

    assert.equal(queue.shown(3, 1), 2);
    assert.equal(queue.shown(3, 5), 5);
    assert.equal(queue.pending.value, 1);
    assert.deepEqual(sent.map((s) => s.round), [3, 3]);

    sent[1].resolve(true);
    await settle();
    assert.equal(queue.pending.value, 0);
});

test('a refused skip or a new round drops the rest of the queue', async () => {
    const sent = [];
    const queue = useSkipQueue(
        () => new Promise((resolve) => sent.push({ resolve })),
    );

    queue.skip(1, 0);
    queue.skip(1, 1);
    await settle();
    sent[0].resolve(false);
    await settle();

    assert.equal(sent.length, 1);
    assert.equal(queue.shown(1, 0), 0);
    assert.equal(queue.pending.value, 0);

    queue.skip(1, 0);
    queue.skip(1, 1);
    await settle();
    queue.drop();
    sent[1].resolve(true);
    await settle();

    assert.equal(sent.length, 2);
    assert.equal(queue.pending.value, 0);
});
