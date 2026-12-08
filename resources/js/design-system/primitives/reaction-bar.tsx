import { Link, router } from '@inertiajs/react';
import { ThumbsDown, ThumbsUp } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from '@/i18n';
import { cn } from '@/lib/utils';

export type ReactionBarProps = {
    reactions: App.Data.Reactions.ReactionData;
    /** Name of the page prop holding these votes, reloaded after a vote. */
    reload: 'reactions' | 'comments';
    className?: never;
    style?: never;
};

const control =
    'inline-flex min-h-[44px] min-w-[44px] items-center justify-center gap-1.5 rounded-(--control-radius) px-3 text-sm font-medium tabular-nums transition-colors hover:bg-surface-subtle focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/**
 * Like and dislike with totals. The count changes at once and returns to the
 * server value when the vote is refused. A visitor who may not vote gets
 * links to where signing in happens.
 */
export function ReactionBar({ reactions, reload }: ReactionBarProps) {
    const { t } = useTranslation();
    const [pending, setPending] = useState<-1 | 0 | 1 | null>(null);
    const [error, setError] = useState<string>();
    const mine = pending ?? reactions.mine;
    const { url, signInUrl } = reactions;

    const send = (value: -1 | 0 | 1) => {
        if (!url || pending !== null) {
            return;
        }

        const fail = (message: string) => {
            setPending(null);
            setError(message);

            return false;
        };

        setError(undefined);
        setPending(value);
        router.put(
            url,
            { value },
            {
                only: [reload],
                preserveScroll: true,
                preserveState: true,
                async: true,
                onFinish: () => setPending(null),
                onHttpException: (response) =>
                    fail(
                        response.status === 429
                            ? t('reactions.tooManyAttempts')
                            : t('reactions.error'),
                    ),
                onNetworkError: () => fail(t('reactions.error')),
            },
        );
    };

    const options = [
        { value: 1, icon: ThumbsUp, label: 'like', total: reactions.likes },
        {
            value: -1,
            icon: ThumbsDown,
            label: 'dislike',
            total: reactions.dislikes,
        },
    ] as const;

    return (
        <div className="flex flex-wrap items-center gap-1">
            {options.map(({ value, icon: Icon, label, total }) => {
                const count =
                    total -
                    Number(reactions.mine === value) +
                    Number(mine === value);
                const content = (
                    <>
                        <Icon
                            aria-hidden="true"
                            className={cn(
                                'size-4',
                                mine === value && 'fill-current',
                            )}
                        />
                        {count}
                    </>
                );
                const name = `${t(`reactions.${label}`)} (${count})`;

                if (!url) {
                    return signInUrl ? (
                        <Link
                            key={value}
                            href={signInUrl}
                            aria-label={`${name}. ${t('reactions.signIn')}`}
                            title={t('reactions.signIn')}
                            className={cn(control, 'text-muted-foreground')}
                        >
                            {content}
                        </Link>
                    ) : null;
                }

                return (
                    <button
                        key={value}
                        type="button"
                        aria-pressed={mine === value}
                        aria-label={name}
                        onClick={() => send(mine === value ? 0 : value)}
                        className={cn(
                            control,
                            mine === value
                                ? 'text-primary'
                                : 'text-muted-foreground',
                        )}
                    >
                        {content}
                    </button>
                );
            })}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
