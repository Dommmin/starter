import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage, usePoll } from '@inertiajs/react';
import {
    Alert,
    Button,
    DisclosureCard,
    EmptyState,
    PageHeader,
    SplitLayout,
    Stack,
    Surface,
} from '@/design-system/primitives';
import { ChangeSetCard } from '@/components/admin/assistant/change-set-card';
import { ConversationList } from '@/components/admin/assistant/conversation-list';
import { MessageComposer } from '@/components/admin/assistant/message-composer';
import { MessageThread } from '@/components/admin/assistant/message-thread';
import { useTranslation } from '@/i18n';
import { chat } from '@/routes/admin/assistant';
import { index as systemIndex } from '@/routes/admin/system';

const POLL_INTERVAL_MS = 2000;

const POLLED_PROPS = [
    'conversations',
    'conversationId',
    'messages',
    'run',
    'changeSet',
];

const UNAVAILABLE_REASONS = ['disabled', 'feature', 'queue', 'provider'];

/**
 * The assistant screen: the conversations of the author, the thread of the
 * chosen one and the change set its last message wrote into. The answer is
 * written by a queued job, so the screen polls only while one is running.
 */
export default function AdminAssistantChat({
    conversations,
    conversationId,
    messages,
    run,
    changeSet,
    available,
    reason,
}: App.Data.Admin.Assistant.ChatPageData) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const [prompt, setPrompt] = useState('');
    const [isNavigating, setIsNavigating] = useState(false);
    const [isDesktop, setIsDesktop] = useState(false);

    const isRunActive = run?.status === 'queued' || run?.status === 'running';
    const isRunActiveRef = useRef(isRunActive);

    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only: POLLED_PROPS },
        { autoStart: false },
    );

    useEffect(() => {
        if (isRunActive) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [isRunActive, start, stop]);

    useEffect(() => {
        isRunActiveRef.current = isRunActive;
    }, [isRunActive]);

    useEffect(() => {
        const stopListening = router.on('start', (event) => {
            const visit = (
                event as unknown as
                    | { detail?: { visit?: { only?: string[] } } }
                    | undefined
            )?.detail?.visit;

            // A poll of a running answer must never replace the thread with
            // the skeleton of a conversation that is still loading.
            if (isRunActiveRef.current || visit?.only !== undefined) {
                return;
            }

            setIsNavigating(true);
        });
        const stopFinishing = router.on('finish', () => setIsNavigating(false));

        return () => {
            stopListening();
            stopFinishing();
        };
    }, []);

    useEffect(() => {
        if (typeof window.matchMedia !== 'function') {
            return;
        }

        const query = window.matchMedia('(min-width: 1024px)');
        const update = () => setIsDesktop(query.matches);
        update();
        query.addEventListener('change', update);

        return () => query.removeEventListener('change', update);
    }, []);

    const list = (
        <ConversationList
            conversations={conversations}
            activeId={conversationId}
        />
    );

    const reasonKey = UNAVAILABLE_REASONS.includes(reason ?? '')
        ? reason
        : 'disabled';

    return (
        <>
            <Head title={t('admin.assistant.chat.title')} />
            <Stack gap="default">
                <PageHeader
                    density="compact"
                    title={t('admin.assistant.chat.title')}
                    actions={
                        <Button variant="secondary" href={chat.url()}>
                            {t('admin.assistant.chat.newConversation')}
                        </Button>
                    }
                />

                <Alert
                    tone="neutral"
                    title={t('admin.assistant.chat.privacy')}
                />

                {available ? (
                    <SplitLayout
                        ratio="sidebar"
                        primary={
                            isDesktop ? (
                                list
                            ) : (
                                <DisclosureCard
                                    title={t(
                                        'admin.assistant.chat.conversations',
                                        { count: conversations.length },
                                    )}
                                >
                                    {list}
                                </DisclosureCard>
                            )
                        }
                        secondary={
                            <Surface padding="compact">
                                <Stack gap="default">
                                    <MessageThread
                                        messages={messages}
                                        isLoading={isNavigating && !isRunActive}
                                        isPending={isRunActive}
                                        errorCode={
                                            run?.status === 'failed'
                                                ? (run.error ?? 'unknown')
                                                : null
                                        }
                                        onPickExample={setPrompt}
                                    />
                                    {changeSet && (
                                        <ChangeSetCard
                                            changeSet={changeSet}
                                            isRunActive={isRunActive}
                                        />
                                    )}
                                    <MessageComposer
                                        value={prompt}
                                        onChange={setPrompt}
                                        conversationId={conversationId}
                                        disabled={isRunActive}
                                        hint={
                                            isRunActive
                                                ? t(
                                                      'admin.assistant.chat.waitHint',
                                                  )
                                                : undefined
                                        }
                                    />
                                </Stack>
                            </Surface>
                        }
                    />
                ) : (
                    <EmptyState
                        title={t('admin.assistant.chat.unavailable.title')}
                        description={t(
                            `admin.assistant.chat.unavailable.${reasonKey}`,
                        )}
                        action={
                            auth.can.manageSiteSettings ? (
                                <Button variant="outline" href={systemIndex()}>
                                    {t(
                                        'admin.assistant.chat.unavailable.openSettings',
                                    )}
                                </Button>
                            ) : undefined
                        }
                    />
                )}
            </Stack>
        </>
    );
}
