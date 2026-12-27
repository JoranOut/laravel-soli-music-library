import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Maroon title band at the top of a page, with optional actions on the right. Expects a p-6 parent; pass className to match other padding. */
export function PageBanner({
    title,
    eyebrow,
    description,
    className,
    children,
}: {
    title: string;
    eyebrow?: string;
    description?: string;
    className?: string;
    children?: ReactNode;
}) {
    return (
        <div
            className={cn(
                'soli-band-dark relative -mx-6 -mt-6 overflow-hidden border-b-4 border-soli-gold bg-soli-maroon px-6 py-7 text-soli-cream',
                className,
            )}
        >
            <div
                aria-hidden
                className="pointer-events-none absolute inset-y-0 right-0 w-1/3 bg-gradient-to-l from-soli-maroon-dark to-transparent"
            />
            <div className="relative flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0 space-y-1">
                    {eyebrow && (
                        <p className="text-xs font-semibold tracking-widest text-soli-silver uppercase">
                            {eyebrow}
                        </p>
                    )}
                    <h1 className="text-2xl font-semibold tracking-tight break-words">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-sm text-soli-cream/80">
                            {description}
                        </p>
                    )}
                </div>
                {children && (
                    <div className="flex flex-wrap items-center gap-2 [&_[data-variant=default]]:bg-soli-cream [&_[data-variant=default]]:text-soli-maroon [&_[data-variant=default]]:hover:bg-soli-cream/90 [&_[data-variant=outline]]:border-soli-cream [&_[data-variant=outline]]:bg-transparent [&_[data-variant=outline]]:text-soli-cream [&_[data-variant=outline]]:hover:bg-soli-cream [&_[data-variant=outline]]:hover:text-soli-maroon">
                        {children}
                    </div>
                )}
            </div>
        </div>
    );
}
