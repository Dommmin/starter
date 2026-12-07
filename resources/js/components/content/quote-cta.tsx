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
import { useVisualDirection } from '@/hooks/use-visual-direction';
import { useTranslation } from '@/i18n';

/**
 * High-contrast quote call to action of the Industrial direction, taking the
 * contact details from the shared `site` settings. Renders nothing in other
 * directions or when the site has neither an email nor a phone number.
 */
export function QuoteCta() {
    const { t } = useTranslation();
    const direction = useVisualDirection();
    const site = usePage().props.site as
        | App.Data.Settings.SiteSettingsData
        | undefined;
    const email = site?.contact.email;
    const phone = site?.contact.phone;

    if (
        (direction !== 'industrial' && direction !== 'professional') ||
        (!email && !phone)
    ) {
        return null;
    }

    if (direction === 'professional') {
        return (
            <CTA
                tone="default"
                title={t('quote.title')}
                description={t('quote.description')}
                actions={
                    <>
                        {email && (
                            <Button
                                variant="primary"
                                size="lg"
                                href={`mailto:${email}`}
                            >
                                {t('quote.email')}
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
                        {email && (
                            <Button
                                variant="primary"
                                size="lg"
                                href={`mailto:${email}`}
                            >
                                {t('quote.email')}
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
