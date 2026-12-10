import type { ReactNode } from 'react';

export type FilterBarProps = {
    children: ReactNode;
    /** Rendered at the end of the bar, typically a "Clear filters" Button. */
    actions?: ReactNode;
    className?: never;
    style?: never;
};

export function FilterBar({ children, actions }: FilterBarProps) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
            {/* Two columns on a phone, so the list starts on the first screen. */}
            <div className="grid flex-1 grid-cols-2 items-end gap-3 sm:flex sm:flex-row sm:flex-wrap">
                {children}
            </div>
            {actions && (
                <div className="flex shrink-0 items-center gap-2">
                    {actions}
                </div>
            )}
        </div>
    );
}
