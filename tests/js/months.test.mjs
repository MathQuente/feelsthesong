import assert from 'node:assert/strict';
import { test } from 'node:test';
import { monthsOfYear, yearsOf } from '../../resources/js/lib/months.ts';

const months = ['2020-11', '2022-02', '2022-12'];

test('lists only the years that have a month, in order', () => {
    assert.deepEqual(yearsOf(months), [2020, 2022]);
    assert.deepEqual(yearsOf([]), []);
    assert.deepEqual(yearsOf(['2026-12']), [2026]);
});

test('gives twelve months, pointing each at its place among those with a day', () => {
    const grid = monthsOfYear(months, 2022);

    assert.equal(grid.length, 12);
    assert.deepEqual(grid.map((month) => month.index), [-1, 1, -1, -1, -1, -1, -1, -1, -1, -1, -1, 2]);
    assert.equal(grid[0].name, 'Janeiro');
    assert.equal(grid[11].name, 'Dezembro');
    assert.equal(monthsOfYear(months, 2021).every((month) => month.index === -1), true);
});
