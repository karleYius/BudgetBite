import ManagementPage, { button, card, field, Pagination } from '@/Components/ManagementPage';
import BackLink from '@/Components/BackLink';
import DeleteStallButton from '@/Components/DeleteStallButton';
import { Link, useForm } from '@inertiajs/react';
import { Store } from 'lucide-react';

type Vendor = { id: number; name: string; email: string };
type Assignment = { id: number; vendor: { name: string; suspended_at: string | null; deleted_at: string | null } | null };
type Stall = { id: number; name: string; location: string; is_active: boolean; current_vendor_assignment: Assignment | null };

function StallForm({ stall }: { stall?: Stall }) {
    const form = useForm({ name: stall?.name ?? '', location: stall?.location ?? '', is_active: stall?.is_active ?? true });

    return <form className="space-y-3" onSubmit={event => {
        event.preventDefault();
        if (stall) {
            form.patch(route('admin.stalls.update', stall.id), { preserveScroll: true });
        } else {
            form.post(route('admin.stalls.store'), { preserveScroll: true, onSuccess: () => form.reset() });
        }
    }}>
        <h2 className="flex items-center gap-2 font-semibold"><Store size={20} aria-hidden="true" />{stall ? stall.name : 'Create a stall'}</h2>
        {stall && <Link className="inline-block underline" href={route('admin.stalls.show', stall.id)}>Manage menu, hours, and closures</Link>}
        <div className="grid gap-3 sm:grid-cols-2">
            <label>Stall name<input className={field} required maxLength={150} value={form.data.name} onChange={event => form.setData('name', event.target.value)} /></label>
            <label>Location<input className={field} required maxLength={255} value={form.data.location} onChange={event => form.setData('location', event.target.value)} /></label>
        </div>
        {stall && <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.is_active} onChange={event => form.setData('is_active', event.target.checked)} /> Active stall</label>}
        {Object.entries(form.errors).map(([key, error]) => <p key={key} role="alert">{error}</p>)}
        <button className={button} disabled={form.processing}>{stall ? 'Save stall' : 'Create stall'}</button>
    </form>;
}

function CurrentAssignment({ stall, vendors }: { stall: Stall; vendors: Vendor[] }) {
    const form = useForm({ vendor_id: '' });
    const ending = useForm({});
    const assignment = stall.current_vendor_assignment;
    return <section className="space-y-3 border-t border-[#EFDFBB] pt-4">
        <h3 className="font-semibold">Current vendor</h3>
        {assignment ? <div className="flex flex-wrap items-center justify-between gap-2">
            <span>{assignment.vendor?.name ?? 'Unavailable account'}
                {assignment.vendor?.deleted_at ? ' (Deleted)' : assignment.vendor?.suspended_at ? ' (Suspended)' : ''}
            </span>
            <button className={button} disabled={ending.processing} onClick={() => ending.post(route('admin.stalls.assignments.end', [stall.id, assignment.id]), { preserveScroll: true })}>End assignment</button>
        </div> : <p className="text-sm">No vendor assigned.</p>}
        {!assignment && stall.is_active && vendors.length === 0 && <p className="text-sm">No eligible unassigned vendors are available.</p>}
        {!assignment && stall.is_active && vendors.length > 0 && <form className="flex flex-wrap items-end gap-3" onSubmit={event => {
            event.preventDefault();
            form.post(route('admin.stalls.assignments.store', stall.id), { preserveScroll: true, onSuccess: () => form.reset() });
        }}>
            <label className="min-w-0 flex-1">Vendor<select className={field} required value={form.data.vendor_id} onChange={event => form.setData('vendor_id', event.target.value)}>
                <option value="">Select a vendor</option>
                {vendors.map(vendor => <option key={vendor.id} value={vendor.id}>{vendor.name} ({vendor.email})</option>)}
            </select></label>
            <button className={button} disabled={form.processing || !form.data.vendor_id}>Assign vendor</button>
            {form.errors.vendor_id && <p role="alert" className="w-full">{form.errors.vendor_id}</p>}
        </form>}
    </section>;
}

export default function Stalls({ stalls, vendors, feedback }: {
    stalls: { data: Stall[]; prev_page_url: string | null; next_page_url: string | null };
    vendors: Vendor[];
    feedback: string | null;
}) {
    return <ManagementPage title="Stall management" feedback={feedback}>
        <BackLink href={route('admin.operations.index')}>Back to operations</BackLink>
        <div className={card}><StallForm /></div>
        {!stalls.data.length && <p>No stalls yet.</p>}
        {stalls.data.map(stall => <article key={stall.id} className={card}>
            <StallForm stall={stall} />
            <CurrentAssignment stall={stall} vendors={vendors} />
            {!stall.current_vendor_assignment && <DeleteStallButton stall={stall} />}
        </article>)}
        <Pagination previous={stalls.prev_page_url} next={stalls.next_page_url} />
    </ManagementPage>;
}
