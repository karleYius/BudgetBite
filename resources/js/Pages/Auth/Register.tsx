import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const inputClass =
    'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#722F37] focus:ring-[#722F37]';

export default function Register({
    applicationSubmitted,
}: {
    applicationSubmitted: boolean;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        details: '',
    });

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        post(route('register.store'), {
            onSuccess: () => reset(),
        });
    };

    return (
        <main className="flex min-h-screen items-center justify-center bg-[#EFDFBB] px-4 py-10 text-gray-900">
            <Head title="Vendor application" />

            <section
                aria-labelledby="application-title"
                className="w-full max-w-lg rounded-xl bg-white p-6 shadow-sm sm:p-8"
            >
                <Link
                    href="/"
                    className="font-semibold text-[#722F37] underline-offset-4 hover:underline"
                >
                    BudgetBite
                </Link>

                <h1
                    id="application-title"
                    className="mt-4 text-2xl font-bold text-[#722F37]"
                >
                    Vendor application
                </h1>
                <p className="mt-2 text-sm text-gray-700">
                    Apply to list your cafeteria stall on BudgetBite. An
                    administrator reviews applications before an account can be
                    created.
                </p>

                {applicationSubmitted && (
                    <p
                        role="status"
                        className="mt-4 rounded-md bg-[#EFDFBB] p-3 text-sm text-[#722F37]"
                    >
                        Application submitted. The team will contact you by email
                        if your application moves forward.
                    </p>
                )}

                <form className="mt-6 space-y-4" onSubmit={submit}>
                    <div>
                        <InputLabel htmlFor="name" value="Name" />
                        <input
                            id="name"
                            name="name"
                            className={inputClass}
                            value={data.name}
                            autoComplete="name"
                            maxLength={255}
                            onChange={(event) => setData('name', event.target.value)}
                            aria-invalid={!!errors.name}
                            aria-describedby={errors.name ? 'name-error' : undefined}
                            required
                        />
                        <div id="name-error">
                            <InputError message={errors.name} className="mt-2" />
                        </div>
                    </div>

                    <div>
                        <InputLabel htmlFor="email" value="Email" />
                        <input
                            id="email"
                            name="email"
                            type="email"
                            className={inputClass}
                            value={data.email}
                            autoComplete="email"
                            maxLength={255}
                            onChange={(event) => setData('email', event.target.value)}
                            aria-invalid={!!errors.email}
                            aria-describedby={errors.email ? 'email-error' : undefined}
                            required
                        />
                        <div id="email-error">
                            <InputError message={errors.email} className="mt-2" />
                        </div>
                    </div>

                    <div>
                        <InputLabel htmlFor="details" value="Application details (optional)" />
                        <textarea
                            id="details"
                            name="details"
                            className={inputClass}
                            rows={4}
                            maxLength={2000}
                            value={data.details}
                            onChange={(event) => setData('details', event.target.value)}
                            aria-invalid={!!errors.details}
                            aria-describedby={errors.details ? 'details-error' : undefined}
                        />
                        <div id="details-error">
                            <InputError message={errors.details} className="mt-2" />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
                        <Link
                            href={route('login')}
                            className="text-sm font-medium text-[#722F37] underline underline-offset-4"
                        >
                            Staff sign in
                        </Link>
                        <button
                            type="submit"
                            disabled={processing}
                            className="rounded-md bg-[#722F37] px-4 py-2 text-sm font-semibold text-white hover:bg-[#5b252c] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#722F37] disabled:opacity-60"
                        >
                            {processing ? 'Submitting…' : 'Submit application'}
                        </button>
                    </div>
                </form>
            </section>
        </main>
    );
}
