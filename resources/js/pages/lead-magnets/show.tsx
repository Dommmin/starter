import {
    Heading,
    Image,
    LeadMagnetOffer,
    PublicChrome,
    Section,
    Seo,
    Stack,
    Text,
} from '@/design-system/primitives';

/** Public page of one material offered for a newsletter sign-up. */
export default function LeadMagnetShow({
    offer,
    canonical,
    locale,
    alternates,
    cover,
    coverAlt,
    ogImage,
}: App.Data.Content.LeadMagnetPageData) {
    return (
        <>
            <Seo
                title={offer.title}
                description={offer.description}
                canonical={canonical}
                alternates={alternates}
                image={ogImage ?? undefined}
                jsonLd={{
                    '@context': 'https://schema.org',
                    '@type': 'WebPage',
                    name: offer.title,
                    description: offer.description,
                    url: canonical,
                    inLanguage: locale,
                }}
            />

            {/* The material form already signs up for the newsletter. */}
            <PublicChrome newsletterSignup={false}>
                <Section spacing="default" container="reading">
                    <Stack gap="relaxed">
                        <Stack gap="tight">
                            <Heading level={1} variant="page">
                                {offer.title}
                            </Heading>
                            {offer.description && (
                                <Text variant="lead" tone="muted">
                                    {offer.description}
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
                                frame="wide"
                                priority
                            />
                        )}
                        <LeadMagnetOffer
                            slug={offer.slug}
                            ctaLabel={offer.ctaLabel}
                            source="page"
                        />
                    </Stack>
                </Section>
            </PublicChrome>
        </>
    );
}
