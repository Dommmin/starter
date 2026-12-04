import {
    Heading,
    Inline,
    Link,
    Section,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type NextStepsProps = {
    services?: App.Data.Content.PublicRelatedLinkData[];
    contactUrl?: string | null;
};

/**
 * The path onward from a project or a service: the related services (when
 * given) and a link to the contact section of the home page. Renders nothing
 * without either, in every visual direction.
 */
export function NextSteps({ services = [], contactUrl }: NextStepsProps) {
    const { t } = useTranslation();

    if (services.length === 0 && !contactUrl) {
        return null;
    }

    return (
        <Section spacing="default" container="wide">
            <Stack gap="default">
                {services.length > 0 && (
                    <Stack gap="tight">
                        <Heading level={2} variant="section">
                            {t('projects.servicesHeading')}
                        </Heading>
                        <Inline gap="relaxed" wrap>
                            {services.map((service) => (
                                <Link key={service.url} href={service.url}>
                                    {service.title}
                                </Link>
                            ))}
                        </Inline>
                    </Stack>
                )}
                {contactUrl && (
                    <Link href={contactUrl}>{t('nextSteps.contact')}</Link>
                )}
            </Stack>
        </Section>
    );
}
