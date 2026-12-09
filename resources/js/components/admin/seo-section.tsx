import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Heading,
    SearchPreview,
    SeoChecklist,
    SharePreview,
    Stack,
    Tabs,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { documentTitle } from '@/lib/document-title';
import { analyzeSeo, SEO_LIMITS, truncate } from '@/lib/seo-analysis';

export type SeoInsightsProps = {
    locale: string;
    /** Public path of this language version, e.g. "/pl/o-nas". */
    path: string;
    title: string;
    seoTitle: string;
    metaDescription: string;
    /** Text used as the description when the field is empty. */
    fallbackDescription: string;
    slug: string;
    keyword: string;
    noindex: boolean;
    /** Plain text of the body; `null` when the page is built from sections. */
    text: string | null;
    /** Sharing image of this record; the site default is used without it. */
    imageUrl: string | null;
};

/**
 * Live preview of the search result and the shared link, with hints, for the
 * values currently in the form (saved or not).
 */
export function SeoInsights(props: SeoInsightsProps) {
    const { t } = useTranslation();
    const page = usePage();
    const { seo } = page.props;
    const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');

    const title = documentTitle(props.seoTitle.trim() || props.title, page);
    const description =
        props.metaDescription.trim() || props.fallbackDescription.trim();
    const image = props.imageUrl ?? seo.defaultImage;
    const url = new URL(props.path, seo.canonical);

    const search = (
        <SearchPreview
            lang={props.locale}
            label={t('admin.seo.searchPreview')}
            device={device}
            siteName={seo.siteName}
            address={`${url.origin}${url.pathname.split('/').join(' › ')}`}
            title={truncate(title, SEO_LIMITS.titleMax)}
            description={truncate(
                description,
                device === 'desktop'
                    ? SEO_LIMITS.descriptionMax
                    : SEO_LIMITS.descriptionMobileMax,
            )}
        />
    );

    const checks = analyzeSeo({
        documentTitle: title,
        description: props.metaDescription,
        slug: props.slug,
        keyword: props.keyword,
        text: props.text,
        noindex: props.noindex || seo.noindex,
        hasImage: image !== null,
    });

    return (
        <Stack gap="default">
            <Heading level={4} variant="group">
                {t('admin.seo.searchPreview')}
            </Heading>
            <Tabs
                ariaLabel={t('admin.seo.device')}
                value={device}
                onValueChange={(value) =>
                    setDevice(value === 'mobile' ? 'mobile' : 'desktop')
                }
                items={[
                    {
                        value: 'desktop',
                        label: t('admin.seo.desktop'),
                        content: search,
                    },
                    {
                        value: 'mobile',
                        label: t('admin.seo.mobile'),
                        content: search,
                    },
                ]}
            />
            <Heading level={4} variant="group">
                {t('admin.seo.sharePreview')}
            </Heading>
            <SharePreview
                lang={props.locale}
                label={t('admin.seo.sharePreview')}
                image={image}
                noImageLabel={t('admin.seo.noImage')}
                domain={url.host}
                title={props.seoTitle.trim() || props.title}
                description={description}
            />
            <Heading level={4} variant="group">
                {t('admin.seo.hints')}
            </Heading>
            <SeoChecklist
                label={t('admin.seo.hints')}
                items={checks.map((check) => ({
                    id: check.id,
                    passed: check.passed,
                    text: t(`admin.seo.checks.${check.id}`),
                    stateLabel: t(
                        check.passed ? 'admin.seo.passed' : 'admin.seo.toDo',
                    ),
                }))}
            />
        </Stack>
    );
}
