import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Button,
    Heading,
    PublicChrome,
    Section,
    Seo,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type NewsletterStatusProps = {
    action: 'confirm' | 'unsubscribe';
    /** Signed address to post to, or null when there is nothing left to do. */
    submitUrl: string | null;
};

/** Page behind the confirm and unsubscribe links of the newsletter mails. */
export default function NewsletterStatus({
    action,
    submitUrl,
}: NewsletterStatusProps) {
    const { t } = useTranslation();
    const [isPending, setIsPending] = useState(false);
    const title = t(`newsletter.${action}.title`);

    return (
        <>
            <Seo title={title} robots="noindex,nofollow" />
            <PublicChrome>
                <Section spacing="default" container="reading">
                    <Stack gap="default">
                        <Heading level={1} variant="page">
                            {title}
                        </Heading>
                        <Text>
                            {submitUrl
                                ? t(`newsletter.${action}.question`)
                                : t(`newsletter.${action}.done`)}
                        </Text>
                        {submitUrl && (
                            <div>
                                <Button
                                    isPending={isPending}
                                    disabled={isPending}
                                    onClick={() =>
                                        router.post(
                                            submitUrl,
                                            {},
                                            {
                                                onStart: () =>
                                                    setIsPending(true),
                                                onFinish: () =>
                                                    setIsPending(false),
                                            },
                                        )
                                    }
                                >
                                    {t(`newsletter.${action}.button`)}
                                </Button>
                            </div>
                        )}
                    </Stack>
                </Section>
            </PublicChrome>
        </>
    );
}
