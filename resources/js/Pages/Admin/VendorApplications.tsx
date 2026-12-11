import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

const statuses = ['pending', 'approved', 'rejected'] as const;
type Status = (typeof statuses)[number];
type Action = 'approve' | 'reject' | 'resend';

type Application = {
    id: number;
    name: string;
    email: string;
    details: string | null;
    status: Status;
    created_at: string | null;
    can_resend: boolean;
};

type Props = {
    status: Status;
    feedback: string | null;
    applications: {
        data: Application[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
};

const dateFormat = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Manila',
});

export default function VendorApplications({
    applications,
    status,
    feedback,
}: Props) {
    const { post, processing, errors, clearErrors } = useForm<{ application?: string }>({});
    const [actionId, setActionId] = useState<number | null>(null);

    const submit = (application: Application, action: Action) => {
        clearErrors();
        setActionId(application.id);
        post(route(`admin.vendor-applications.${action}`, { application: application.id }), {
            preserveScroll: true,
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <h1 className="font-serif text-3xl font-semibold text-[#722F37]">
                    Vendor applications
                </h1>
            }
        >
            <Head title="Vendor applications" />

            <div className="px-4 py-8 sm:px-6">
                <div className="mx-auto max-w-6xl space-y-5">
                    <nav aria-label="Application status" className="flex flex-wrap gap-2">
                        {statuses.map((value) => (
                            <Link
                                key={value}
                                href={route('admin.vendor-applications.index', { status: value })}
                                aria-current={status === value ? 'page' : undefined}
                                className={`rounded-md px-4 py-2 text-sm font-semibold capitalize focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#722F37] ${
                                    status === value ? 'bg-[#722F37] text-white' : 'bg-white text-[#722F37]'
                                }`}
                            >
                                {value}
                            </Link>
                        ))}
                    </nav>

                    {feedback && (
                        <p role="status" className="rounded-md bg-white p-4 text-sm text-[#722F37]">
                            {feedback}
                        </p>
                    )}

                    {applications.data.length === 0 && (
                        <p className="rounded-lg bg-white p-6 text-gray-700">
                            No {status} applications.
                        </p>
                    )}

                    {applications.data.map((application) => (
                        <article key={application.id} className="rounded-2xl border border-[#722F37]/15 bg-white p-5 shadow-sm sm:p-6">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <h2 className="break-words text-lg font-semibold text-[#722F37]">
                                        {application.name}
                                    </h2>
                                    <p className="break-all text-sm text-gray-700">{application.email}</p>
                                </div>
                                <span className="rounded-full bg-[#EFDFBB] px-3 py-1 text-sm font-medium capitalize text-[#722F37]">
                                    {application.status}
                                </span>
                            </div>

                            <p className="mt-3 text-sm text-gray-600">
                                Submitted{' '}
                                {application.created_at ? (
                                    <time dateTime={application.created_at}>
                                        {dateFormat.format(new Date(application.created_at))}
                                    </time>
                                ) : '—'}
                            </p>

                            <p className="mt-3 whitespace-pre-wrap break-words text-sm text-gray-800">
                                {application.details ?? 'No application details provided.'}
                            </p>

                            {actionId === application.id && errors.application && (
                                <p role="alert" className="mt-4 text-sm font-medium text-[#722F37]">
                                    {errors.application}
                                </p>
                            )}

                            {application.status === 'pending' && (
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        onClick={() => submit(application, 'approve')}
                                        disabled={processing}
                                        className="rounded-md bg-[#722F37] px-4 py-2 text-sm font-semibold text-white hover:bg-[#5b252c] disabled:opacity-50"
                                    >
                                        Approve
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => submit(application, 'reject')}
                                        disabled={processing}
                                        className="rounded-md border border-[#722F37] px-4 py-2 text-sm font-semibold text-[#722F37] hover:bg-[#EFDFBB] disabled:opacity-50"
                                    >
                                        Reject
                                    </button>
                                </div>
                            )}

                            {application.can_resend && (
                                <button
                                    type="button"
                                    onClick={() => submit(application, 'resend')}
                                    disabled={processing}
                                    className="mt-4 rounded-md border border-[#722F37] px-4 py-2 text-sm font-semibold text-[#722F37] hover:bg-[#EFDFBB] disabled:opacity-50"
                                >
                                    Resend setup link
                                </button>
                            )}
                        </article>
                    ))}

                    {applications.last_page > 1 && (
                        <nav aria-label="Application pages" className="flex items-center gap-4 text-sm text-[#722F37]">
                            {applications.prev_page_url && <Link href={applications.prev_page_url} className="underline">Previous</Link>}
                            <span>Page {applications.current_page} of {applications.last_page}</span>
                            {applications.next_page_url && <Link href={applications.next_page_url} className="underline">Next</Link>}
                        </nav>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
