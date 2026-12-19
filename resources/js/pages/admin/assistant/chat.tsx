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
import type { ChatComposerHandle } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { chat } from '@/routes/admin/assistant';
import { index as systemIndex } from '@/routes/admin/system';

const POLL_INTERVAL_MS = 2000;

const POLLED_PROPS = [
    'conversations',
    'conversationId',
    'messages',
    'run',
    'changeSets',
];

const UNAVAILABLE_REASONS = [
    'disabled',
    'feature',
    'queue',
    'provider',
] as const;

type UnavailableReason = (typeof UNAVAILABLE_REASONS)[number];

/** The conversation a visit of this screen opens, `null` for a new one. */
function conversationOf(url: string | URL | undefined): string | null {
    if (url === undefined) {
        return null;
    }

    const base = chat.definition.url.split('/{')[0];
    const { pathname } = new URL(String(url), window.location.origin);

    if (!pathname.startsWith(base)) {
        return null;
    }

    const rest = pathname.slice(base.length).replace(/^\/+|\/+$/g, '');

    return rest === '' ? null : rest;
}

/**
 * The assistant screen: the conversations of the author, the thread of the
 * chosen one and every change set of it still waiting for a decision. The answer is
 * written by a queued job, so the screen polls only while one is running.
 */
export default function AdminAssistantChat({
    conversations,
    conversationId,
    messages,
    run,
    changeSets,
    available,
    reason,
}: App.Data.Admin.Assistant.ChatPageData) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const [prompt, setPrompt] = useState('');
    const composerRef = useRef<ChatComposerHandle>(null);

    // A picked example goes into the field with the caret, so Enter sends it.
    function pickExample(example: string) {
        setPrompt(example);
        composerRef.current?.focus();
    }
    const [isNavigating, setIsNavigating] = useState(false);
    const [isDesktop, setIsDesktop] = useState(false);

    const isRunActive = run?.status === 'queued' || run?.status === 'running';
    const isRunActiveRef = useRef(isRunActive);
    const conversationIdRef = useRef(conversationId);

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
        conversationIdRef.current = conversationId;
    }, [conversationId]);

    useEffect(() => {
        const stopListening = router.on('start', (event) => {
            const visit = (
                event as unknown as
                    | {
                          detail?: {
                              visit?: {
                                  method?: string;
                                  url?: string | URL;
                                  only?: string[];
                              };
                          };
                      }
                    | undefined
            )?.detail?.visit;

            // Only opening another conversation replaces the thread with the
            // skeleton: a poll of a running answer refreshes this thread, and
            // sending, undoing or publishing stays on the same conversation.
            if (visit === undefined || isRunActiveRef.current) {
                return;
            }

            if (
                visit.only !== undefined ||
                (visit.method ?? '').toLowerCase() !== 'get'
            ) {
                return;
            }

            if (conversationOf(visit.url) === conversationIdRef.current) {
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

    const unavailableReasons: Record<UnavailableReason, string> = {
        disabled: t('admin.assistant.chat.unavailable.disabled'),
        feature: t('admin.assistant.chat.unavailable.feature'),
        queue: t('admin.assistant.chat.unavailable.queue'),
        provider: t('admin.assistant.chat.unavailable.provider'),
    };
    const reasonKey: UnavailableReason = UNAVAILABLE_REASONS.includes(
        reason as UnavailableReason,
    )
        ? (reason as UnavailableReason)
        : 'disabled';

    return (
        <>
            <Head title={t('admin.assistant.chat.title')} />
            <Stack gap="default">
                <PageHeader
                    density="compact"
                    title={t('admin.assistant.chat.title')}
                    actions={
                        available ? (
                            <Button variant="secondary" href={chat.url()}>
                                {t('admin.assistant.chat.newConversation')}
                            </Button>
                        ) : undefined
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
                                        onPickExample={pickExample}
                                    />
                                    {changeSets.map((changeSet) => (
                                        <ChangeSetCard
                                            key={changeSet.id}
                                            changeSet={changeSet}
                                            isRunActive={isRunActive}
                                        />
                                    ))}
                                    <MessageComposer
                                        ref={composerRef}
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
                        description={unavailableReasons[reasonKey]}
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
