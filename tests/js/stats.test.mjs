import assert from 'node:assert/strict';
import { test } from 'node:test';
import { computeStats } from '../../resources/js/lib/stats.ts';

const days = ['2026-12-01', '2026-12-02', '2026-12-03'].map((date, i) => ({
    id: i + 1,
    number: i + 1,
    date,
}));

/** A win on each listed day; `live` says it was played on its own date. */
const wins = (ids, live = true) =>
    new Map(
        ids.map((id) => [
            id,
            {
                status: 'won',
                attempts: 0,
                ...(live && { date: days[id - 1].date }),
            },
        ]),
    );

const run = (results) => {
    const { streak, best } = computeStats(days, results);

    return { streak, best };
};

test('nothing played', () => {
    assert.deepEqual(run(new Map()), { streak: 0, best: 0 });
});

test('wins on their own days add up', () => {
    assert.deepEqual(run(wins([1, 2, 3])), { streak: 3, best: 3 });
});

test('past days won later never count, in any order', () => {
    assert.deepEqual(run(wins([3, 2, 1], false)), { streak: 0, best: 0 });
});

test('the open latest day does not break the run', () => {
    assert.deepEqual(run(wins([1, 2])), { streak: 2, best: 2 });
});

test('a skipped day starts the run again', () => {
    assert.deepEqual(run(wins([1, 3])), { streak: 1, best: 1 });
});

test('a loss ends the run and keeps the record', () => {
    const results = wins([1, 2]);
    results.set(3, { status: 'lost', date: days[2].date });

    assert.deepEqual(run(results), { streak: 0, best: 2 });
});
