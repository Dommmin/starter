import { router, usePage } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { useState } from 'react';
import {
    Button,
    ConfirmDialog,
    Heading,
    Icon,
    ItemList,
    notify,
    Stack,
    Surface,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type NewsletterSendProps = {
    newsletterSend?: { locale: string; sentAt: string | null }[];
};

/**
 * Send a published article to the subscribers of its language, once. Rendered
 * only when the server shares `newsletterSend`: module on and permission to
 * send.
 */
export function ArticleNewsletterPanel({ sendUrl }: { sendUrl: string }) {
    const { newsletterSend } = usePage<NewsletterSendProps>().props;
    const { t, formatDate } = useTranslation();
    const [locale, setLocale] = useState<string | null>(null);
    const [isSending, setIsSending] = useState(false);

    if (!newsletterSend) {
        return null;
    }

    function send() {
        router.post(
            sendUrl,
            { locale },
            {
                preserveScroll: true,
                onStart: () => setIsSending(true),
                onFinish: () => {
                    setIsSending(false);
                    setLocale(null);
                },
                onError: (errors) => {
                    const message = Object.values(errors)[0];

                    if (message) {
                        notify({ tone: 'danger', message });
                    }
                },
            },
        );
    }

    return (
        <Surface tone="default" padding="default" radius="default" border>
            <Stack gap="default">
                <Stack gap="tight">
                    <Heading level={2} variant="group">
                        {t('admin.newsletter.sendTitle')}
                    </Heading>
                    <Text variant="caption" tone="muted">
                        {newsletterSend.length === 0
                            ? t('admin.newsletter.sendUnpublished')
                            : t('admin.newsletter.sendDescription')}
                    </Text>
                </Stack>
                {newsletterSend.length > 0 && (
                    <ItemList
                        items={newsletterSend.map((entry) => ({
                            id: entry.locale,
                            content: (
                                <>
                                    {entry.locale.toUpperCase()}
                                    <Text variant="caption" tone="muted">
                                        {entry.sentAt
                                            ? t('admin.newsletter.sentAt', {
                                                  date: formatDate(
                                                      entry.sentAt,
                                                  ),
                                              })
                                            : t('admin.newsletter.notSent')}
                                    </Text>
                                </>
                            ),
                            end: entry.sentAt ? undefined : (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setLocale(entry.locale)}
                                >
                                    <Icon icon={Send} size="sm" />
                                    {t('admin.newsletter.send')}
                                </Button>
                            ),
                        }))}
                    />
                )}
            </Stack>

            <ConfirmDialog
                open={locale !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setLocale(null);
                    }
                }}
                title={t('admin.newsletter.sendConfirmTitle', {
                    locale: (locale ?? '').toUpperCase(),
                })}
                description={t('admin.newsletter.sendConfirmDescription')}
                confirmLabel={t('admin.newsletter.send')}
                cancelLabel={t('admin.newsletter.cancel')}
                closeLabel={t('actions.close')}
                isPending={isSending}
                onConfirm={send}
            />
        </Surface>
    );
}
