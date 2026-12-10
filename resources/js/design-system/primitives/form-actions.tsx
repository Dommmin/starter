import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type FormActionsAlign = 'start' | 'end' | 'between';

export type FormActionsProps = {
    children: ReactNode;
    align?: FormActionsAlign;
    /** Keeps the buttons on screen while a long form scrolls. */
    sticky?: boolean;
    className?: never;
    style?: never;
};

const alignMap: Record<FormActionsAlign, string> = {
    start: 'sm:justify-start',
    end: 'sm:justify-end',
    between: 'sm:justify-between',
};

export function FormActions({
    children,
    align = 'end',
    sticky = false,
}: FormActionsProps) {
    return (
        <div
            className={cn(
                'flex gap-2 border-t border-border-subtle',
                sticky
                    ? 'sticky bottom-0 z-20 flex-row flex-wrap items-center justify-end bg-background py-3'
                    : 'flex-col-reverse pt-4 sm:flex-row sm:items-center',
                alignMap[align],
            )}
        >
            {children}
        </div>
    );
}
