import * as TabsPrimitive from '@radix-ui/react-tabs';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type TabItem = {
    value: string;
    label: string;
    content: ReactNode;
    disabled?: boolean;
};

export type TabsProps = {
    items: TabItem[];
    value?: string;
    defaultValue?: string;
    onValueChange?: (value: string) => void;
    /** Translated accessible label for the tab list. */
    ariaLabel: string;
    /**
     * Keeps hidden panels in the page, e.g. so a form can focus a field of
     * another tab. Needs `value`.
     */
    keepMounted?: boolean;
    className?: never;
    style?: never;
};

/**
 * Tab triggers wrap onto further rows instead of scrolling, so every language
 * or section stays visible on narrow screens and the list never grows a
 * scrollbar.
 */
export function Tabs({
    items,
    value,
    defaultValue,
    onValueChange,
    ariaLabel,
    keepMounted = false,
}: TabsProps) {
    return (
        <TabsPrimitive.Root
            value={value}
            defaultValue={defaultValue ?? items[0]?.value}
            onValueChange={onValueChange}
            className="flex flex-col gap-4"
        >
            <TabsPrimitive.List
                aria-label={ariaLabel}
                className="flex flex-wrap gap-x-1 border-b border-border-subtle"
            >
                {items.map((item) => (
                    <TabsPrimitive.Trigger
                        key={item.value}
                        value={item.value}
                        disabled={item.disabled}
                        className={cn(
                            '-mb-px min-h-11 shrink-0 border-b-2 border-transparent px-3 py-2 text-sm font-medium whitespace-nowrap text-muted-foreground data-[state=active]:border-primary data-[state=active]:text-foreground',
                            'rounded-t-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            'disabled:pointer-events-none disabled:opacity-50',
                        )}
                    >
                        {item.label}
                    </TabsPrimitive.Trigger>
                ))}
            </TabsPrimitive.List>
            {items.map((item) => (
                <TabsPrimitive.Content
                    key={item.value}
                    value={item.value}
                    forceMount={keepMounted || undefined}
                    hidden={keepMounted ? item.value !== value : undefined}
                    className="rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    {item.content}
                </TabsPrimitive.Content>
            ))}
        </TabsPrimitive.Root>
    );
}
