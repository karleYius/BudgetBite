import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';

export const field = 'w-full rounded-md border-gray-300 focus:border-[#722F37] focus:ring-[#722F37]';
export const button = 'rounded-md bg-[#722F37] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50';
export const card = 'space-y-4 rounded-2xl border border-[#722F37]/15 bg-white p-5 shadow-sm sm:p-6';

export function Pagination({ previous, next }: { previous: string | null; next: string | null }) {
    return <nav aria-label="Pagination" className="flex gap-5">
        {previous && <Link href={previous} className="underline">Previous</Link>}
        {next && <Link href={next} className="underline">Next</Link>}
    </nav>;
}

export default function ManagementPage({ title, feedback, children }: PropsWithChildren<{ title: string; feedback?: string | null }>) {
    return <AuthenticatedLayout header={<h1 className="font-serif text-3xl font-semibold text-[#722F37]">{title}</h1>}>
        <Head title={title} />
        <div className="min-h-[70vh] px-4 py-8 text-[#32201e]">
            <div className="mx-auto max-w-6xl space-y-5">
                {feedback && <p role="status" className={card}>{feedback}</p>}
                {children}
            </div>
        </div>
    </AuthenticatedLayout>;
}
