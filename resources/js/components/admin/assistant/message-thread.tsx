import {
    Alert,
    Button,
    ChatMessage,
    ChatThread,
    EmptyState,
    Skeleton,
    Spinner,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type Message = App.Data.Admin.Assistant.ChatMessageData;

const EXAMPLE_KEYS = ['page', 'faq', 'tone'] as const;

const ERROR_CODES = [
    'budget',
    'provider',
    'forbidden',
    'timeout',
    'unknown',
] as const;

/**
 * The messages of one conversation with the state of the answer that is
 * being written, and the sentence for a failed run.
 */
export function MessageThread({
    messages,
    isLoading,
    isPending,
    errorCode,
    onPickExample,
}: {
    messages: Message[];
    isLoading: boolean;
    isPending: boolean;
    errorCode: string | null;
    onPickExample: (text: string) => void;
}) {
    const { t, formatDate } = useTranslation();

    if (isLoading) {
        return <Skeleton lines={3} />;
    }

    const examples: Record<(typeof EXAMPLE_KEYS)[number], string> = {
        page: t('admin.assistant.chat.examples.page'),
        faq: t('admin.assistant.chat.examples.faq'),
        tone: t('admin.assistant.chat.examples.tone'),
    };

    const errorTitles: Record<(typeof ERROR_CODES)[number], string> = {
        budget: t('admin.assistant.chat.errors.budget'),
        provider: t('admin.assistant.chat.errors.provider'),
        forbidden: t('admin.assistant.chat.errors.forbidden'),
        timeout: t('admin.assistant.chat.errors.timeout'),
        unknown: t('admin.assistant.chat.errors.unknown'),
    };
    const errorKey: (typeof ERROR_CODES)[number] = ERROR_CODES.includes(
        errorCode as (typeof ERROR_CODES)[number],
    )
        ? (errorCode as (typeof ERROR_CODES)[number])
        : 'unknown';

    const error =
        errorCode !== null && !isPending ? (
            <Alert tone="danger" title={errorTitles[errorKey]} />
        ) : null;

    if (messages.length === 0 && !isPending) {
        return (
            <Stack gap="default">
                {error}
                <EmptyState
                    title={t('admin.assistant.chat.empty.title')}
                    description={t('admin.assistant.chat.empty.description')}
                    action={
                        <Stack gap="tight" align="center">
                            {EXAMPLE_KEYS.map((key) => {
                                const text = examples[key];

                                return (
                                    <Button
                                        key={key}
                                        variant="outline"
                                        onClick={() => onPickExample(text)}
                                    >
                                        {text}
                                    </Button>
                                );
                            })}
                        </Stack>
                    }
                />
            </Stack>
        );
    }

    return (
        <Stack gap="default">
            <ChatThread label={t('admin.assistant.chat.threadLabel')}>
                {messages.map((message, index) => (
                    <ChatMessage
                        key={`${index}-${message.role}`}
                        role={message.role === 'user' ? 'user' : 'assistant'}
                        author={t(
                            message.role === 'user'
                                ? 'admin.assistant.chat.authorUser'
                                : 'admin.assistant.chat.authorAssistant',
                        )}
                        time={
                            message.createdAt
                                ? formatDate(message.createdAt, {
                                      timeStyle: 'short',
                                  })
                                : undefined
                        }
                    >
                        {message.content}
                    </ChatMessage>
                ))}
                {isPending && (
                    <ChatMessage
                        role="assistant"
                        author={t('admin.assistant.chat.authorAssistant')}
                    >
                        <Spinner label={t('admin.assistant.chat.working')} />
                    </ChatMessage>
                )}
            </ChatThread>
            {error}
        </Stack>
    );
}
