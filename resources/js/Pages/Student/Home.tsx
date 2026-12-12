import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Cookie, CupSoda, Search, Store, Utensils } from 'lucide-react';
import { createElement, FormEvent, useEffect, useState } from 'react';
import heroImage from './budgetbite-hero.jpg';
import { compareMenu, filterMenu, menuPage, type MenuSort } from './catalog';
import { categories, Category, fittingDrinks, Item, recommendationEmptyReason, Stall, Suggestion, suggestions } from './recommendations';

const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 0, maximumFractionDigits: 2 });
const money = (cents: number) => peso.format(cents / 100);
const labels: Record<Category, string> = { meals: 'Meals', snacks: 'Snacks', drinks: 'Drinks' };
const categoryIcons = { meals: Utensils, snacks: Cookie, drinks: CupSoda };
const tabs = ['Browse Menu', 'Meal Suggestions', 'Compare Prices'] as const;
const primary = 'rounded-lg bg-[#722F37] px-4 py-2.5 font-semibold text-white hover:bg-[#58232a] disabled:opacity-50';
const secondary = 'rounded-lg border border-[#722F37]/30 px-4 py-2.5 font-semibold text-[#722F37] hover:bg-[#EFDFBB] disabled:opacity-50';
const field = 'w-full rounded-lg border-[#722F37]/25 bg-white text-[#32201e] focus:border-[#722F37] focus:ring-[#722F37]';
const panel = 'rounded-2xl border border-[#722F37]/15 bg-[#fffaf0] p-5 sm:p-7';
const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const nextOpeningFormat = new Intl.DateTimeFormat('en-PH', {
    weekday: 'long', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila',
});
const emptyMessages = {
    no_stalls: 'No stalls are listed right now.',
    no_hours_today: 'No stalls are scheduled to operate today. Check their operating hours below.',
    closed: 'All stalls are currently closed. Please visit again during their operating hours.',
    unavailable: 'No stalls can take recommendations right now. Check the stall status below.',
    budget: 'Stalls are open, but no food combinations fit this budget.',
    stock: 'Stalls are open, but none have available food in this selection. Try another category or check back later.',
};

function StallStatus({ stall }: { stall: Stall }) {
    if (stall.canRecommend) return null;
    return <span className="rounded-full bg-[#EFDFBB] px-2.5 py-1 font-sans text-xs font-semibold text-[#722F37]">
        {stall.status === 'unavailable' ? 'Unavailable' : 'Closed'}
    </span>;
}

function StallHours({ stall }: { stall: Stall }) {
    if (!stall.hours) return null;
    const schedules = new Map<string, string[]>();
    for (const window of stall.hours) {
        const range = `${window.opensAt.slice(0, 5)}–${window.closesAt.slice(0, 5)}`;
        const days = schedules.get(range) ?? [];
        days.push(weekdays[window.day - 1]);
        schedules.set(range, days);
    }
    const closureNotes = {
        before_opening: 'Not open yet today.',
        between_hours: 'Closed between operating hours.',
        after_closing: 'Operating hours have ended for today.',
        temporary_closure: 'Temporarily closed by the stall.',
        no_hours_today: 'No operating hours scheduled today.',
    };
    const note = stall.status && stall.status !== 'open' && stall.status !== 'unavailable' ? closureNotes[stall.status] : null;
    return <div className="mb-4 space-y-1 text-sm">
        {note && <p>{note}</p>}
        {schedules.size > 0 ? <p><strong>Operating hours (Manila):</strong> {[...schedules].map(([range, days]) => `${days.join(', ')} ${range}`).join(' · ')}</p>
            : <p>No regular operating hours listed.</p>}
        {stall.nextOpening && <p><strong>Next scheduled opening:</strong> {nextOpeningFormat.format(new Date(stall.nextOpening))} (Manila)</p>}
    </div>;
}

type Props = { demo: boolean; demoAvailable: boolean; stalls?: Stall[] };
type Selection = { stallId: number; itemIds: number[]; drinkId?: number };

export default function Home({ demo, demoAvailable, stalls }: Props) {
    const { auth } = usePage().props;
    const [category, setCategory] = useState<Category | null>(null);
    const [budgetInput, setBudgetInput] = useState('');
    const [budget, setBudget] = useState<number | null>(null);
    const [budgetError, setBudgetError] = useState('');
    const [tab, setTab] = useState<(typeof tabs)[number]>('Browse Menu');
    const [search, setSearch] = useState('');
    const [stallFilter, setStallFilter] = useState('');
    const [available, setAvailable] = useState(true);
    const [sort, setSort] = useState<MenuSort>('price');
    const [requestedPage, setRequestedPage] = useState(1);
    const [offsets, setOffsets] = useState<Record<number, number>>({});
    const [selection, setSelection] = useState<Selection | null>(null);
    const [menuLoadFailed, setMenuLoadFailed] = useState(false);

    const loadMenu = () => {
        setMenuLoadFailed(false);
        let loaded = false;
        router.reload({
            only: ['stalls'],
            onSuccess: () => { loaded = true; },
            onFinish: visit => { if (!visit.cancelled && !loaded) setMenuLoadFailed(true); },
        });
    };
    useEffect(() => {
        loadMenu();
        if (demo) return;
        const timer = window.setInterval(() => router.reload({ only: ['stalls'] }), 30000);
        return () => window.clearInterval(timer);
    }, [demo]);

    const selectedStall = stalls?.find(stall => stall.id === selection?.stallId);
    const selectedItems = selection?.itemIds.map(id => selectedStall?.items.find(item => item.id === id)) ?? [];
    const validItems = selectedItems.filter((item): item is Item => !!item);
    const drink = selectedStall?.items.find(item => item.id === selection?.drinkId);
    const baseTotal = validItems.reduce((sum, item) => sum + item.price, 0);
    const currentDrink = drink?.available && baseTotal + drink.price <= (budget ?? 0) ? drink : undefined;
    const total = baseTotal + (currentDrink?.price ?? 0);
    const selectionUnavailable = !selectedStall?.canRecommend || selectedItems.some(item => !item?.available) || baseTotal > (budget ?? 0);
    const drinks = selectionUnavailable || validItems[0]?.category === 'drinks' || !selectedStall
        ? [] : fittingDrinks(selectedStall, (budget ?? 0) - baseTotal);

    const submitBudget = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!/^\d+(?:\.\d{1,2})?$/.test(budgetInput) || Number(budgetInput) <= 0 || Number(budgetInput) > 1000000) {
            setBudgetError('Enter a budget from ₱0.01 to ₱1,000,000.');
            return;
        }
        const [whole, fraction = ''] = budgetInput.split('.');
        setBudget(Number(whole) * 100 + Number(fraction.padEnd(2, '0')));
        setBudgetError('');
        setOffsets({});
        setSelection(null);
        setTab('Meal Suggestions');
    };

    const chooseCategory = (value: Category | null) => {
        setCategory(value);
        setRequestedPage(1);
        setOffsets({});
        setSelection(null);
    };

    const groups = filterMenu(stalls ?? [], { search, stallId: stallFilter, category, availableOnly: available, sort });
    const { page, totalPages, hasPrevious, hasNext, groups: pageGroups } = menuPage(groups, requestedPage);
    const comparing = tab === 'Compare Prices' ? compareMenu(groups, sort) : [];
    useEffect(() => {
        if (stalls && requestedPage !== page) setRequestedPage(page);
    }, [stalls, requestedPage, page]);
    const emptyReason = stalls && budget !== null ? recommendationEmptyReason(stalls, category, budget) : null;

    const pick = (stall: Stall, result: Suggestion) => {
        setSelection({ stallId: stall.id, itemIds: result.items.map(item => item.id) });
        window.requestAnimationFrame(() => document.getElementById('selected-food')?.focus());
    };

    return <div className="min-h-screen bg-[#fbf6eb] text-[#32201e]">
        <Head title="Find food within your budget" />
        <header className="border-b border-[#722F37]/20">
            <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-5 sm:px-8">
                <Link href={route('student.home')} className="flex items-center gap-2 font-serif text-2xl font-bold text-[#722F37]"><Utensils size={20} aria-hidden="true" /> BudgetBite</Link>
                <Link href={auth.user ? route('dashboard') : route('login')} className="text-sm font-semibold text-[#722F37] underline underline-offset-4">{auth.user ? 'Dashboard' : 'Staff sign in'}</Link>
            </div>
        </header>
        <main className="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-8 sm:py-12">
            <section className="grid overflow-hidden rounded-[2rem] border border-[#722F37]/15 bg-white shadow-sm lg:grid-cols-2">
                <div className="flex flex-col justify-center gap-5 bg-[#722F37] p-7 text-[#EFDFBB] sm:p-10">
                <img src={heroImage} alt="" className="h-32 w-full rounded-xl object-cover sm:h-40" />
                <div>
                <h1 className="max-w-lg font-serif text-4xl font-semibold leading-tight tracking-tight sm:text-6xl">Find food within your budget</h1>
                <p className="mt-4 max-w-sm text-lg leading-relaxed">Choose what you’re in the mood for, then see what fits at each stall.</p>
                {demo ? <p className="mt-5 text-sm font-semibold">Demo menu · Fictional stalls, food listings, and prices.</p>
                    : demoAvailable && <Link href={route('student.home', { demo: 1 })} className="mt-3 inline-block text-sm underline">Open fictional demo menu</Link>}
                </div>
                </div>
                <form className="space-y-5 p-6 sm:p-10" onSubmit={submitBudget} noValidate>
                    <label className="block max-w-sm font-semibold" htmlFor="budget">Your budget (₱)
                        <input id="budget" className={field} inputMode="decimal" value={budgetInput} placeholder="e.g. 100"
                            onChange={event => setBudgetInput(event.target.value)} aria-invalid={!!budgetError} aria-describedby={budgetError ? 'budget-error' : undefined} />
                    </label>
                    {budgetError && <p id="budget-error" role="alert">{budgetError}</p>}
                    <div className="flex flex-wrap gap-2" aria-label="Quick budget amounts">
                        {[50, 75, 100, 150, 200].map(amount => <button key={amount} className={secondary} type="button"
                            aria-pressed={budgetInput === String(amount)} onClick={() => { setBudgetInput(String(amount)); setBudgetError(''); }}>{money(amount * 100)}</button>)}
                    </div>
                    <fieldset>
                        <legend className="mb-2 font-semibold">Food category</legend>
                        <div className="flex flex-wrap gap-2">
                            <button type="button" aria-pressed={category === null} className={category === null ? primary : secondary}
                                onClick={() => chooseCategory(null)}>All categories</button>
                            {categories.map(value => <button key={value} type="button" aria-pressed={category === value}
                                className={`${category === value ? primary : secondary} inline-flex items-center gap-2`} onClick={() => chooseCategory(value)}>{createElement(categoryIcons[value], { size: 17, 'aria-hidden': true })}{labels[value]}</button>)}
                        </div>
                    </fieldset>
                    <button type="submit" className={primary}><span className="flex items-center gap-2">Find recommendations <ArrowRight size={16} aria-hidden="true" /></span></button>
                </form>
            </section>

            <nav aria-label="Explore food" className="flex flex-wrap gap-2 rounded-xl border border-[#722F37]/15 bg-white p-2">
                {tabs.map(value => <button key={value} type="button" aria-pressed={tab === value} onClick={() => setTab(value)}
                    className={tab === value ? primary : secondary}>{value}</button>)}
            </nav>
            {stalls === undefined && (menuLoadFailed
                ? <div className={panel} role="status">The menu couldn’t load. <button className={secondary} type="button" onClick={loadMenu}>Try again</button></div>
                : <p role="status">Loading the menu…</p>)}

            {tab !== 'Meal Suggestions' && <>
                <section aria-label="Menu filters" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label className="font-semibold"><span className="flex items-center gap-1"><Search size={15} aria-hidden="true" /> Search food</span>
                        <input className={field} type="search" value={search} onChange={event => { setSearch(event.target.value); setRequestedPage(1); }} /></label>
                    <label className="font-semibold">Stall
                        <select className={field} value={stallFilter} onChange={event => { setStallFilter(event.target.value); setRequestedPage(1); }}>
                            <option value="">All stalls</option>{stalls?.map(stall => <option key={stall.id} value={stall.id}>{stall.name}</option>)}
                        </select></label>
                    <label className="font-semibold">Sort
                        <select className={field} value={sort} onChange={event => { setSort(event.target.value as MenuSort); setRequestedPage(1); }}>
                            <option value="price">Lowest price</option><option value="high">Highest price</option><option value="name">Name</option>
                        </select></label>
                    <label className="flex items-center gap-2 self-end pb-2 font-semibold">
                        <input type="checkbox" checked={available} className="rounded text-[#722F37]" onChange={event => { setAvailable(event.target.checked); setRequestedPage(1); }} /> Available only
                    </label>
                </section>
                {stalls && groups.length === 0 && <p className={panel}>No matching {category ? labels[category].toLowerCase() : 'food'} found.</p>}
                {tab === 'Browse Menu' && pageGroups.length > 0 && <section className={panel} aria-label="Menu products">
                    {pageGroups.map(({ stall }) => <div key={stall.id} className="mb-4">
                        <h2 className="flex flex-wrap items-center gap-2 font-serif text-2xl text-[#722F37]"><Store size={19} aria-hidden="true" />{stall.name}<StallStatus stall={stall} /></h2>
                        <StallHours stall={stall} />
                    </div>)}
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {pageGroups.flatMap(({ stall, items }) => items.map(item => <li key={`${stall.id}-${item.id}`} className="rounded-2xl border border-[#722F37]/15 bg-white p-4 shadow-sm">
                            {item.image_url ? <img className="mb-4 h-24 w-full rounded-lg object-cover" src={item.image_url} alt="" loading="lazy" />
                                : <div aria-hidden="true" className="mb-4 flex h-24 items-center justify-center rounded-lg bg-[#EFDFBB]/60 text-[#722F37]">
                                    {item.category === 'drinks' ? <CupSoda /> : <Utensils />}
                                </div>}
                            <div className="flex justify-between gap-2"><span className="min-w-0 break-words font-semibold">{item.name}</span><span className="shrink-0 font-bold tabular-nums text-[#722F37]">{money(item.price)}</span></div>
                            {pageGroups.length > 1 && <p className="mt-1 text-sm text-[#722F37]">{stall.name}</p>}
                            {item.description && <p className="mt-1 text-sm">{item.description}</p>}
                            <p className={`mt-3 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${item.available ? 'bg-emerald-50 text-emerald-800' : 'bg-[#EFDFBB] text-[#722F37]'}`}>{item.available ? 'Available' : 'Out of Stock'}</p>
                        </li>))}
                    </ul>
                </section>}
                {tab === 'Browse Menu' && totalPages > 1 && <nav aria-label="Menu pages" className="flex flex-wrap items-center justify-center gap-3">
                    <button type="button" className={secondary} disabled={!hasPrevious} onClick={() => setRequestedPage(page - 1)}>Previous</button>
                    <span aria-live="polite">Page {page} of {totalPages}</span>
                    <button type="button" className={secondary} disabled={!hasNext} onClick={() => setRequestedPage(page + 1)}>Next</button>
                </nav>}
                {tab === 'Compare Prices' && groups.length > 0 && (comparing.length === 0
                    ? <p className={panel}>No matching products from multiple stalls. Try searching all stalls or changing your filters.</p>
                    : <section className={panel} aria-label="Price comparison">
                        {comparing.map(({ key, offers, lowest }) => <section key={key} className="border-b border-[#722F37]/15 py-4 last:border-0">
                            <h2 className="font-serif text-xl text-[#722F37]">{offers[0].item.name}</h2>
                            {offers[0].item.description && <p className="mt-1 text-sm">{offers[0].item.description}</p>}
                            <ul>{offers.map(({ stall, item }) => <li key={`${stall.id}-${item.id}`} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <p className="flex flex-wrap items-center gap-2 text-sm">{stall.name}<StallStatus stall={stall} /> · {item.available ? 'Available' : 'Out of Stock'}</p>
                                <p className="font-semibold text-[#722F37]">{money(item.price)}
                                    {item.available && item.price === lowest && <span className="ml-2 text-xs">Lowest in stock</span>}
                                </p>
                            </li>)}</ul>
                        </section>)}
                    </section>)}
            </>}

            {tab === 'Meal Suggestions' && (budget === null ? <p className={panel}>Enter a budget and select Find recommendations to see suggestions.</p> : <>
                <h2 className="font-serif text-3xl text-[#722F37]">{category ? labels[category] : 'Food'} within {money(budget)}</h2>
                {emptyReason && <p className={panel} role="status">
                    {category && emptyReason === 'closed'
                        ? 'All stalls in this selection are currently closed. Please visit again during their operating hours.'
                        : category && emptyReason === 'no_hours_today'
                            ? 'No stalls in this selection are scheduled to operate today. Check their operating hours below.'
                            : emptyMessages[emptyReason]}
                </p>}
                {stalls?.filter(stall => stall.canRecommend).map(stall => {
                    const offset = offsets[stall.id] ?? 0;
                    const generator = suggestions(stall.items, category, budget);
                    const results: Suggestion[] = [];
                    for (let i = 0; i < offset + 6; i++) {
                        const next = generator.next();
                        if (next.done) break;
                        if (i >= offset) results.push(next.value);
                    }
                    if (!results.length && !offset) return null;
                    return <section key={stall.id} className={panel}>
                        <h3 className="mb-4 font-serif text-2xl text-[#722F37]">{stall.name}</h3>
                        <ul className="divide-y divide-[#722F37]/15">{results.slice(0, 5).map(result => <li key={result.items.map(item => item.id).join('-')}
                            className="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div>{result.items.map(item => <p key={item.id}>{item.name} <span className="text-[#722F37]">{money(item.price)}</span></p>)}
                                <p className="mt-1 font-semibold">Total {money(result.total)} <span className="ml-2 text-sm font-normal">· {money(budget - result.total)} left</span></p></div>
                            <button type="button" className={secondary} onClick={() => pick(stall, result)}>Choose</button>
                        </li>)}</ul>
                        {results.length < 5 && <p className="mb-3 text-sm">{offset ? 'Fewer than five options remain at this stall.' : 'Fewer than five options fit your budget at this stall.'}</p>}
                        {results.length > 5 && <button type="button" className={secondary} onClick={() => setOffsets(previous => ({ ...previous, [stall.id]: offset + 5 }))}>Show another 5 suggestions</button>}
                    </section>;
                })}
                {stalls?.filter(stall => !stall.canRecommend).map(stall => <section key={stall.id} className={panel}>
                    <h3 className="mb-3 flex flex-wrap items-center gap-2 font-serif text-2xl text-[#722F37]">{stall.name}<StallStatus stall={stall} /></h3>
                    <StallHours stall={stall} />
                </section>)}
            </>)}

            {selection && <section id="selected-food" tabIndex={-1} className={panel} aria-label="Selected food">
                <h2 className="font-serif text-2xl text-[#722F37]">Selected food</h2>
                <p className="mt-1">{selectedStall?.name}</p>
                <ul className="mt-3">{validItems.map(item => <li key={item.id}>{item.name} · {money(item.price)}{!item.available && ' · Out of Stock'}</li>)}</ul>
                {selectionUnavailable && <p role="status" className="mt-2 font-semibold text-[#722F37]">This selection is no longer available within your budget. Choose another suggestion.</p>}
                {selection.drinkId && !currentDrink && <p role="status">The added drink is no longer available within your budget.</p>}
                {currentDrink && <div className="mt-3 flex flex-wrap items-center gap-3">{currentDrink.name} · {money(currentDrink.price)}
                    <button type="button" className={secondary} onClick={() => setSelection({ ...selection, drinkId: undefined })}>Remove drink</button></div>}
                {drinks.length > 0 && <label className="mt-4 block max-w-sm font-semibold">Optional same-stall drink
                    <select className={field} value={currentDrink?.id ?? ''} onChange={event => setSelection({ ...selection, drinkId: Number(event.target.value) || undefined })}>
                        <option value="">No drink</option>{drinks.map(item => <option key={item.id} value={item.id}>{item.name} · {money(item.price)}</option>)}
                    </select>
                </label>}
                <dl className="mt-5 grid grid-cols-2 gap-3 rounded-xl bg-[#EFDFBB]/50 p-4 sm:grid-cols-3" aria-live="polite">
                    {[['Budget', budget ?? 0], ['Total', total], ['Remaining', (budget ?? 0) - total]].map(([label, value]) => <div key={label}>
                        <dt className="text-sm">{label}</dt>
                        <dd className="text-lg font-bold tabular-nums text-[#722F37]">{money(Number(value))}</dd>
                    </div>)}
                </dl>
            </section>}
        </main>
    </div>;
}
