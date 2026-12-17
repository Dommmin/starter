import { resolveHeroVariant } from '@/design-system/compositions';
import {
    Hero,
    Image,
    Separator,
    Stack,
    StatList,
    Surface,
} from '@/design-system/primitives';
import { useComposition } from '@/hooks/use-composition';
import { SectionActions, toStatItems } from './section-parts';

/**
 * Hero copy with the key figures counting up under the actions and an
 * optional DAM image beside it (the LCP image, so it loads eagerly) in a
 * raised frame with depth.
 */
export function HeroSection({
    content,
    preview = false,
}: {
    content: App.Data.Home.HomeHeroData;
    preview?: boolean;
}) {
    const { image } = content;
    const layout = resolveHeroVariant(
        content.variant,
        useComposition().hero,
        image !== null,
    );
    const overlay = layout === 'overlay';
    const stats = toStatItems(content.stats);

    const hero = (
        <Hero
            eyebrow={content.eyebrow ?? undefined}
            title={content.title}
            description={content.description ?? undefined}
            actions={
                content.primaryAction || content.secondaryAction ? (
                    <SectionActions
                        primary={content.primaryAction}
                        secondary={content.secondaryAction}
                        preview={preview}
                    />
                ) : undefined
            }
            proof={
                stats.length > 0 ? (
                    <Stack gap="relaxed">
                        <Separator />
                        <StatList
                            animate={!preview}
                            align="start"
                            items={stats}
                        />
                    </Stack>
                ) : undefined
            }
            layout={layout}
            media={
                image && (overlay || layout === 'portrait') ? (
                    <Image
                        src={image.src}
                        srcset={image.srcset}
                        sources={image.sources}
                        width={image.width}
                        height={image.height}
                        alt={content.imageAlt}
                        sizes={
                            overlay
                                ? '100vw'
                                : '(min-width: 64rem) 28rem, 100vw'
                        }
                        fit="cover"
                        priority
                    />
                ) : image && layout !== 'text' ? (
                    <Surface tone="raised" padding="none" radius="lg">
                        <Image
                            src={image.src}
                            srcset={image.srcset}
                            sources={image.sources}
                            width={image.width}
                            height={image.height}
                            alt={content.imageAlt}
                            sizes="(min-width: 64rem) 36rem, 100vw"
                            priority
                        />
                    </Surface>
                ) : undefined
            }
            mediaDepth={!overlay}
            align={image ? 'start' : 'center'}
        />
    );

    // Theme styles targeted at the legacy opening must not change an explicit
    // overlay into a different layout (some themes inset the background).
    return content.variant ? (
        <div data-hero-variant={layout}>{hero}</div>
    ) : (
        hero
    );
}
