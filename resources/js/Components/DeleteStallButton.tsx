import { useForm } from '@inertiajs/react';

export default function DeleteStallButton({ stall }: { stall: { id: number; name: string } }) {
    const form = useForm<{ stall?: string }>({});

    return (
        <div className="space-y-2">
            <button
                type="button"
                className="rounded-md border border-red-800 px-4 py-2 text-sm font-semibold text-red-800 hover:bg-red-50 disabled:opacity-50"
                disabled={form.processing}
                onClick={() => {
                    if (window.confirm(`Delete ${stall.name}? It will be removed from the stall list and student menu.`)) {
                        form.delete(route('admin.stalls.destroy', stall.id));
                    }
                }}
            >
                Delete stall
            </button>
            {form.errors.stall && <p role="alert" className="text-sm text-red-800">{form.errors.stall}</p>}
        </div>
    );
}
