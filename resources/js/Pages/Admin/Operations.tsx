import ManagementPage, { button, card, field, Pagination } from '@/Components/ManagementPage';
import { Link, useForm } from '@inertiajs/react';

type Page<T> = { data: T[]; prev_page_url: string | null; next_page_url: string | null };
type Stall = { id: number; name: string; deleted_at?: string | null };
type Application = { id: number; requested_name: string; requested_location: string; details: string | null; vendor: { name: string } };
type Assistance = { id: number; status: string; details: string; stall: Stall; vendor: { name: string } };
type Closure = { id: number; reason: string | null; stall: Stall };

export default function Operations({ summary, closures, applications, assistance, feedback }: {
    summary: Record<string, number>; closures: Page<Closure>; applications: Page<Application>; assistance: Page<Assistance>; feedback?: string;
}) {
    return <ManagementPage title="Cafeteria operations" feedback={feedback}>
        <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {Object.entries(summary).map(([label, count]) => <div className={card} key={label}>
                <dt>{label}</dt><dd className="text-2xl font-semibold">{count}</dd>
            </div>)}
        </dl>
        <section className={card}>
            <h2 className="text-xl font-semibold">Temporary closures</h2>
            {closures.data.length === 0 && <p>No active temporary closures.</p>}
            {closures.data.map(item => <div key={item.id}>
                <Link className="underline" href={route('admin.stalls.show', item.stall.id)}>{item.stall.name}</Link>
                {item.reason && <p>{item.reason}</p>}
            </div>)}
            <Pagination previous={closures.prev_page_url} next={closures.next_page_url} />
        </section>
        <section className={card}>
            <h2 className="text-xl font-semibold">Stall applications</h2>
            {applications.data.length === 0 && <p>No pending applications.</p>}
            {applications.data.map(item => <ApplicationCard key={item.id} item={item} />)}
            <Pagination previous={applications.prev_page_url} next={applications.next_page_url} />
        </section>
        <section className={card}>
            <h2 className="text-xl font-semibold">Menu assistance</h2>
            {assistance.data.length === 0 && <p>No unresolved requests.</p>}
            {assistance.data.map(item => <AssistanceCard key={item.id} item={item} />)}
            <Pagination previous={assistance.prev_page_url} next={assistance.next_page_url} />
        </section>
    </ManagementPage>;
}

function ApplicationCard({ item }: { item: Application }) {
    const form = useForm({ decision: 'approved', decision_note: '' });
    return <form className="space-y-2 border-t pt-4" onSubmit={event => {
        event.preventDefault();
        form.post(route('admin.operations.review', item.id), { preserveScroll: true, errorBag: `application-${item.id}` });
    }}>
        <h3 className="font-semibold">{item.requested_name} · {item.requested_location}</h3>
        <p>Requested by {item.vendor.name}</p>
        {item.details && <p>{item.details}</p>}
        <label className="block">Decision<select className={field} value={form.data.decision} onChange={event => form.setData('decision', event.target.value)}>
            <option value="approved">Approve</option><option value="rejected">Reject</option>
        </select></label>
        <label className="block">Decision note<textarea className={field} maxLength={2000} value={form.data.decision_note} onChange={event => form.setData('decision_note', event.target.value)} /></label>
        {form.hasErrors && <p role="alert" className="text-red-800">{Object.values(form.errors).join(' ')}</p>}
        <button className={button} disabled={form.processing}>Save decision</button>
    </form>;
}

function AssistanceCard({ item }: { item: Assistance }) {
    const form = useForm({ status: item.status === 'in_progress' ? 'resolved' : 'in_progress', resolution_note: '' });
    return <form className="space-y-2 border-t pt-4" onSubmit={event => {
        event.preventDefault();
        form.patch(route('admin.operations.assistance', item.id), { preserveScroll: true, errorBag: `assistance-${item.id}` });
    }}>
        <h3 className="font-semibold">{item.stall.deleted_at ? item.stall.name : <Link className="underline" href={route('admin.stalls.show', item.stall.id)}>{item.stall.name}</Link>} · {item.vendor.name}</h3>
        <p>{item.details}</p>
        <label className="block">Status<select className={field} value={form.data.status} onChange={event => form.setData('status', event.target.value)}>
            <option value="in_progress">In progress</option><option value="resolved">Resolved</option>
        </select></label>
        <label className="block">Resolution note<textarea className={field} maxLength={4000} value={form.data.resolution_note} onChange={event => form.setData('resolution_note', event.target.value)} /></label>
        {form.hasErrors && <p role="alert" className="text-red-800">{Object.values(form.errors).join(' ')}</p>}
        <button className={button} disabled={form.processing}>Save status</button>
    </form>;
}
