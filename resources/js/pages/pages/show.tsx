import { ContentPreviewBar } from '@/components/content/content-preview-bar';
import { HomeSections } from '@/components/home/home-sections';
import { hasOverlayOpening } from '@/design-system/compositions';
import {
    BackToTop,
    ContentBody,
    Heading,
    PublicChrome,
    Section,
    Seo,
    SplitLayout,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useComposition } from '@/hooks/use-composition';
import { useTranslation } from '@/i18n';

export default function PageShow({
    title,
    seoTitle,
    noindex,
    ogImage,
    metaDescription,
    bodyHtml,
    bodyMarkdown,
    bodyMedia,
    locale,
    publishedAt,
    alternates,
    preview,
    layoutMode,
    sections,
    contactForm,
}: App.Data.Content.PublicPageData) {
    const { t, formatDate } = useTranslation();
    const { hero } = useComposition();
    const headerOverlay =
        !preview &&
        layoutMode === 'sections' &&
        hasOverlayOpening(sections?.[0], hero);
    const canonical = alternates[locale];

    return (
        <>
            <Seo
                title={seoTitle ?? title}
                description={metaDescription}
                canonical={canonical}
                image={ogImage}
                alternates={alternates}
                robots={
                    preview
                        ? 'noindex,nofollow'
                        : noindex
                          ? 'noindex,follow'
                          : undefined
                }
                type="article"
                publishedAt={publishedAt}
                jsonLd={{
                    '@context': 'https://schema.org',
                    '@type': 'WebPage',
                    name: title,
                    ...(metaDescription
                        ? { description: metaDescription }
                        : {}),
                    ...(canonical ? { url: canonical } : {}),
                    inLanguage: locale,
                    ...(publishedAt ? { datePublished: publishedAt } : {}),
                }}
            />

            <PublicChrome headerOverlay={headerOverlay}>
                {preview && <ContentPreviewBar preview={preview} />}
                {layoutMode === 'sections' && sections !== null ? (
                    <>
                        <HomeSections
                            sections={sections}
                            contactForm={
                                contactForm ?? { token: '', form: null }
                            }
                            fallbackTitle={title}
                        />
                        <BackToTop />
                    </>
                ) : (
                    <Section spacing="default" container="wide">
                        <article>
                            <SplitLayout
                                ratio="primary-narrow"
                                gap="relaxed"
                                stickyPrimary
                                primary={
                                    <Stack gap="tight">
                                        <Heading level={1} variant="page">
                                            {title}
                                        </Heading>
                                        {publishedAt ? (
                                            <Text
                                                variant="caption"
                                                tone="muted"
                                            >
                                                {t('page.publishedOn', {
                                                    date: formatDate(
                                                        publishedAt,
                                                        { dateStyle: 'long' },
                                                    ),
                                                })}
                                            </Text>
                                        ) : null}
                                    </Stack>
                                }
                                secondary={
                                    <ContentBody
                                        bodyHtml={bodyHtml}
                                        bodyMarkdown={bodyMarkdown}
                                        bodyMedia={bodyMedia}
                                        labels={{
                                            copy: t('markdown.copy'),
                                            copied: t('markdown.copied'),
                                        }}
                                    />
                                }
                            />
                        </article>
                    </Section>
                )}
            </PublicChrome>
        </>
    );
}
