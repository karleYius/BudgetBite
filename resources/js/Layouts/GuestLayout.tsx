import { Utensils } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';

export default function Guest({ children }: PropsWithChildren) {
    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-[#EFDFBB] px-4 py-12">
            <div>
                <Link href="/" className="flex items-center gap-2 font-serif text-3xl font-bold text-[#722F37]">
                    <Utensils size={24} aria-hidden="true" /> BudgetBite
                </Link>
            </div>

            <div className="mt-8 w-full max-w-md rounded-3xl border border-[#722F37]/15 bg-white p-6 shadow-sm sm:p-9">
                {children}
            </div>
        </div>
    );
}
