import {
    Button,
    Heading,
    NumberedList,
    Section,
    Stack,
} from '@/design-system/primitives';
import { useComposition } from '@/hooks/use-composition';
import { useTranslation } from '@/i18n';

type NextStepsProps = {
    /** Heading of the related list. */
    heading: string;
    links: App.Data.Content.PublicRelatedLinkData[];
    contactUrl?: string | null;
    /** The container of the page body, so the block keeps its text axis. */
    container: 'reading' | 'wide';
};

/**
 * The path onward from a project or a service: the related records as a
 * numbered list of links and a primary button to the contact section of the
 * home page. A composition with a quote band carries that button there
 * (`QuoteCta`), so the page never has two. Renders nothing without either.
 */
export function NextSteps({
    heading,
    links,
    contactUrl,
    container,
}: NextStepsProps) {
    const { t } = useTranslation();
    const { quoteCta } = useComposition();
    const contactHref = quoteCta === 'none' ? contactUrl : null;

    if (links.length === 0 && !contactHref) {
        return null;
    }

    return (
        <Section spacing="default" container={container}>
            <Stack gap="relaxed">
                {links.length > 0 && (
                    <Stack gap="default">
                        <Heading level={2} variant="section">
                            {heading}
                        </Heading>
                        <NumberedList
                            headingLevel={3}
                            items={links.map((link) => ({
                                id: link.url,
                                title: link.title,
                                href: link.url,
                            }))}
                        />
                    </Stack>
                )}
                {contactHref && (
                    <div>
                        <Button variant="primary" size="lg" href={contactHref}>
                            {t('nextSteps.contact')}
                        </Button>
                    </div>
                )}
            </Stack>
        </Section>
    );
}
