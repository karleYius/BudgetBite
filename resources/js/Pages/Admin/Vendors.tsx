import ManagementPage, { button, card, field, Pagination } from '@/Components/ManagementPage';
import BackLink from '@/Components/BackLink';
import { router, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';

type Vendor = { id: number; name: string; email: string; email_verified_at: string | null; suspended_at: string | null };

export default function Vendors({ vendors, feedback }: {
    vendors: { data: Vendor[]; prev_page_url: string | null; next_page_url: string | null };
    feedback: string | null;
}) {
    const form = useForm({ name: '', email: '' });
    const [busy, setBusy] = useState(false);

    function act(vendor: Vendor, action: 'suspend' | 'reactivate' | 'resend') {
        setBusy(true);
        router.post(route('admin.vendors.' + action, vendor.id), {}, { preserveScroll: true, onFinish: () => setBusy(false) });
    }

    return <ManagementPage title="Vendor accounts" feedback={feedback}>
        <BackLink href={route('admin.operations.index')}>Back to operations</BackLink>
        <form className={card} onSubmit={event => {
            event.preventDefault();
            if (!form.data.email.trim().toLowerCase().endsWith('@gmail.com')) {
                form.setError('email', 'Use an email address ending in @gmail.com.');
                return;
            }
            form.post(route('admin.vendors.store'), { onSuccess: () => form.reset(), preserveScroll: true });
        }}>
            <h2 className="flex items-center gap-2 font-semibold"><UserPlus size={20} aria-hidden="true" /> Create vendor account</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                <label>Name<input className={field} required maxLength={255} value={form.data.name} onChange={event => form.setData('name', event.target.value)} aria-invalid={!!form.errors.name} /></label>
                <label>Gmail address<input className={field} required type="email" maxLength={255} value={form.data.email} onChange={event => {
                    form.setData('email', event.target.value);
                    form.clearErrors('email');
                }} aria-invalid={!!form.errors.email} /></label>
            </div>
            {Object.entries(form.errors).map(([key, error]) => <p key={key} role="alert">{error}</p>)}
            <button className={button} disabled={form.processing}>{form.processing ? 'Creating vendor…' : 'Create vendor and send setup link'}</button>
            <span role="status" className="sr-only">{form.processing ? 'Creating vendor account.' : ''}</span>
        </form>
        {!vendors.data.length && <p>No vendor accounts yet.</p>}
        {vendors.data.map(vendor => <article key={vendor.id} className={card}>
            <h2 className="font-semibold">{vendor.name}</h2>
            <p className="break-all text-sm">{vendor.email}</p>
            <p className="text-sm">{vendor.suspended_at ? 'Suspended' : vendor.email_verified_at ? 'Active' : 'Password setup pending'}</p>
            <div className="flex flex-wrap gap-2">
                <button className={button} disabled={busy} onClick={() => act(vendor, vendor.suspended_at ? 'reactivate' : 'suspend')}>
                    {vendor.suspended_at ? 'Reactivate' : 'Suspend'}
                </button>
                {!vendor.suspended_at && !vendor.email_verified_at && <button className={button} disabled={busy} onClick={() => act(vendor, 'resend')}>Resend setup link</button>}
            </div>
        </article>)}
        <Pagination previous={vendors.prev_page_url} next={vendors.next_page_url} />
    </ManagementPage>;
}
