import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** Page section marked by a thin gold rule on the left and an icon beside its heading. */
export function AccentSection({
    icon: Icon,
    title,
    description,
    children,
}: {
    icon: LucideIcon;
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-6 border-l-2 border-soli-gold/70 pl-4 sm:pl-6">
            <div className="space-y-0.5">
                <h2 className="flex items-center gap-2 text-xl font-semibold tracking-tight text-soli-maroon">
                    <Icon className="size-5 text-soli-gold" aria-hidden />
                    {title}
                </h2>
                {description && (
                    <p className="text-muted-foreground">{description}</p>
                )}
            </div>
            {children}
        </section>
    );
}
