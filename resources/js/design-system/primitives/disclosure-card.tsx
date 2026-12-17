import { ChevronDown } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { Stack } from './stack';

export type DisclosureCardProps = {
    title: string;
    description?: string;
    icon?: LucideIcon;
    /** Heading level of the title in the page outline. */
    level?: 2 | 3;
    defaultOpen?: boolean;
    /** Opens the card when it turns true, e.g. a field inside is invalid. */
    forceOpen?: boolean;
    /** Fragment that links to this card (`/page#anchor`); the card opens for it. */
    anchor?: string;
    children: ReactNode;
    className?: never;
    style?: never;
};

/**
 * A bordered block that starts folded: secondary settings and history of a
 * record, so the main content of a screen stays in reach. The content stays
 * mounted while folded, so fields keep their state.
 */
export function DisclosureCard({
    title,
    description,
    icon: TitleIcon,
    level = 2,
    defaultOpen = false,
    forceOpen = false,
    anchor,
    children,
}: DisclosureCardProps) {
    const id = useId();
    const [isOpen, setIsOpen] = useState(defaultOpen || forceOpen);
    const [wasForced, setWasForced] = useState(forceOpen);
    const Title = `h${level}` as const;

    // Adjusted during render, so the field is visible before it takes focus.
    if (forceOpen !== wasForced) {
        setWasForced(forceOpen);

        if (forceOpen) {
            setIsOpen(true);
        }
    }

    useEffect(() => {
        if (anchor && window.location.hash === `#${anchor}`) {
            setIsOpen(true);
        }
    }, [anchor]);

    return (
        <section
            id={anchor}
            aria-labelledby={`${id}-title`}
            className="scroll-mt-20 rounded-lg border border-border-subtle"
        >
            <Title>
                <button
                    type="button"
                    aria-expanded={isOpen}
                    aria-controls={`${id}-content`}
                    onClick={() => setIsOpen(!isOpen)}
                    className="flex min-h-12 w-full items-center gap-3 rounded-lg px-4 py-3 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    {TitleIcon && (
                        <TitleIcon
                            className="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    )}
                    <span className="grid min-w-0 flex-1 gap-0.5">
                        <span
                            id={`${id}-title`}
                            className="text-sm font-semibold text-foreground"
                        >
                            {title}
                        </span>
                        {description && (
                            <span className="text-xs font-normal text-muted-foreground">
                                {description}
                            </span>
                        )}
                    </span>
                    <ChevronDown
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform motion-reduce:transition-none',
                            isOpen && 'rotate-180',
                        )}
                        aria-hidden="true"
                    />
                </button>
            </Title>
            <div
                id={`${id}-content`}
                hidden={!isOpen}
                className="border-t border-border-subtle p-4"
            >
                <Stack gap="default">{children}</Stack>
            </div>
        </section>
    );
}
