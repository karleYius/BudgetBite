import assert from 'node:assert/strict';
import { test } from 'node:test';
import { suggestions } from '../../resources/js/Pages/Student/recommendations.ts';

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
