import { usePage } from '@inertiajs/react';
import {
    DescriptionList,
    type DescriptionListItem,
    groupOpeningHours,
    Heading,
    Link,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

/**
 * Contact details and opening hours of the site settings, beside the contact
 * form. Renders nothing when the site publishes none of them.
 */
export function ContactDetails() {
    const { t } = useTranslation();
    const site = usePage().props.site as
        | App.Data.Settings.SiteSettingsData
        | undefined;
    const contact = site?.contact;

    if (!contact) {
        return null;
    }

    const hours = contact.openingHours
        ? groupOpeningHours(
              contact.openingHours,
              (day) => t(`weekdaysShort.${day}`),
              t('footer.closed'),
          )
        : [];
    const items: DescriptionListItem[] = hours.map((row) => ({
        id: row.days,
        label: row.days,
        value: row.hours,
    }));

    if (contact.phone) {
        items.push({
            id: 'phone',
            label: t('home.contactPhone'),
            value: (
                <Link href={`tel:${contact.phone.replace(/[^\d+]/g, '')}`}>
                    {contact.phone}
                </Link>
            ),
        });
    }

    if (contact.email) {
        items.push({
            id: 'email',
            label: t('home.contactEmail'),
            value: (
                <Link href={`mailto:${contact.email}`}>{contact.email}</Link>
            ),
        });
    }

    if (items.length === 0) {
        return null;
    }

    return (
        <Stack gap="default">
            <Heading level={3} variant="group">
                {hours.length > 0
                    ? t('footer.openingHours')
                    : t('home.contactDetailsTitle')}
            </Heading>
            <DescriptionList inline items={items} />
        </Stack>
    );
}
