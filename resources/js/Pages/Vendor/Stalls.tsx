import ManagementPage, { button, card, field, Pagination } from '@/Components/ManagementPage';
import { useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Stall = { id: number; name: string; location: string; is_active: boolean };
type Hours = { iso_day_of_week: number; opens_at: string; closes_at: string };
type Choice = { id: number; name: string };
type Listing = {
    id: number; name: string; description: string | null; price: string; food_category_id: number;
    availability_status: 'available' | 'out_of_stock'; image_url: string | null;
    archived: boolean; publication: string | null; authorized_price: string | null; can_copy: boolean;
};
type Props = {
    stall: Stall | null; feedback?: string; closures?: { reason: string | null } | null; hours?: Hours[];
    categories?: Choice[]; administrators?: Choice[];
    listings?: { data: Listing[]; prev_page_url: string | null; next_page_url: string | null };
    applications?: { id: number; requested_name: string; status: string; decision_note: string | null }[];
};

const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function Errors({ errors }: { errors: Record<string, string> }) {
    const messages = Object.values(errors);
    return messages.length > 0 && <ul role="alert" className="space-y-1 text-sm text-red-800">
        {messages.map((message, index) => <li key={index}>{message}</li>)}
    </ul>;
}

export default function Stalls({ stall, feedback, closures, hours = [], categories = [], administrators = [], listings, applications = [] }: Props) {
    const admin = usePage().props.auth.user.role === 'administrator';
    const closure = useForm({ reason: '' });
    const assistance = useForm({ details: '' });
    const application = useForm({ requested_name: '', requested_location: '', details: '' });
    const [creating, setCreating] = useState(false);

    return <ManagementPage title={admin ? 'Manage stall' : 'My stall'} feedback={feedback}>
        {!stall ? <>
            <p className={card}>You have no active stall assignment.</p>
            {applications.length > 0 && <section className={card}><h2 className="text-xl font-semibold">Stall applications</h2>
                <ul className="space-y-2">{applications.map(item => <li key={item.id}>
                    <strong>{item.requested_name}</strong> · {item.status}{item.decision_note && <p>{item.decision_note}</p>}
                </li>)}</ul></section>}
            {!applications.some(item => item.status === 'pending') && <form className={card} onSubmit={event => {
                event.preventDefault();
                application.post(route('vendor.stalls.applications.store'), { onSuccess: () => application.reset() });
            }}>
                <h2 className="text-xl font-semibold">Apply for a stall</h2>
                <label className="block">Stall name<input className={field} value={application.data.requested_name} required maxLength={150} onChange={event => application.setData('requested_name', event.target.value)} /></label>
                <label className="block">Location<input className={field} value={application.data.requested_location} required maxLength={255} onChange={event => application.setData('requested_location', event.target.value)} /></label>
                <label className="block">Details<textarea className={field} value={application.data.details} maxLength={4000} onChange={event => application.setData('details', event.target.value)} /></label>
                <Errors errors={application.errors} /><button className={button} disabled={application.processing}>Submit application</button>
            </form>}
        </> : <>
            <section className={card}>
                <h2 className="text-xl font-semibold">{stall.name}</h2><p>{stall.location}</p>
                {closures && <p role="status">Temporarily closed{closures.reason && ` · ${closures.reason}`}</p>}
                {stall.is_active && <form className="space-y-3" onSubmit={event => {
                    event.preventDefault();
                    closure.post(route(closures ? 'staff.stalls.reopen' : 'staff.stalls.close', stall.id), { preserveScroll: true, onSuccess: () => closure.reset() });
                }}>
                    {!closures && <label className="block">Closure reason (optional)
                        <input className={field} value={closure.data.reason} maxLength={500} onChange={event => closure.setData('reason', event.target.value)} />
                    </label>}
                    <Errors errors={closure.errors} />
                    <button className={button} disabled={closure.processing}>{closures ? 'End temporary closure' : 'Close temporarily'}</button>
                </form>}
            </section>
            <section className={card}>
                <h2 className="text-xl font-semibold">Regular hours <span className="text-sm font-normal">Manila time</span></h2>
                {hours.length === 0 ? <p>No regular hours set.</p> : <ul>
                    {hours.map((window, index) => <li key={index}>{days[window.iso_day_of_week - 1]} · {window.opens_at.slice(0, 5)}–{window.closes_at.slice(0, 5)}</li>)}
                </ul>}
                {admin && <HoursForm stall={stall} hours={hours} />}
            </section>
            <section className="space-y-4" aria-label="Food listings">
                <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="font-serif text-2xl text-[#722F37]">Food listings</h2>
                    {!admin && <button className={button} type="button" onClick={() => setCreating(!creating)}>{creating ? 'Cancel' : 'Add a listing'}</button>}
                </div>
                {creating && <ListingForm stall={stall} categories={categories} onSaved={() => setCreating(false)} />}
                {!listings ? <p role="status">Loading listings…</p> : <>
                    {listings.data.length === 0 && <p>No food listings yet.</p>}
                    {listings.data.map(item => <ListingCard key={item.id} {...{ item, stall, categories, administrators, admin }} />)}
                    <Pagination previous={listings.prev_page_url} next={listings.next_page_url} />
                </>}
            </section>
            {!admin && <form className={card} onSubmit={event => {
                event.preventDefault();
                assistance.post(route('staff.stalls.assistance', stall.id), { preserveScroll: true, onSuccess: () => assistance.reset() });
            }}>
                <h2 className="text-xl font-semibold">Request menu assistance</h2>
                <label className="block">How can an administrator help?
                    <textarea className={field} maxLength={4000} required value={assistance.data.details} onChange={event => assistance.setData('details', event.target.value)} />
                </label>
                <Errors errors={assistance.errors} /><button className={button} disabled={assistance.processing}>Send request</button>
            </form>}
        </>}
    </ManagementPage>;
}

function HoursForm({ stall, hours }: { stall: Stall; hours: Hours[] }) {
    const form = useForm({ hours: hours.map(window => ({
        ...window, opens_at: window.opens_at.slice(0, 5), closes_at: window.closes_at.slice(0, 5),
    })) });
    const update = (index: number, change: Partial<Hours>) => form.setData('hours', form.data.hours.map((window, position) => position === index ? { ...window, ...change } : window));

    return <details><summary className="cursor-pointer underline">Edit weekly hours</summary>
        <form className="mt-3 space-y-3" onSubmit={event => {
            event.preventDefault();
            form.put(route('admin.stalls.hours', stall.id), { preserveScroll: true });
        }}>
            <p className="text-sm">Use 24-hour time. A day without a window is closed. Use 24:00 for midnight.</p>
            {form.data.hours.map((window, index) => <div className="grid gap-2 sm:grid-cols-4" key={index}>
                <label>Day<select className={field} value={window.iso_day_of_week} onChange={event => update(index, { iso_day_of_week: Number(event.target.value) })}>
                    {days.map((day, i) => <option key={day} value={i + 1}>{day}</option>)}</select></label>
                <label>Opens<input className={field} required value={window.opens_at} onChange={event => update(index, { opens_at: event.target.value })} /></label>
                <label>Closes<input className={field} required value={window.closes_at} onChange={event => update(index, { closes_at: event.target.value })} /></label>
                <button type="button" className="self-end py-2 underline" onClick={() => form.setData('hours', form.data.hours.filter((_, other) => other !== index))}>Remove window</button>
            </div>)}
            <Errors errors={form.errors} />
            <div className="flex flex-wrap gap-3">
                <button type="button" className="underline" onClick={() => form.setData('hours', [...form.data.hours, { iso_day_of_week: 1, opens_at: '07:00', closes_at: '17:00' }])}>Add window</button>
                <button className={button} disabled={form.processing}>Save regular hours</button>
            </div>
        </form>
    </details>;
}

function ListingCard({ item, stall, categories, administrators, admin }: { item: Listing; stall: Stall; categories: Choice[]; administrators: Choice[]; admin: boolean }) {
    const [editing, setEditing] = useState(false);
    const [copying, setCopying] = useState(false);
    const availability = useForm({ availability_status: item.availability_status });
    const grant = useForm({ administrator_id: '', price: '' });
    const archive = useForm({});
    const revoke = useForm({});
    const parameters = [stall.id, item.id];
    return <article className={card}>
        <div className="flex flex-wrap items-center gap-4">
            {item.image_url && <img className="size-20 rounded-lg object-cover" src={item.image_url} alt="" loading="lazy" />}
            <div><h3 className="text-lg font-semibold">{item.name}</h3>
                <p>₱{item.price} · {categories.find(category => category.id === item.food_category_id)?.name ?? 'Category unavailable'}</p>
                <p>{item.archived ? 'Archived' : item.availability_status === 'available' ? 'Available' : 'Out of stock'}</p>
                {item.publication && <p>Temporary listing from {item.publication}</p>}
            </div>
        </div>
        {item.description && <p>{item.description}</p>}
        {!admin && item.can_copy && <button type="button" className="block underline" onClick={() => setCopying(!copying)}>{copying ? 'Cancel copy' : 'Copy as temporary listing'}</button>}
        {copying && <ListingForm {...{ stall, categories }} source={item} onSaved={() => setCopying(false)} />}
        {!item.archived && <>
            <form className="flex flex-wrap items-end gap-3" onSubmit={event => {
                event.preventDefault();
                availability.patch(route('staff.stalls.listings.availability', parameters), { preserveScroll: true, errorBag: `availability-${item.id}` });
            }}>
                <label>Stock status<select className={field} value={availability.data.availability_status} onChange={event => availability.setData('availability_status', event.target.value as Listing['availability_status'])}>
                    <option value="available">Available</option><option value="out_of_stock">Out of stock</option>
                </select></label>
                <button className={button} disabled={availability.processing}>Confirm availability</button>
            </form>
            <Errors errors={availability.errors} />
            <div className="flex flex-wrap gap-4">
                <button type="button" className="underline" onClick={() => setEditing(!editing)}>{editing ? 'Cancel edit' : 'Edit listing'}</button>
                <button type="button" className="text-red-800 underline" disabled={archive.processing} onClick={() => {
                    if (window.confirm(`Archive ${item.name}?`)) archive.delete(route('staff.stalls.listings.archive', parameters), { preserveScroll: true, errorBag: `archive-${item.id}` });
                }}>Archive listing</button>
            </div>
            <Errors errors={archive.errors} />
            {editing && <ListingForm {...{ item, stall, categories, admin }} onSaved={() => setEditing(false)} />}
            {!admin && administrators.length > 0 && <details><summary className="cursor-pointer underline">Authorize an administrator to change the price</summary>
                <form className="mt-3 space-y-2" onSubmit={event => {
                    event.preventDefault();
                    grant.post(route('staff.stalls.listings.authorize', parameters), { preserveScroll: true, errorBag: `grant-${item.id}`, onSuccess: () => grant.reset() });
                }}>
                    <label className="block">Administrator<select className={field} required value={grant.data.administrator_id} onChange={event => grant.setData('administrator_id', event.target.value)}>
                        <option value="">Choose administrator</option>{administrators.map(person => <option key={person.id} value={person.id}>{person.name}</option>)}
                    </select></label>
                    <label className="block">Authorized price (₱)<input className={field} required inputMode="decimal" value={grant.data.price} onChange={event => grant.setData('price', event.target.value)} /></label>
                    <Errors errors={grant.errors} /><button className={button} disabled={grant.processing}>Authorize for one hour</button>
                    <button type="button" className="ml-3 underline" disabled={revoke.processing} onClick={() => revoke.delete(
                        route('staff.stalls.listings.revoke', parameters), { preserveScroll: true, errorBag: `revoke-${item.id}` },
                    )}>Revoke outstanding approval</button>
                    <Errors errors={revoke.errors} />
                </form>
            </details>}
        </>}
    </article>;
}

function ListingForm({ stall, item, source, categories, admin = false, onSaved }: { stall: Stall; item?: Listing; source?: Listing; categories: Choice[]; admin?: boolean; onSaved: () => void }) {
    const initial = item ?? source;
    const form = useForm({
        name: initial?.name ?? '', description: initial?.description ?? '', price: item?.authorized_price ?? initial?.price ?? '',
        food_category_id: initial ? String(initial.food_category_id) : '', availability_status: item?.availability_status ?? 'available',
        image: null as File | null, remove_image: false, starts_on: '', ends_on: '',
        source_listing_id: source?.id ?? null, confirm_duplicate: false,
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const endpoint = item ? route('staff.stalls.listings.update', [stall.id, item.id]) : route('staff.stalls.listings.store', stall.id);
        form.post(endpoint, { forceFormData: true, preserveScroll: true, errorBag: `listing-${item?.id ?? 'new'}`, onSuccess: onSaved });
    };
    return <form className={card} onSubmit={submit}>
        <label className="block">Food name<input className={field} required maxLength={150} value={form.data.name} onChange={event => form.setData('name', event.target.value)} /></label>
        <label className="block">Description<textarea className={field} maxLength={4000} value={form.data.description} onChange={event => form.setData('description', event.target.value)} /></label>
        <label className="block">Category<select className={field} required value={form.data.food_category_id} onChange={event => form.setData('food_category_id', event.target.value)}>
            <option value="">Choose a category</option>{categories.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}
        </select></label>
        <label className="block">Price (₱)<input className={field} required inputMode="decimal" readOnly={admin && !item?.authorized_price} value={form.data.price} onChange={event => form.setData('price', event.target.value)} /></label>
        {admin && <p className="text-sm">{item?.authorized_price ? 'The assigned vendor authorized this exact price.' : 'A price change requires the assigned vendor’s approval.'}</p>}
        <label className="block">Availability<select className={field} value={form.data.availability_status} onChange={event => form.setData('availability_status', event.target.value as Listing['availability_status'])}>
            <option value="available">Available</option><option value="out_of_stock">Out of stock</option>
        </select></label>
        <label className="block">Food image (JPEG, PNG, WebP, up to 5 MB)<input className="block max-w-full" type="file" accept="image/jpeg,image/png,image/webp" onChange={event => form.setData('image', event.target.files?.[0] ?? null)} /></label>
        {item?.image_url && <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.remove_image} onChange={event => form.setData('remove_image', event.target.checked)} /> Remove current image</label>}
        {!item && <details open={Boolean(source) || undefined}><summary className="cursor-pointer underline">Publish for specific dates</summary>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                <label>First day (Manila)<input className={field} type="date" required={Boolean(source)} value={form.data.starts_on} onChange={event => form.setData('starts_on', event.target.value)} /></label>
                <label>Last day (Manila)<input className={field} type="date" required={Boolean(source)} value={form.data.ends_on} onChange={event => form.setData('ends_on', event.target.value)} /></label>
            </div>
        </details>}
        {!admin && form.errors.confirm_duplicate && <label className="flex items-center gap-2">
            <input type="checkbox" checked={form.data.confirm_duplicate} onChange={event => form.setData('confirm_duplicate', event.target.checked)} /> Publish alongside the overlapping listing
        </label>}
        <Errors errors={form.errors} /><button className={button} disabled={form.processing}>Save listing</button>
    </form>;
}
