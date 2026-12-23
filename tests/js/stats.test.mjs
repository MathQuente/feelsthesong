import assert from 'node:assert/strict';
import { test } from 'node:test';
import { computeStats, TITLES } from '../../resources/js/lib/stats.ts';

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

const round = (genre) =>
    new Map([[1, { status: 'won', attempts: 0, genre, date: days[0].date }]]);

test('a work counts in each of its genres, and as one game', () => {
    for (const mode of ['animes', 'games']) {
        const stats = computeStats(days, round('Ação,  Aventura, Comédia,'), mode);

        assert.deepEqual(
            stats.genres.map((g) => [g.name, g.played, g.rate]),
            [
                ['Ação', 1, 100],
                ['Aventura', 1, 100],
                ['Comédia', 1, 100],
            ],
        );
        assert.equal(stats.played, 1);
    }
});

test('a song genre is never split', () => {
    const { genres } = computeStats(days, round('Folk, World, & Country'));

    assert.deepEqual(
        genres.map((g) => g.name),
        ['Folk, World, & Country'],
    );
});

test('each mode has fifty titles of its own, one every five wins', () => {
    const names = Object.values(TITLES).flatMap((list) => list.map((t) => t.name));

    assert.deepEqual(Object.keys(TITLES), ['geral', 'animes', 'games']);
    assert.equal(names.length, 150);
    assert.equal(new Set(names.map((n) => n.toLowerCase())).size, 150);

    for (const list of Object.values(TITLES)) {
        assert.deepEqual(
            list.map((t) => t.from),
            list.map((_, i) => 5 * (i + 1)),
        );
    }
});

test('the title comes from the ladder of the mode', () => {
    const many = Array.from({ length: 245 }, (_, i) => ({
        id: i + 1,
        number: i + 1,
        date: `${i}`,
    }));
    const results = new Map(many.map((d) => [d.id, { status: 'won' }]));
    const title = (mode, count) =>
        computeStats(many.slice(0, count), results, mode).title?.name ?? null;

    assert.equal(title('games', 4), null);
    assert.equal(title('games', 245), 'Deus Gamer');
    assert.equal(title('animes', 5), 'Primeiro episódio');
    assert.equal(title('geral', 5), 'Ouvinte curioso');
});
