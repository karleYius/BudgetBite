import type { Category, Item, Stall } from './recommendations';

export type MenuSort = 'price' | 'high' | 'name';
type StallGroup = { stall: Stall; items: Item[] };
type Offer = { stall: Stall; item: Item };

export function filterMenu(stalls: Stall[], filters: {
    search: string; stallId: string; category: Category | null; availableOnly: boolean; sort: MenuSort;
}): StallGroup[] {
    const search = filters.search.trim().toLocaleLowerCase();

    return stalls.filter(stall => !filters.stallId || String(stall.id) === filters.stallId)
        .map(stall => ({
            stall,
            items: stall.items.filter(item => (filters.category === null || item.category === filters.category)
                && (!filters.availableOnly || item.available) && item.name.toLocaleLowerCase().includes(search))
                .sort((a, b) => filters.sort === 'name' ? a.name.localeCompare(b.name)
                    : filters.sort === 'high' ? b.price - a.price : a.price - b.price),
        })).filter(group => group.items.length > 0);
}

export function stallMenuKey({ stall, items }: StallGroup) {
    // Reset this stall's page only when its filtered products or their order change.
    return `${stall.id}:${items.map(item => item.id).join(',')}`;
}

export function menuPage(items: Item[], requestedPage: number) {
    const pageSize = 9;
    const totalPages = Math.max(1, Math.ceil(items.length / pageSize));
    const page = Math.min(Math.max(requestedPage, 1), totalPages);

    return {
        page, totalPages, hasPrevious: page > 1, hasNext: page < totalPages,
        items: items.slice((page - 1) * pageSize, page * pageSize),
    };
}

const normalize = (text: string) => text.trim().replace(/\s+/g, ' ').toLocaleLowerCase();

export function compareMenu(groups: StallGroup[], sort: MenuSort) {
    const matches = new Map<string, Offer[]>();

    for (const { stall, items } of groups) {
        for (const item of items) {
            const key = JSON.stringify([item.category, normalize(item.name), normalize(item.description ?? '')]);
            const offers = matches.get(key) ?? [];
            offers.push({ stall, item });
            matches.set(key, offers);
        }
    }

    return Array.from(matches, ([key, offers]) => {
        const sorted = offers.sort((a, b) => a.item.price - b.item.price || a.stall.name.localeCompare(b.stall.name));
        return { key, offers: sorted, lowest: sorted.find(offer => offer.item.available)?.item.price ?? null };
    }).filter(group => new Set(group.offers.map(({ stall }) => stall.id)).size >= 2)
        .sort((a, b) => {
            if (sort === 'name') return a.offers[0].item.name.localeCompare(b.offers[0].item.name);
            const priceA = a.lowest ?? a.offers[0].item.price;
            const priceB = b.lowest ?? b.offers[0].item.price;
            return sort === 'high' ? priceB - priceA : priceA - priceB;
        });
}
