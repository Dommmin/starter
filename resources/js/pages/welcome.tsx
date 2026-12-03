import { usePage } from '@inertiajs/react';
import { HomeSections } from '@/components/home/home-sections';
import { BackToTop, PublicChrome, Seo } from '@/design-system/primitives';
import { useVisualDirection } from '@/hooks/use-visual-direction';
import { useTranslation } from '@/i18n';

type WelcomeProps = App.Data.Content.WelcomePageData;

export default function Welcome() {
    const { locale } = useTranslation();
    const page = usePage<WelcomeProps>();
    const { seo, contactForm, sections } = page.props;
    const alternateUrls =
        (page.props as { i18n?: { alternateUrls?: Record<string, string> } })
            .i18n?.alternateUrls ?? {};
    const canonicalUrl = alternateUrls[locale];
    const direction = useVisualDirection();
    const headerOverlay =
        direction === 'editorial' &&
        sections[0]?.type === 'hero' &&
        sections[0].content.image !== null;

    return (
        <>
            <Seo
                canonical={canonicalUrl}
                alternates={alternateUrls}
                jsonLd={[
                    page.props.organizationJsonLd,
                    {
                        '@context': 'https://schema.org',
                        '@type': 'WebSite',
                        name: seo.siteName,
                        url: canonicalUrl ?? seo.canonical,
                        inLanguage: locale,
                        ...(seo.defaultDescription
                            ? { description: seo.defaultDescription }
                            : {}),
                    },
                ]}
            />

            <PublicChrome headerOverlay={headerOverlay}>
                <HomeSections
                    sections={sections}
                    contactForm={contactForm}
                    fallbackTitle={seo.siteName}
                />
                <BackToTop />
            </PublicChrome>
        </>
    );
}
