import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { compareMenu, filterMenu, menuPage } from '../../resources/js/Pages/Student/catalog.ts';

const catalog = JSON.parse(readFileSync(new URL('../../database/data/student-demo.json', import.meta.url), 'utf8'));
const filters = { search: '', stallId: '', category: null, availableOnly: false, sort: 'price' };
const items = groups => groups.flatMap(group => group.items);

test('the five demo menus contain distinct products and eight new comparable groups', () => {
    assert.equal(catalog.length, 5);
    assert.ok(catalog.every(stall => stall.items.length === 13));
    assert.equal(new Set(catalog.flatMap(stall => stall.items.map(item => item.id))).size, 65);

    const comparable = compareMenu(filterMenu(catalog, filters), 'price')
        .filter(group => group.offers.every(({ item }) => item.id > 40));
    assert.equal(comparable.length, 8);
    for (const { offers } of comparable) {
        assert.ok(offers.length >= 2);
        assert.equal(new Set(offers.map(({ item }) => item.name)).size, 1);
        assert.equal(new Set(offers.map(({ item }) => item.description)).size, 1);
        assert.ok(new Set(offers.map(({ item }) => item.price)).size >= 2);
    }
});

test('menu pagination spans stall sections and handles filter and availability changes', () => {
    const groups = filterMenu(catalog, filters);
    const first = menuPage(groups, 1);
    const second = menuPage(groups, first.page + 1);
    const last = menuPage(groups, 99);
    assert.equal(first.totalPages, 8);
    assert.equal(first.hasPrevious, false);
    assert.equal(last.hasNext, false);
    assert.equal(last.page, 8);
    assert.equal(items(first.groups).length, 9);
    assert.equal(items(second.groups).length, 9);
    assert.equal(second.groups.length, 2);
    assert.deepEqual(items(second.groups), items(groups).slice(9, 18));
    assert.deepEqual(menuPage(groups, second.page - 1), first);

    const filtered = filterMenu(catalog, { ...filters, search: ' WATER ', stallId: '1', category: 'drinks', availableOnly: true });
    assert.deepEqual(items(menuPage(filtered, last.page).groups).map(item => item.name), ['Bottled water (500 mL)']);
    assert.equal(menuPage(filtered, last.page).page, 1);
    assert.equal(menuPage(filtered, 1).hasNext, false);
    assert.ok(items(filterMenu(catalog, { ...filters, availableOnly: true })).every(item => item.available));
});

test('comparisons match equivalent portions and identify the lowest in-stock price', () => {
    const water = { ...filters, search: 'bottled water' };
    const matches = compareMenu(filterMenu(catalog, water), 'price');
    assert.equal(matches.length, 2);
    const group = matches.find(({ offers }) => offers[0].item.name === 'Bottled water (500 mL)');
    assert.deepEqual(group.offers.map(({ stall, item }) => [stall.name, item.price]), [
        ['Bahay Ulam (Demo)', 1500], ['Rice & Roots (Demo)', 1600], ['Isla Grill (Demo)', 1700],
    ]);

    const adjusted = structuredClone(catalog);
    const cheapest = adjusted[2].items.find(item => item.name === 'Bottled water (500 mL)');
    cheapest.available = false;
    const after = compareMenu(filterMenu(adjusted, water), 'price').find(({ offers }) => offers[0].item.name === cheapest.name);
    assert.equal(after.lowest, 1600);
    assert.equal(compareMenu(filterMenu(adjusted, { ...water, stallId: '1' }), 'price').length, 0);

    cheapest.description = 'One 250 mL bottle.';
    const equivalent = compareMenu(filterMenu(adjusted, water), 'price').find(({ offers }) => offers[0].item.name === cheapest.name);
    assert.equal(equivalent.offers.length, 2);
});
