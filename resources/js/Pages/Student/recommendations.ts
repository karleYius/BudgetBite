export const categories = ['meals', 'snacks', 'drinks'] as const;
export type Category = (typeof categories)[number];
export type Item = { id: number; name: string; category: Category; price: number; available: boolean; description: string | null };
export type Stall = { id: number; name: string; canRecommend: boolean; items: Item[] };
export type Suggestion = { items: Item[]; total: number };

export function fittingDrinks(stall: Stall, remaining: number): Item[] {
    return stall.items.filter(item => item.category === 'drinks' && item.available && item.price > 0 && item.price <= remaining)
        .sort((a, b) => a.price - b.price);
}

// Expanding a combination only with later items prevents duplicate permutations.
// A min-heap returns the cheapest results without enumerating every possible subset.
export function* suggestions(items: Item[], category: Category, budget: number): Generator<Suggestion> {
    const options = items.filter(item => item.available && item.category === category && item.price > 0 && item.price <= budget)
        .sort((a, b) => a.price - b.price || a.id - b.id);
    type Candidate = Suggestion & { last: number };
    const heap: Candidate[] = [];
    const push = (entry: Candidate) => {
        let i = heap.length;
        heap.push(entry);
        while (i > 0) {
            const parent = Math.floor((i - 1) / 2);
            if (heap[parent].total <= entry.total) break;
            heap[i] = heap[parent];
            i = parent;
        }
        heap[i] = entry;
    };
    options.forEach((item, last) => push({ items: [item], total: item.price, last }));

    while (heap.length) {
        const current = heap[0];
        const tail = heap.pop()!;
        if (heap.length) {
            let i = 0;
            while (i * 2 + 1 < heap.length) {
                let child = i * 2 + 1;
                if (heap[child + 1] && heap[child + 1].total < heap[child].total) child++;
                if (tail.total <= heap[child].total) break;
                heap[i] = heap[child];
                i = child;
            }
            heap[i] = tail;
        }
        yield { items: current.items, total: current.total };
        if (category === 'drinks') continue;
        for (let last = current.last + 1; last < options.length; last++) {
            const item = options[last];
            const total = current.total + item.price;
            if (total > budget) break;
            push({ items: [...current.items, item], total, last });
        }
    }
}
