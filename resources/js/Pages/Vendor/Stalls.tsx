import ManagementPage, { card } from '@/Components/ManagementPage';
import { Store } from 'lucide-react';

type Stall = { id: number; name: string; location: string };

export default function Stalls({ stall }: { stall: Stall | null }) {
    return <ManagementPage title="My stall">
        {stall ? <section className={card}>
            <h2 className="flex items-center gap-2 text-xl font-semibold"><Store size={20} aria-hidden="true" />{stall.name}</h2>
            <p>{stall.location}</p>
        </section> : <p className={card}>You have no active stall assignment.</p>}
    </ManagementPage>;
}
