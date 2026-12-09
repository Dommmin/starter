import { ContentPreviewBar } from '@/components/content/content-preview-bar';
import {
    ArticleCta,
    ArticleNeighbours,
    ArticleSeriesBox,
    CommentSection,
    ContentBody,
    Heading,
    Image,
    Link,
    PublicChrome,
    ReactionBar,
    RelatedArticles,
    Section,
    Seo,
    ShareButtons,
    Stack,
    TableOfContents,
    TagList,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

export default function ArticleShow({
    title,
    seoTitle,
    noindex,
    ogImage,
    excerpt,
    metaDescription,
    bodyHtml,
    bodyMarkdown,
    bodyMedia,
    locale,
    publishedAt,
    updatedAt,
    cover,
    coverAlt,
    listUrl,
    alternates,
    preview,
    tags,
    comments,
    extras,
    reactions,
    generatedImage,
}: App.Data.Content.PublicArticleData) {
    const { t, formatDate } = useTranslation();
    const canonical = alternates[locale];

    return (
        <>
            <Seo
                title={seoTitle ?? title}
                description={metaDescription}
                canonical={canonical}
                alternates={alternates}
                robots={
                    preview
                        ? 'noindex,nofollow'
                        : noindex
                          ? 'noindex,follow'
                          : undefined
                }
                image={ogImage ?? cover?.src ?? generatedImage}
                type="article"
                publishedAt={publishedAt}
                jsonLd={{
                    '@context': 'https://schema.org',
                    '@type': 'Article',
                    headline: title,
                    ...(metaDescription
                        ? { description: metaDescription }
                        : {}),
                    ...(canonical ? { url: canonical } : {}),
                    ...(cover || generatedImage
                        ? { image: cover?.src ?? generatedImage }
                        : {}),
                    inLanguage: locale,
                    ...(publishedAt ? { datePublished: publishedAt } : {}),
                    ...(updatedAt ? { dateModified: updatedAt } : {}),
                }}
            />

            <PublicChrome>
                {preview && <ContentPreviewBar preview={preview} />}
                <Section spacing="default" container="reading">
                    <Stack gap="relaxed">
                        <article>
                            <Stack gap="default">
                                <Link href={listUrl}>
                                    {t('articles.backToList')}
                                </Link>
                                <Stack gap="tight">
                                    <Heading level={1} variant="page">
                                        {title}
                                    </Heading>
                                    {(publishedAt || extras.readingMinutes) && (
                                        <Text variant="caption" tone="muted">
                                            {[
                                                publishedAt &&
                                                    t('articles.publishedOn', {
                                                        date: formatDate(
                                                            publishedAt,
                                                            {
                                                                dateStyle:
                                                                    'long',
                                                            },
                                                        ),
                                                    }),
                                                extras.readingMinutes &&
                                                    t('articles.readingTime', {
                                                        minutes:
                                                            extras.readingMinutes,
                                                    }),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </Text>
                                    )}
                                    <TagList
                                        label={t('articles.tagsLabel')}
                                        items={tags.map((tag) => ({
                                            id: tag.slug,
                                            label: tag.name,
                                            href: tag.url,
                                        }))}
                                    />
                                    {excerpt && (
                                        <Text variant="lead" tone="muted">
                                            {excerpt}
                                        </Text>
                                    )}
                                </Stack>
                                {cover && (
                                    <Image
                                        src={cover.src}
                                        srcset={cover.srcset}
                                        sources={cover.sources}
                                        width={cover.width}
                                        height={cover.height}
                                        alt={coverAlt}
                                        sizes="(min-width: 48rem) 48rem, 100vw"
                                        priority
                                        frame="wide"
                                    />
                                )}
                                {extras.series && (
                                    <ArticleSeriesBox
                                        title={t('articles.series', {
                                            name: extras.series.name,
                                        })}
                                        parts={extras.series.parts.map(
                                            (part) => ({
                                                ...part,
                                                partLabel: t(
                                                    'articles.seriesPart',
                                                    {
                                                        part: part.part,
                                                    },
                                                ),
                                            }),
                                        )}
                                    />
                                )}
                                <TableOfContents
                                    label={t('articles.contents')}
                                    headings={extras.headings}
                                    containerId="article-body"
                                />
                                <div id="article-body">
                                    <ContentBody
                                        bodyHtml={bodyHtml}
                                        bodyMarkdown={bodyMarkdown}
                                        bodyMedia={bodyMedia}
                                        labels={{
                                            copy: t('markdown.copy'),
                                            copied: t('markdown.copied'),
                                        }}
                                    />
                                </div>
                            </Stack>
                        </article>
                        {canonical && (
                            <ShareButtons url={canonical} title={title} />
                        )}
                        {reactions && (
                            <ReactionBar
                                reactions={reactions}
                                reload="reactions"
                            />
                        )}
                        {extras.cta && <ArticleCta {...extras.cta} />}
                        {(extras.related.length > 0 ||
                            extras.previous ||
                            extras.next) && (
                            <Stack gap="default">
                                <RelatedArticles
                                    title={t('articles.related')}
                                    items={extras.related.map((item) => ({
                                        title: item.title,
                                        url: item.url,
                                        meta: item.publishedAt
                                            ? formatDate(item.publishedAt, {
                                                  dateStyle: 'medium',
                                              })
                                            : undefined,
                                    }))}
                                />
                                <ArticleNeighbours
                                    label={t('articles.neighboursLabel')}
                                    previous={
                                        extras.previous
                                            ? {
                                                  label: t('articles.previous'),
                                                  title: extras.previous.title,
                                                  url: extras.previous.url,
                                              }
                                            : undefined
                                    }
                                    next={
                                        extras.next
                                            ? {
                                                  label: t('articles.next'),
                                                  title: extras.next.title,
                                                  url: extras.next.url,
                                              }
                                            : undefined
                                    }
                                />
                            </Stack>
                        )}
                        {comments && <CommentSection comments={comments} />}
                    </Stack>
                </Section>
            </PublicChrome>
        </>
    );
}
