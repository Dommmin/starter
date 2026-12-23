import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    Alert,
    Button,
    CheckboxField,
    ConfirmDialog,
    EmptyState,
    Heading,
    Inline,
    ItemList,
    notify,
    SelectField,
    Stack,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useVisitSuccess } from '@/hooks/use-visit-success';
import { useTranslation } from '@/i18n';
import { focusFirstError } from '@/lib/focus-first-error';
import { destroy, index, store } from '@/routes/api-tokens';

type Props = App.Data.Settings.ApiTokensPageData;

const LIFETIMES = [30, 90, 365];
const FIELD_ORDER = ['name', 'days'] as const;

export default function ApiTokens({
    tokens,
    canIssue,
    canPublish,
    endpoint,
}: Props) {
    const { t, formatDate } = useTranslation();
    const form = useForm({ name: '', days: '90', publish: false });
    const [createdToken, setCreatedToken] = useState<string | null>(null);
    // Kept after the question closes: the success below needs its address.
    const [revoking, setRevoking] = useState<Props['tokens'][number] | null>(
        null,
    );
    const [asking, setAsking] = useState(false);
    useVisitSuccess(destroy(revoking?.id ?? 0), () => setCreatedToken(null));

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.submit(store(), {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.flash as { apiToken?: string } | undefined;
                setCreatedToken(flash?.apiToken ?? null);
                form.reset();
            },
            onError: (errors) => focusFirstError(errors, FIELD_ORDER),
        });
    }

    const copy = (token: string) => {
        void navigator.clipboard.writeText(token).then(() =>
            notify({
                tone: 'success',
                message: t('settings.apiTokens.copied'),
            }),
        );
    };

    const revoke = (id: number) => {
        // Closed before the answer: a request repeated after the password
        // prompt does not run its callbacks.
        setAsking(false);
        router.delete(destroy(id), { preserveScroll: true });
    };

    const date = (value: string) => formatDate(value, { dateStyle: 'medium' });

    return (
        <>
            <Head title={t('settings.apiTokens.pageTitle')} />

            <Stack gap="relaxed">
                <Stack gap="tight">
                    <Heading level={1} variant="group">
                        {t('settings.apiTokens.heading')}
                    </Heading>
                    <Text tone="muted">{t('settings.apiTokens.intro')}</Text>
                    <Text variant="caption" tone="muted">
                        {t('settings.apiTokens.endpoint')}: {endpoint}
                    </Text>
                </Stack>

                {canIssue ? (
                    <form onSubmit={submit} noValidate>
                        <Stack gap="default">
                            <TextField
                                id="name"
                                name="name"
                                label={t('settings.apiTokens.name')}
                                description={t('settings.apiTokens.nameHint')}
                                value={form.data.name}
                                onChange={(value) =>
                                    form.setData('name', value)
                                }
                                error={form.errors.name}
                                required
                            />
                            <SelectField
                                id="days"
                                name="days"
                                label={t('settings.apiTokens.lifetime')}
                                value={form.data.days}
                                onChange={(value) =>
                                    form.setData('days', value)
                                }
                                error={form.errors.days}
                                options={LIFETIMES.map((count) => ({
                                    value: String(count),
                                    label: t('settings.apiTokens.days', {
                                        count,
                                    }),
                                }))}
                            />
                            {canPublish && (
                                <CheckboxField
                                    name="publish"
                                    label={t('settings.apiTokens.publish')}
                                    description={t(
                                        'settings.apiTokens.publishHint',
                                    )}
                                    checked={form.data.publish}
                                    onChange={(checked) =>
                                        form.setData('publish', checked)
                                    }
                                />
                            )}
                            <Stack gap="none" align="start">
                                <Button
                                    type="submit"
                                    isPending={form.processing}
                                >
                                    {t('settings.apiTokens.create')}
                                </Button>
                            </Stack>
                        </Stack>
                    </form>
                ) : (
                    <Alert title={t('settings.apiTokens.requirements')} />
                )}

                {createdToken && (
                    <Stack gap="tight">
                        <TextField
                            name="createdToken"
                            label={t('settings.apiTokens.newToken')}
                            description={t('settings.apiTokens.once')}
                            value={createdToken}
                            onChange={() => undefined}
                        />
                        <Inline gap="tight">
                            <Button
                                variant="outline"
                                onClick={() => copy(createdToken)}
                            >
                                {t('settings.apiTokens.copy')}
                            </Button>
                        </Inline>
                    </Stack>
                )}

                <Stack gap="default">
                    <Heading level={2} variant="group">
                        {t('settings.apiTokens.list')}
                    </Heading>
                    {tokens.length === 0 ? (
                        <EmptyState
                            icon={KeyRound}
                            title={t('settings.apiTokens.emptyTitle')}
                            description={t(
                                'settings.apiTokens.emptyDescription',
                            )}
                        />
                    ) : (
                        <ItemList
                            items={tokens.map((token) => ({
                                id: String(token.id),
                                content: (
                                    <Stack gap="none">
                                        <Text variant="label">
                                            {token.name} ·{' '}
                                            {token.canPublish
                                                ? t(
                                                      'settings.apiTokens.canPublish',
                                                  )
                                                : t(
                                                      'settings.apiTokens.draftsOnly',
                                                  )}
                                        </Text>
                                        <Text variant="caption">
                                            {[
                                                token.createdAt &&
                                                    t(
                                                        'settings.apiTokens.created',
                                                        {
                                                            date: date(
                                                                token.createdAt,
                                                            ),
                                                        },
                                                    ),
                                                token.lastUsedAt
                                                    ? t(
                                                          'settings.apiTokens.lastUsed',
                                                          {
                                                              date: date(
                                                                  token.lastUsedAt,
                                                              ),
                                                          },
                                                      )
                                                    : t(
                                                          'settings.apiTokens.neverUsed',
                                                      ),
                                                token.expiresAt &&
                                                    t(
                                                        'settings.apiTokens.expires',
                                                        {
                                                            date: date(
                                                                token.expiresAt,
                                                            ),
                                                        },
                                                    ),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </Text>
                                    </Stack>
                                ),
                                end: (
                                    <Button
                                        variant="outline"
                                        onClick={() => {
                                            setRevoking(token);
                                            setAsking(true);
                                        }}
                                    >
                                        {t('settings.apiTokens.revoke')}
                                    </Button>
                                ),
                            }))}
                        />
                    )}
                </Stack>
            </Stack>

            <ConfirmDialog
                open={asking}
                onOpenChange={setAsking}
                tone="destructive"
                title={t('settings.apiTokens.revokeTitle')}
                description={t('settings.apiTokens.revokeDescription', {
                    name: revoking?.name ?? '',
                })}
                confirmLabel={t('settings.apiTokens.revoke')}
                cancelLabel={t('settings.apiTokens.cancel')}
                closeLabel={t('actions.close')}
                onConfirm={() => revoking && revoke(revoking.id)}
            />
        </>
    );
}

ApiTokens.layout = {
    breadcrumbs: [{ title: 'API tokens', href: index() }],
};
