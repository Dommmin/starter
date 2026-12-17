import { usePage } from '@inertiajs/react';
import {
    Button,
    CTA,
    Heading,
    Inline,
    Section,
    SplitLayout,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useComposition } from '@/hooks/use-composition';
import { useTranslation } from '@/i18n';

type QuoteCtaProps = {
    /** Contact section of the home page; replaces the email button. */
    contactUrl?: string | null;
};

/**
 * High-contrast quote call to action, taking the contact details from the
 * shared `site` settings. With `contactUrl` the primary button leads to the
 * contact form. The `default` variant invites to describe a matter, because
 * professional services rarely start with a price. Renders nothing when the composition has no quote
 * CTA or when there is nothing to press.
 */
export function QuoteCta({ contactUrl }: QuoteCtaProps) {
    const { t } = useTranslation();
    const { quoteCta } = useComposition();
    const site = usePage().props.site as
        | App.Data.Settings.SiteSettingsData
        | undefined;
    const email = site?.contact.email;
    const phone = site?.contact.phone;

    const primary = contactUrl
        ? { href: contactUrl, label: t('nextSteps.contact') }
        : email
          ? { href: `mailto:${email}`, label: t('quote.email') }
          : null;

    if (quoteCta === 'none' || (!primary && !phone)) {
        return null;
    }

    if (quoteCta === 'default') {
        return (
            <CTA
                tone="default"
                title={t('quote.matterTitle')}
                description={t('quote.matterDescription')}
                actions={
                    <>
                        {primary && (
                            <Button
                                variant="primary"
                                size="lg"
                                href={primary.href}
                            >
                                {primary.label}
                            </Button>
                        )}
                        {phone && (
                            <Button
                                variant="outline"
                                size="lg"
                                href={`tel:${phone.replace(/[^+\d]/g, '')}`}
                            >
                                {phone}
                            </Button>
                        )}
                    </>
                }
            />
        );
    }

    return (
        <Section spacing="default" tone="inverted" container="wide">
            <SplitLayout
                ratio="even"
                gap="relaxed"
                primary={
                    <Stack gap="tight">
                        <Heading level={2} variant="page" tone="inverted">
                            {t('quote.title')}
                        </Heading>
                        <Text variant="lead" tone="inverted">
                            {t('quote.description')}
                        </Text>
                    </Stack>
                }
                secondary={
                    <Inline gap="default" wrap align="center">
                        {primary && (
                            <Button
                                variant="primary"
                                size="lg"
                                href={primary.href}
                            >
                                {primary.label}
                            </Button>
                        )}
                        {phone && (
                            <Button
                                variant="secondary"
                                size="lg"
                                href={`tel:${phone.replace(/[^+\d]/g, '')}`}
                            >
                                {phone}
                            </Button>
                        )}
                    </Inline>
                }
            />
        </Section>
    );
}
