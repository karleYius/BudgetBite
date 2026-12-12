import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { compareMenu, filterMenu, menuPage, stallMenuKey } from '../../resources/js/Pages/Student/catalog.ts';

const catalog = JSON.parse(readFileSync(new URL('../../database/data/student-demo.json', import.meta.url), 'utf8'));
const filters = { search: '', stallId: '', category: null, availableOnly: false, sort: 'price' };
const items = groups => groups.flatMap(group => group.items);

test('the five demo menus contain 90 distinct listings and fourteen portion-matched groups', () => {
    assert.equal(catalog.length, 5);
    assert.ok(catalog.every(stall => stall.items.length === 18));
    assert.equal(new Set(catalog.flatMap(stall => stall.items.map(item => item.id))).size, 90);
    assert.ok(catalog.flatMap(stall => stall.items).filter(item => item.id > 65)
        .every(item => item.description && item.available && item.price > 0));

    const comparable = compareMenu(filterMenu(catalog, filters), 'price')
        .filter(group => group.offers.every(({ item }) => item.id > 40));
    assert.equal(comparable.length, 14);
    for (const { offers } of comparable) {
        assert.ok(new Set(offers.map(({ stall }) => stall.id)).size >= 2);
        assert.equal(new Set(offers.map(({ item }) => item.name)).size, 1);
        assert.equal(new Set(offers.map(({ item }) => item.description)).size, 1);
        assert.ok(new Set(offers.map(({ item }) => item.price)).size >= 2);
    }
});

test('every stall has separate pages with up to nine products and no repeats', () => {
    const groups = filterMenu(catalog, filters);
    const [rice, silog] = groups;
    assert.notEqual(stallMenuKey(rice), stallMenuKey(silog));

    for (const group of groups) {
        const first = menuPage(group.items, 1);
        const last = menuPage(group.items, first.page + 1);
        assert.equal(first.totalPages, 2);
        assert.equal(first.hasPrevious, false);
        assert.equal(first.hasNext, true);
        assert.equal(last.hasPrevious, true);
        assert.equal(last.hasNext, false);
        assert.equal(first.items.length, 9);
        assert.equal(last.items.length, 9);
        assert.deepEqual([...first.items, ...last.items], group.items);
        assert.deepEqual(menuPage(group.items, last.page - 1), first);
        assert.equal(menuPage(group.items, 99).page, last.page);
    }

    const silogPage = menuPage(silog.items, 2);
    const riceNext = menuPage(rice.items, 2);
    assert.equal(menuPage(rice.items, riceNext.page - 1).page, 1);
    assert.deepEqual(menuPage(silog.items, silogPage.page), silogPage);
});

test('filter and stock changes reset only stalls whose product list changes', () => {
    const all = filterMenu(catalog, filters);
    const stocked = filterMenu(catalog, { ...filters, availableOnly: true });
    const affected = all.filter((group, index) => stallMenuKey(group) !== stallMenuKey(stocked[index]));
    assert.ok(affected.length > 0 && affected.length < all.length);
    assert.ok(items(stocked).every(item => item.available));

    const filtered = filterMenu(catalog, { ...filters, search: ' WATER ', stallId: '1', category: 'drinks', availableOnly: true });
    const singlePage = menuPage(filtered[0].items, 2);
    assert.notEqual(stallMenuKey(filtered[0]), stallMenuKey(all[0]));
    assert.deepEqual(singlePage.items.map(item => item.name), ['Bottled water (500 mL)']);
    assert.equal(singlePage.page, 1);
    assert.equal(singlePage.totalPages, 1);
    assert.equal(singlePage.hasPrevious, false);
    assert.equal(singlePage.hasNext, false);
    assert.equal(menuPage(all[0].items.slice(0, 9), 1).totalPages, 1);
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
