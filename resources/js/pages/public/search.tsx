import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    Button,
    EmptyState,
    Heading,
    Inline,
    Link,
    PublicChrome,
    Section,
    Seo,
    Stack,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

const TYPES = ['page', 'article', 'project', 'service'] as const;

/**
 * Public search results. Works without JavaScript: the form is a plain GET
 * to the same address, the server renders the results. Not indexed; the
 * pages it lists are.
 */
export default function PublicSearch({
    query,
    results,
    tooShort,
}: App.Data.Search.PublicSearchPageData) {
    const { t } = useTranslation();
    const { search } = usePage().props;
    const action = search?.url ?? '';
    const [value, setValue] = useState(query);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(action, { q: value.trim() }, { preserveScroll: false });
    }

    const groups = TYPES.map((type) => ({
        type,
        items: results.filter((result) => result.type === type),
    })).filter((group) => group.items.length > 0);

    return (
        <>
            <Seo
                title={t('search.title')}
                description={t('search.description')}
                robots="noindex,follow"
            />

            <PublicChrome>
                <Section spacing="default" container="reading">
                    <Stack gap="relaxed">
                        <Stack gap="tight">
                            <Heading level={1} variant="page">
                                {t('search.title')}
                            </Heading>
                            <Text variant="lead" tone="muted">
                                {t('search.description')}
                            </Text>
                        </Stack>

                        <form
                            action={action}
                            method="get"
                            role="search"
                            onSubmit={submit}
                        >
                            <Inline gap="default" align="end">
                                <TextField
                                    name="q"
                                    type="search"
                                    label={t('search.fieldLabel')}
                                    value={value}
                                    onChange={setValue}
                                    placeholder={t('search.placeholder')}
                                    autoComplete="off"
                                />
                                <Button type="submit">
                                    {t('search.submit')}
                                </Button>
                            </Inline>
                        </form>

                        {query === '' ? (
                            <Text tone="muted">{t('search.prompt')}</Text>
                        ) : tooShort ? (
                            <Text tone="muted">{t('search.tooShort')}</Text>
                        ) : results.length === 0 ? (
                            <EmptyState title={t('search.empty', { query })} />
                        ) : (
                            <Stack gap="relaxed">
                                <Heading level={2} variant="section">
                                    {t('search.summary', { query })}
                                </Heading>
                                {groups.map((group) => (
                                    <Stack gap="default" key={group.type}>
                                        <Heading level={3} variant="subsection">
                                            {t(`search.groups.${group.type}`)}
                                        </Heading>
                                        <Stack gap="default">
                                            {group.items.map((item) => (
                                                <Stack
                                                    gap="tight"
                                                    key={item.url}
                                                >
                                                    <Link href={item.url}>
                                                        {item.title}
                                                    </Link>
                                                    {item.excerpt && (
                                                        <Text
                                                            tone="muted"
                                                            variant="caption"
                                                        >
                                                            {item.excerpt}
                                                        </Text>
                                                    )}
                                                </Stack>
                                            ))}
                                        </Stack>
                                    </Stack>
                                ))}
                            </Stack>
                        )}
                    </Stack>
                </Section>
            </PublicChrome>
        </>
    );
}
