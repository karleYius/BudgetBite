import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { PropsWithChildren } from 'react';

export default function BackLink({ href, children }: PropsWithChildren<{ href: string }>) {
    return (
        <Link
            href={href}
            className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-[#722F37]/30 bg-white px-3 text-sm font-semibold text-[#722F37] hover:bg-[#EFDFBB] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#722F37]"
        >
            <ArrowLeft size={16} aria-hidden="true" />
            {children}
        </Link>
    );
}
