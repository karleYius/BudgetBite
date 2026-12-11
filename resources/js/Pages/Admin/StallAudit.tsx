import BackLink from '@/Components/BackLink';
import ManagementPage, { card, Pagination } from '@/Components/ManagementPage';

type Entry = {
    id: number;
    administrator_id: number;
    administrator_name: string;
    stall_name: string;
    record_type: string;
    record_id: number;
    action: string;
    occurred_at: string;
    before_values: unknown;
    after_values: unknown;
};

export default function StallAudit({ entries }: {
    entries: { data: Entry[]; prev_page_url: string | null; next_page_url: string | null };
}) {
    return <ManagementPage title="Stall change history">
        <BackLink href={route('admin.operations.index')}>Back to operations</BackLink>
        {entries.data.length === 0 && <p>No administrator changes have been recorded yet.</p>}
        {entries.data.map(entry => <article key={entry.id} className={card}>
            <h2 className="font-semibold">{entry.action} · {entry.stall_name}</h2>
            <p className="text-sm">{entry.administrator_name} (account #{entry.administrator_id}) · {entry.record_type.replaceAll('_', ' ')} #{entry.record_id}</p>
            <p className="text-sm">{entry.occurred_at}</p>
            <details>
                <summary className="cursor-pointer underline">View previous and new values</summary>
                <div className="mt-2 grid gap-4 sm:grid-cols-2">
                    {([
                        ['Previous', entry.before_values],
                        ['New', entry.after_values],
                    ] as const).map(([label, values]) => <div key={label} className="min-w-0">
                        <h3 className="font-semibold">{label}</h3>
                        <pre className="whitespace-pre-wrap break-words text-sm">{values == null ? 'No values' : JSON.stringify(values, null, 2)}</pre>
                    </div>)}
                </div>
            </details>
        </article>)}
        <Pagination previous={entries.prev_page_url} next={entries.next_page_url} />
    </ManagementPage>;
}
