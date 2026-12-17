import { useId, type ReactNode } from 'react';
import { DisclosureCard } from './disclosure-card';
import { Heading } from './heading';
import { Stack } from './stack';
import { Text } from './text';

export type FormSectionProps = {
    title: string;
    description?: string;
    /** Secondary settings: the section starts folded. */
    collapsible?: boolean;
    /** Unfolds a collapsible section, e.g. while a field in it is invalid. */
    forceOpen?: boolean;
    /** Fragment that links to the section (`/page#anchor`). */
    anchor?: string;
    children: ReactNode;
    className?: never;
    style?: never;
};

export function FormSection({
    title,
    description,
    collapsible = false,
    forceOpen = false,
    anchor,
    children,
}: FormSectionProps) {
    const headingId = useId();

    if (collapsible) {
        return (
            <DisclosureCard
                title={title}
                description={description}
                level={3}
                forceOpen={forceOpen}
                anchor={anchor}
            >
                {children}
            </DisclosureCard>
        );
    }

    return (
        <section
            id={anchor}
            aria-labelledby={headingId}
            className="scroll-mt-20 border-b border-border-subtle pb-6 last:border-b-0 last:pb-0"
        >
            <Stack gap="default">
                <Stack gap="tight">
                    <Heading id={headingId} level={3} variant="group">
                        {title}
                    </Heading>
                    {description && (
                        <Text variant="caption" tone="muted">
                            {description}
                        </Text>
                    )}
                </Stack>
                <Stack gap="default">{children}</Stack>
            </Stack>
        </section>
    );
}
