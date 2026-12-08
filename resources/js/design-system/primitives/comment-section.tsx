import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from '@/i18n';
import { Button } from './button';
import { CommentForm } from './comment-form';
import { CommentItem } from './comment-item';
import { Link } from './link';

export type CommentSectionProps = {
    comments: App.Data.Comments.ArticleCommentsData;
    className?: never;
    style?: never;
};

/**
 * Discussion under an article: the form (or the way to get one), then threads
 * from the oldest, loaded in batches. Approved comments are part of the
 * server-rendered page.
 */
export function CommentSection({ comments }: CommentSectionProps) {
    const { t } = useTranslation();
    const path = usePage().url.split(/[?#]/)[0];
    const [isLoadingMore, setIsLoadingMore] = useState(false);

    const loadMore = () => {
        router.get(
            path,
            { comments: comments.batches + 1 },
            {
                only: ['comments'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
                onStart: () => setIsLoadingMore(true),
                onFinish: () => setIsLoadingMore(false),
            },
        );
    };

    return (
        <section
            aria-labelledby="comments-title"
            className="mt-12 flex flex-col gap-8 border-t border-border-subtle pt-10"
        >
            <h2
                id="comments-title"
                className="text-2xl font-semibold tracking-tight text-foreground"
            >
                {t('comments.heading', { count: comments.total })}
            </h2>

            {comments.canPost && comments.storeUrl ? (
                <CommentForm
                    storeUrl={comments.storeUrl}
                    participantsUrl={comments.participantsUrl}
                />
            ) : (
                <p className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                    {!comments.open && <span>{t('comments.closed')}</span>}
                    {comments.loginUrl && (
                        <>
                            <span>{t('comments.signInPrompt')}</span>
                            <Link href={comments.loginUrl}>
                                {t('comments.signIn')}
                            </Link>
                            {comments.registerUrl && (
                                <Link href={comments.registerUrl}>
                                    {t('comments.register')}
                                </Link>
                            )}
                        </>
                    )}
                    {comments.verifyUrl && (
                        <>
                            <span>{t('comments.verifyPrompt')}</span>
                            <Link href={comments.verifyUrl}>
                                {t('comments.verify')}
                            </Link>
                        </>
                    )}
                </p>
            )}

            {comments.items.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {comments.open ? t('comments.empty') : null}
                </p>
            ) : (
                <ol className="flex flex-col gap-8">
                    {comments.items.map((comment) => (
                        <li key={comment.id}>
                            <CommentItem
                                comment={comment}
                                storeUrl={comments.storeUrl}
                                participantsUrl={comments.participantsUrl}
                            />
                        </li>
                    ))}
                </ol>
            )}

            {comments.hasMore && (
                <div>
                    <Button
                        variant="outline"
                        onClick={loadMore}
                        isPending={isLoadingMore}
                    >
                        {t('comments.loadMore')}
                    </Button>
                </div>
            )}
        </section>
    );
}
