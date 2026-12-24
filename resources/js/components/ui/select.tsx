import * as React from 'react';

import { cn } from '@/lib/utils';

function Select({ className, ...props }: React.ComponentProps<'select'>) {
    return (
        <select
            data-slot="select"
            className={cn(
                'flex h-9 w-full appearance-none rounded-md border border-soli-sand bg-background py-1 pr-8 pl-3 text-sm font-medium shadow-xs transition-colors hover:border-soli-gold focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
                className,
            )}
            {...props}
        />
    );
}

export { Select };
