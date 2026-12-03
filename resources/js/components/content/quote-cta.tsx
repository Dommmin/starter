import { usePage } from '@inertiajs/react';
import { Button, CTA } from '@/design-system/primitives';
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

    if (direction !== 'industrial' || (!email && !phone)) {
        return null;
    }

    return (
        <CTA
            title={t('quote.title')}
            description={t('quote.description')}
            tone="inverted"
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
                            variant="secondary"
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
