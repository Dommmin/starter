import { router } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';
import { useTranslation } from '@/i18n';
import { Badge } from './badge';
import { Button } from './button';
import { CommentForm } from './comment-form';
import { ReactionBar } from './reaction-bar';

// The dialog is fetched only when somebody asks to delete.
const ConfirmDialog = lazy(() =>
    import('./confirm-dialog').then((module) => ({
        default: module.ConfirmDialog,
    })),
);

type CommentItemProps = {
    comment: App.Data.Comments.CommentData;
    storeUrl: string | null;
    participantsUrl: string | null;
};

/** One comment with its replies; a reply to a reply stays in the thread. */
export function CommentItem({
    comment,
    storeUrl,
    participantsUrl,
}: CommentItemProps) {
    const { t, formatDate } = useTranslation();
    const [replyTo, setReplyTo] =
        useState<App.Data.Comments.CommentData | null>(null);

    const entry = (item: App.Data.Comments.CommentData) => (
        <CommentEntry
            comment={item}
            date={formatDate(item.createdAt, { dateStyle: 'medium' })}
            onReply={
                storeUrl && item.state === 'visible'
                    ? () => setReplyTo(item)
                    : undefined
            }
        />
    );

    return (
        <div className="flex flex-col gap-5">
            {entry(comment)}
            {(comment.replies.length > 0 || replyTo) && (
                <div className="ml-4 flex flex-col gap-5 border-l border-border-subtle pl-4 sm:ml-5 sm:pl-6">
                    {comment.replies.length > 0 && (
                        <ol
                            aria-label={t('comments.thread')}
                            className="flex flex-col gap-5"
                        >
                            {comment.replies.map((reply) => (
                                <li key={reply.id}>{entry(reply)}</li>
                            ))}
                        </ol>
                    )}
                    {replyTo && storeUrl && (
                        <CommentForm
                            key={replyTo.id}
                            storeUrl={storeUrl}
                            participantsUrl={participantsUrl}
                            parentId={replyTo.id}
                            label={t('comments.replyingTo', {
                                name: replyTo.authorName ?? '',
                            })}
                            initialBody={
                                replyTo.id !== comment.id && replyTo.authorName
                                    ? `@${replyTo.authorName} `
                                    : ''
                            }
                            onDone={() => setReplyTo(null)}
                        />
                    )}
                </div>
            )}
        </div>
    );
}

function CommentEntry({
    comment,
    date,
    onReply,
}: {
    comment: App.Data.Comments.CommentData;
    date: string;
    onReply?: () => void;
}) {
    const { t } = useTranslation();
    const [isConfirming, setIsConfirming] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    if (comment.state === 'hidden' || comment.state === 'deleted') {
        return (
            <p className="text-sm text-muted-foreground italic">
                {t(`comments.${comment.state}`)}
            </p>
        );
    }

    return (
        <article className="flex gap-3">
            <span
                aria-hidden="true"
                className="flex size-9 shrink-0 items-center justify-center rounded-full bg-secondary text-sm font-semibold text-secondary-foreground"
            >
                {String.fromCodePoint(
                    comment.authorName?.codePointAt(0) ?? 63,
                ).toUpperCase()}
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="text-sm font-semibold text-foreground">
                        {comment.authorName}
                    </span>
                    <time
                        dateTime={comment.createdAt}
                        className="text-xs text-muted-foreground"
                    >
                        {date}
                    </time>
                    {comment.state === 'pending' && (
                        <Badge tone="outline">{t('comments.pending')}</Badge>
                    )}
                </p>
                <p className="text-sm leading-relaxed break-words whitespace-pre-line text-foreground">
                    {comment.body}
                </p>
                {(comment.reactions || onReply || comment.deleteUrl) && (
                    <div className="-ml-3.5 flex flex-wrap items-center gap-1">
                        {comment.reactions && (
                            <ReactionBar
                                reactions={comment.reactions}
                                reload="comments"
                            />
                        )}
                        {onReply && (
                            <Button variant="ghost" size="sm" onClick={onReply}>
                                {t('comments.reply')}
                            </Button>
                        )}
                        {comment.deleteUrl && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setIsConfirming(true)}
                            >
                                {t('comments.delete')}
                            </Button>
                        )}
                    </div>
                )}
            </div>
            {isConfirming && comment.deleteUrl && (
                <Suspense fallback={null}>
                    <ConfirmDialog
                        open
                        onOpenChange={setIsConfirming}
                        title={t('comments.deleteTitle')}
                        description={t('comments.deleteBody')}
                        confirmLabel={t('comments.confirmDelete')}
                        cancelLabel={t('comments.cancel')}
                        closeLabel={t('comments.close')}
                        tone="destructive"
                        isPending={isDeleting}
                        onConfirm={() =>
                            router.delete(comment.deleteUrl!, {
                                preserveScroll: true,
                                onStart: () => setIsDeleting(true),
                                onFinish: () => {
                                    setIsDeleting(false);
                                    setIsConfirming(false);
                                },
                            })
                        }
                    />
                </Suspense>
            )}
        </article>
    );
}
