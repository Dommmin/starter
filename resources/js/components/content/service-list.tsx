import {
    Card,
    CardContent,
    Grid,
    Heading,
    Image,
    Link,
    NumberedList,
    SplitLayout,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useComposition } from '@/hooks/use-composition';
import { useTranslation } from '@/i18n';

type ServiceListProps = {
    items: App.Data.Content.PublicServiceSummaryData[];
    /** Level of each service heading, one below the heading above the list. */
    headingLevel: 2 | 3;
    /** Text beside the list in the `numbered-beside-lead` layout. */
    lead?: string;
    /** Date of the last update on each card of the `text-cards` layout. */
    showUpdated?: boolean;
};

/**
 * Services in the layout of the active composition (`serviceList`): shared by
 * the service list page and the services section of the home page.
 */
export function ServiceList({
    items,
    headingLevel,
    lead,
    showUpdated = false,
}: ServiceListProps) {
    const { t, formatDate } = useTranslation();
    const { serviceList } = useComposition();

    const numbered = items.map((item) => ({
        id: item.url,
        title: item.title,
        href: item.url,
        description: item.summary ?? undefined,
    }));

    if (serviceList === 'numbered-feature') {
        return (
            <NumberedList
                headingLevel={headingLevel}
                size="feature"
                items={numbered}
            />
        );
    }

    if (serviceList === 'numbered-beside-lead') {
        const list = (
            <NumberedList headingLevel={headingLevel} items={numbered} />
        );

        return lead ? (
            <SplitLayout
                ratio="primary-narrow"
                gap="relaxed"
                stickyPrimary
                primary={
                    <Text variant="lead" tone="muted">
                        {lead}
                    </Text>
                }
                secondary={list}
            />
        ) : (
            list
        );
    }

    if (serviceList === 'numbered-cover-cards') {
        return (
            <Grid layout={items.length === 2 ? 'split' : 'cards'}>
                {items.map((item, index) => (
                    <Card key={item.url}>
                        {item.cover && (
                            <Image
                                src={item.cover.src}
                                srcset={item.cover.srcset}
                                sources={item.cover.sources}
                                width={item.cover.width}
                                height={item.cover.height}
                                alt={item.coverAlt}
                                sizes="(min-width: 64rem) 33vw, 100vw"
                                frame="wide"
                                fit="cover"
                            />
                        )}
                        <CardContent>
                            <Stack gap="tight">
                                <Text variant="label" tone="primary" as="p">
                                    {String(index + 1).padStart(2, '0')}
                                </Text>
                                <Heading level={headingLevel} variant="section">
                                    <Link href={item.url}>{item.title}</Link>
                                </Heading>
                                {item.summary && <Text>{item.summary}</Text>}
                            </Stack>
                        </CardContent>
                    </Card>
                ))}
            </Grid>
        );
    }

    return (
        <Grid layout="cards">
            {items.map((item) => (
                <Card key={item.url}>
                    <CardContent>
                        <Stack gap="tight">
                            <Heading level={headingLevel} variant="group">
                                <Link href={item.url}>{item.title}</Link>
                            </Heading>
                            {item.summary && (
                                <Text tone="muted">{item.summary}</Text>
                            )}
                            {showUpdated && item.updatedAt && (
                                <Text variant="caption" tone="muted">
                                    {t('services.updatedOn', {
                                        date: formatDate(item.updatedAt, {
                                            dateStyle: 'long',
                                        }),
                                    })}
                                </Text>
                            )}
                        </Stack>
                    </CardContent>
                </Card>
            ))}
        </Grid>
    );
}
