import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Heading } from './heading';
import { Icon } from './icon';
import { Stack } from './stack';
import { Text } from './text';

export type ErrorScreenProps = {
    /** HTTP status shown as the large typographic mark (decorative). */
    status: number;
    /** Short name of the error, shown above the headline. */
    label: string;
    /** Headline of the screen (the page's h1). */
    title: string;
    description: string;
    icon: LucideIcon;
    /** Typically one primary and one outline <Button>. */
    actions?: ReactNode;
};

/**
 * Full-page HTTP error: a large faded status mark with the icon on it, the
 * error name, a headline, one sentence of help and the way out. The status
 * is decorative (`aria-hidden`); the headline and label carry the meaning.
 */
export function ErrorScreen({
    status,
    label,
    title,
    description,
    icon,
    actions,
}: ErrorScreenProps) {
    return (
        <div className="relative isolate flex flex-col items-center py-10 text-center sm:py-16">
            <div
                aria-hidden="true"
                className="pointer-events-none relative select-none"
            >
                <span className="block bg-gradient-to-b from-foreground/25 to-transparent bg-clip-text font-heading text-[7.5rem] leading-none font-bold tracking-tighter text-transparent tabular-nums sm:text-[11rem]">
                    {status}
                </span>
                <span className="absolute inset-x-0 top-1/2 flex -translate-y-1/2 justify-center">
                    <span className="flex size-14 items-center justify-center rounded-full border border-border bg-card shadow-sm sm:size-16">
                        <Icon icon={icon} size="lg" tone="primary" />
                    </span>
                </span>
            </div>

            <div className="mt-6 max-w-md sm:mt-8">
                <Stack gap="tight" align="center">
                    <Text variant="label" tone="primary" align="center" as="p">
                        {label}
                    </Text>
                    <Heading level={1} variant="page" align="center">
                        {title}
                    </Heading>
                    <Text variant="body" tone="muted" align="center" as="p">
                        {description}
                    </Text>
                </Stack>
            </div>

            {actions && (
                <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
                    {actions}
                </div>
            )}
        </div>
    );
}
