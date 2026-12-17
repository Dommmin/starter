import type { PointerEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { Container } from './container';
import { Heading } from './heading';
import { Section } from './section';
import { Stack } from './stack';
import { Text } from './text';

type HeroAlign = 'start' | 'center';
type HeroLayout = App.Enums.HeroVariant;

export type HeroProps = {
    eyebrow?: string;
    title: string;
    description?: string;
    /** Typically one or two <Button>s. */
    actions?: ReactNode;
    /** Proof under the actions, e.g. a <StatList> of key figures. */
    proof?: ReactNode;
    /** Optional visual, e.g. an <img>, rendered beside the copy on wide screens. */
    media?: ReactNode;
    /**
     * Give the media depth: a soft brand glow behind it and a gentle 3D tilt
     * that follows a mouse pointer. Touch and reduced motion keep it still.
     */
    mediaDepth?: boolean;
    align?: HeroAlign;
    /**
     * `split`: copy beside the media. `overlay`: the media fills the opening
     * (a photo with a scrim) and the copy sits over its lower left.
     * `portrait` crops the media to an arched portrait. `image-left` moves
     * the media to the left on wide screens. `text` keeps the copy alone.
     */
    layout?: HeroLayout;
};

const TILT_DEG = 6;

function tilt(event: PointerEvent<HTMLElement>) {
    if (event.pointerType !== 'mouse') {
        return;
    }

    const box = event.currentTarget.getBoundingClientRect();
    const x = (event.clientX - box.left) / box.width - 0.5;
    const y = (event.clientY - box.top) / box.height - 0.5;
    event.currentTarget.style.setProperty('--tilt-x', `${x * TILT_DEG}deg`);
    event.currentTarget.style.setProperty('--tilt-y', `${-y * TILT_DEG}deg`);
}

function resetTilt(event: PointerEvent<HTMLElement>) {
    event.currentTarget.style.removeProperty('--tilt-x');
    event.currentTarget.style.removeProperty('--tilt-y');
}

/**
 * Buttons side by side from `sm`. A label never breaks into two lines: the
 * padding is a bit tighter so two fit half a page, and a button that still
 * does not fit moves below as a whole.
 */
const actionRow =
    'flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:[&>*]:px-6 sm:[&>*]:whitespace-nowrap';

/**
 * Page opening. The copy and the media enter with a short slide and zoom
 * (transform only, so the server-rendered content is never hidden and
 * LCP is not delayed); reduced motion shows them in place.
 */
export function Hero({
    eyebrow,
    title,
    description,
    actions,
    proof,
    media,
    mediaDepth = false,
    align = 'start',
    layout = 'split',
}: HeroProps) {
    if (layout === 'text') {
        media = undefined;
        align = 'center';
    }

    if (layout === 'overlay' && media) {
        return (
            <section
                data-tone="inverted"
                className="relative isolate flex min-h-[85svh] w-full items-end overflow-hidden bg-surface-emphasis text-surface-emphasis-foreground"
            >
                <div className="absolute inset-0 -z-20 [&_img]:size-full [&_img]:object-cover [&_picture]:block [&_picture]:size-full">
                    {media}
                </div>
                <span
                    aria-hidden="true"
                    className="absolute inset-0 -z-10 bg-gradient-to-t from-surface-emphasis/85 via-surface-emphasis/30 to-transparent"
                />
                <span
                    aria-hidden="true"
                    className="absolute inset-x-0 top-0 -z-10 h-40 bg-gradient-to-b from-surface-emphasis/60 to-transparent"
                />
                <Container width="wide">
                    <div className="max-w-4xl py-[calc(4rem*var(--section-scale,1))] motion-safe:animate-in motion-safe:duration-700 motion-safe:ease-[cubic-bezier(0.22,1,0.36,1)] motion-safe:slide-in-from-bottom-6">
                        <Stack gap="default">
                            {eyebrow && (
                                <Text variant="label" tone="inverted">
                                    {eyebrow}
                                </Text>
                            )}
                            <Heading
                                level={1}
                                variant="display"
                                tone="inverted"
                            >
                                {title}
                            </Heading>
                            {description && (
                                <Text variant="lead" tone="inverted">
                                    {description}
                                </Text>
                            )}
                            {actions && (
                                <div className={actionRow}>{actions}</div>
                            )}
                            {proof && (
                                <div className="w-full pt-6">{proof}</div>
                            )}
                        </Stack>
                    </div>
                </Container>
            </section>
        );
    }

    const copy = (
        <Stack gap="default" align={align === 'center' ? 'center' : 'start'}>
            {eyebrow && (
                <Text variant="label" tone="primary" align={align}>
                    {eyebrow}
                </Text>
            )}
            <Heading level={1} variant="display" align={align}>
                {title}
            </Heading>
            {description && (
                <Text variant="lead" tone="muted" align={align}>
                    {description}
                </Text>
            )}
            {actions && (
                <div
                    className={cn(
                        actionRow,
                        align === 'center' && 'sm:justify-center',
                    )}
                >
                    {actions}
                </div>
            )}
            {proof && <div className="w-full pt-6 sm:pt-8">{proof}</div>}
        </Stack>
    );

    return (
        <div data-slot="page-hero" className="relative">
            <Section spacing="relaxed">
                {media ? (
                    <div className="grid grid-cols-1 items-center gap-10 lg:grid-cols-2 lg:gap-16">
                        <div
                            className={cn(
                                'motion-safe:animate-in motion-safe:duration-700 motion-safe:ease-[cubic-bezier(0.22,1,0.36,1)] motion-safe:slide-in-from-bottom-6',
                                layout === 'image-left' && 'lg:order-2',
                            )}
                        >
                            {copy}
                        </div>
                        {layout === 'portrait' ? (
                            <div
                                data-slot="hero-media"
                                className="mx-auto aspect-[4/5] w-full max-w-[28rem] overflow-hidden rounded-t-[50%] bg-surface-subtle [&_img]:size-full [&_img]:object-cover [&_picture]:block [&_picture]:size-full"
                            >
                                {media}
                            </div>
                        ) : mediaDepth && layout === 'split' ? (
                            <div
                                className="relative isolate [perspective:1200px]"
                                onPointerMove={tilt}
                                onPointerLeave={resetTilt}
                            >
                                <span
                                    aria-hidden="true"
                                    data-slot="hero-glow"
                                    className="absolute -inset-4 -z-10 rounded-[3rem] bg-brand-glow opacity-90 blur-3xl motion-safe:animate-in motion-safe:duration-1000 motion-safe:fade-in sm:-inset-10"
                                />
                                <div className="motion-safe:animate-in motion-safe:duration-1000 motion-safe:ease-[cubic-bezier(0.22,1,0.36,1)] motion-safe:zoom-in-95 motion-safe:slide-in-from-bottom-4">
                                    <div className="transition-transform duration-300 ease-out motion-safe:[transform:rotateX(var(--tilt-y,0deg))_rotateY(var(--tilt-x,0deg))]">
                                        {media}
                                    </div>
                                </div>
                            </div>
                        ) : (
                            <div
                                className={cn(
                                    layout === 'image-left' && 'lg:order-1',
                                )}
                            >
                                {media}
                            </div>
                        )}
                    </div>
                ) : (
                    <div
                        className={cn(
                            'mx-auto max-w-3xl',
                            align === 'center' && 'text-center',
                        )}
                    >
                        {copy}
                    </div>
                )}
            </Section>
        </div>
    );
}
