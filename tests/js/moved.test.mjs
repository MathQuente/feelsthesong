import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import { adoptResult } from '../../resources/js/composables/useGameState.ts';

let storage;

const key = (id) => `guess-the-audio:result:${id}`;
const save = (id, round) => storage.set(key(id), JSON.stringify(round));
const read = (id) => JSON.parse(storage.get(key(id)) ?? 'null');
const won = { guesses: ['a'], status: 'won', v: 2 };
const day = (was) => ({ id: 10, date: '2026-12-05', was });

beforeEach(() => {
    storage = new Map();
    globalThis.window = {
        localStorage: {
            getItem: (k) => storage.get(k) ?? null,
            setItem: (k, value) => storage.set(k, value),
            removeItem: (k) => storage.delete(k),
        },
    };
});

test('moves the result to the new day, which it counts as played on', () => {
    save(1, { ...won, date: '2026-12-01' });
    adoptResult(day([1]));

    assert.deepEqual(read(10), { ...won, date: '2026-12-05' });
    assert.equal(read(1), null);
});

test('keeps a late result late', () => {
    save(1, won);
    adoptResult(day([1]));

    assert.deepEqual(read(10), won);
});

test('does not write over a result of the day itself', () => {
    save(1, won);
    save(10, { guesses: ['b'], status: 'lost' });
    adoptResult(day([1]));

    assert.equal(read(10).status, 'lost');
    assert.notEqual(read(1), null);
});

test('takes the newest result and leaves the others', () => {
    save(1, { guesses: ['old'] });
    save(3, { guesses: ['new'] });
    adoptResult(day([1, 3, 7]));

    assert.deepEqual(read(10).guesses, ['new']);
    assert.notEqual(read(1), null);
    assert.equal(read(3), null);
});

test('does nothing without former days or a saved result', () => {
    adoptResult(day(undefined));
    adoptResult(day([]));
    adoptResult(day([1]));

    assert.equal(storage.size, 0);
});

test('keeps the old result when the storage is full', () => {
    save(1, won);
    window.localStorage.setItem = () => {
        throw new Error('full');
    };
    adoptResult(day([1]));

    assert.deepEqual(read(1), won);
});
