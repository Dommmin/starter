import {
    Button,
    Heading,
    NumberedList,
    Section,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type NextStepsProps = {
    services?: App.Data.Content.PublicRelatedLinkData[];
    contactUrl?: string | null;
};

/**
 * The path onward from a project or a service: the related services as a
 * numbered list of links (when given) and a primary button to the contact
 * section of the home page. Renders nothing without either, in every visual
 * direction.
 */
export function NextSteps({ services = [], contactUrl }: NextStepsProps) {
    const { t } = useTranslation();

    if (services.length === 0 && !contactUrl) {
        return null;
    }

    return (
        <Section spacing="default" container="wide">
            <Stack gap="relaxed">
                {services.length > 0 && (
                    <Stack gap="default">
                        <Heading level={2} variant="section">
                            {t('projects.servicesHeading')}
                        </Heading>
                        <NumberedList
                            headingLevel={3}
                            items={services.map((service) => ({
                                id: service.url,
                                title: service.title,
                                href: service.url,
                            }))}
                        />
                    </Stack>
                )}
                {contactUrl && (
                    <div>
                        <Button variant="primary" size="lg" href={contactUrl}>
                            {t('nextSteps.contact')}
                        </Button>
                    </div>
                )}
            </Stack>
        </Section>
    );
}
