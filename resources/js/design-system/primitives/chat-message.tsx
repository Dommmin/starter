import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type ChatMessageRole = 'user' | 'assistant';

export type ChatMessageProps = {
    role: ChatMessageRole;
    /** Who wrote the message, shown above its text. */
    author: string;
    /** When it was written, already formatted for the locale. */
    time?: string;
    children: ReactNode;
    className?: never;
    style?: never;
};

/**
 * One message of a conversation: the person's message on the subtle
 * surface at the end of the row, the answer of the assistant without a
 * background. Lines stay near 70 characters; on phones the message takes
 * the whole width.
 */
export function ChatMessage({
    role,
    author,
    time,
    children,
}: ChatMessageProps) {
    const isUser = role === 'user';

    return (
        <div
            data-role={role}
            className={cn(
                'flex w-full',
                isUser ? 'justify-end' : 'justify-start',
            )}
        >
            <div
                className={cn(
                    'w-full max-w-[70ch] text-sm leading-relaxed text-foreground',
                    isUser && 'rounded-lg bg-surface-subtle px-3 py-2',
                )}
            >
                <p className="mb-1 text-xs text-muted-foreground">
                    {author}
                    {time && <span> · {time}</span>}
                </p>
                <div className="whitespace-pre-line">{children}</div>
            </div>
        </div>
    );
}
