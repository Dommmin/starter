import { useState } from 'react';
import type { Ref } from 'react';
import { router } from '@inertiajs/react';
import { ChatComposer } from '@/design-system/primitives';
import type { ChatComposerHandle } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { send } from '@/routes/admin/assistant/chat';

/**
 * The field the person writes a command in; the answer is queued and the
 * screen comes back to the conversation it belongs to.
 */
export function MessageComposer({
    value,
    onChange,
    conversationId,
    disabled,
    hint,
    ref,
}: {
    value: string;
    onChange: (value: string) => void;
    conversationId: string | null;
    disabled: boolean;
    hint?: string;
    /** Lets the screen move the caret into the field. */
    ref?: Ref<ChatComposerHandle>;
}) {
    const { t } = useTranslation();
    const [isSending, setIsSending] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);

    function submit() {
        setError(undefined);
        setIsSending(true);

        router.post(
            send.url(),
            {
                prompt: value,
                ...(conversationId === null
                    ? {}
                    : { conversation_id: conversationId }),
            },
            {
                preserveScroll: true,
                onSuccess: () => onChange(''),
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ??
                            t('admin.assistant.chat.sendFailed'),
                    ),
                onFinish: () => setIsSending(false),
            },
        );
    }

    return (
        <ChatComposer
            ref={ref}
            label={t('admin.assistant.chat.composerLabel')}
            value={value}
            onChange={onChange}
            onSubmit={submit}
            submitLabel={t('admin.assistant.chat.send')}
            isPending={isSending}
            disabled={disabled}
            hint={hint}
            error={error}
            sticky
        />
    );
}
