import assert from 'node:assert/strict';
import { test } from 'node:test';
import { recommendationEmptyReason, suggestions } from '../../resources/js/Pages/Student/recommendations.ts';

test('empty suggestions distinguish closed stalls, days off, stock and budget', () => {
    const meal = { id: 1, name: 'Rice meal', category: 'meals', price: 7500, available: true, description: null };
    const open = { id: 1, name: 'Campus Cafe', canRecommend: true, operatingToday: true, status: 'open', items: [meal] };
    const closed = { ...open, canRecommend: false, status: 'after_closing' };
    const soldOut = { ...open, items: [{ ...meal, available: false }] };
    const dayOff = { ...closed, status: 'no_hours_today', operatingToday: false };

    assert.equal(recommendationEmptyReason([closed], null, 10000), 'closed');
    assert.equal(recommendationEmptyReason([{ ...closed, status: 'before_opening' }], null, 10000), 'closed');
    assert.equal(recommendationEmptyReason([{ ...closed, status: 'temporary_closure' }], null, 10000), 'closed');
    assert.equal(recommendationEmptyReason([dayOff], null, 10000), 'no_hours_today');
    assert.equal(recommendationEmptyReason([soldOut, closed], null, 10000), 'stock');
    assert.equal(recommendationEmptyReason([open, closed], null, 5000), 'budget');
    assert.equal(recommendationEmptyReason([{ ...open, items: [{ ...meal, category: 'drinks' }] }, closed], 'meals', 10000), 'closed');
    assert.equal(recommendationEmptyReason([open], 'drinks', 10000), 'stock');
    assert.equal(recommendationEmptyReason([open], 'meals', 7500), null);
});

test('recommendations include breakfast, lunch and dinner foods without a time selection', () => {
    const items = [
        { id: 1, name: 'Fried egg', category: 'meals', price: 1800 },
        { id: 2, name: 'Chicken adobo', category: 'meals', price: 6000 },
        { id: 3, name: 'Grilled fish', category: 'meals', price: 6500 },
        { id: 4, name: 'Turon', category: 'snacks', price: 2000 },
        { id: 5, name: 'Calamansi juice', category: 'drinks', price: 3000 },
        { id: 6, name: 'Sold-out rice', category: 'meals', price: 2000, available: false },
        { id: 7, name: 'Over-budget dish', category: 'meals', price: 10000 },
    ].map(item => ({ available: true, description: null, ...item }));

    const budget = 8500;
    const results = [...suggestions(items, null, budget)];
    assert.deepEqual(results.map(result => result.items.map(item => item.id)), [
        [1], [4], [5], [2], [3], [1, 2], [1, 3],
    ]);
    assert.deepEqual(results.map(result => result.total), [1800, 2000, 3000, 6000, 6500, 7800, 8300]);

    for (const category of ['meals', 'snacks', 'drinks']) {
        assert.deepEqual(
            [...suggestions(items, category, budget)],
            results.filter(result => result.items[0].category === category),
        );
    }
});
