import * as CollapsiblePrimitive from '@radix-ui/react-collapsible';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type CollapsibleProps = {
    trigger: ReactNode;
    children: ReactNode;
    open?: boolean;
    defaultOpen?: boolean;
    onOpenChange?: (open: boolean) => void;
    disabled?: boolean;
    className?: never;
    style?: never;
};

export function Collapsible({
    trigger,
    children,
    open,
    defaultOpen,
    onOpenChange,
    disabled = false,
}: CollapsibleProps) {
    return (
        <CollapsiblePrimitive.Root
            open={open}
            defaultOpen={defaultOpen}
            onOpenChange={onOpenChange}
            disabled={disabled}
            className="rounded-lg border border-border-subtle"
        >
            <CollapsiblePrimitive.Trigger
                className={cn(
                    'flex min-h-11 w-full items-center justify-between gap-2 px-4 py-3 text-left text-sm font-medium focus-visible:ring-ring',
                    'focus-visible:ring-2 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50',
                    '[&[data-state=open]>svg]:rotate-180',
                )}
            >
                {trigger}
                <ChevronDown
                    className="size-4 shrink-0 text-muted-foreground transition-transform"
                    aria-hidden="true"
                />
            </CollapsiblePrimitive.Trigger>
            <CollapsiblePrimitive.Content
                className={cn(
                    'overflow-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0',
                    'px-4 pb-4 text-sm text-muted-foreground',
                )}
            >
                {children}
            </CollapsiblePrimitive.Content>
        </CollapsiblePrimitive.Root>
    );
}
