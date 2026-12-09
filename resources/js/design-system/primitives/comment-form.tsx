import { useForm } from '@inertiajs/react';
import { lazy, Suspense, useRef, useState, type FormEvent } from 'react';
import { useTranslation } from '@/i18n';
import { Button } from './button';
import type { Participant } from './mention-suggestions';
import { TextareaField } from './textarea-field';
import { TurnstileField } from './turnstile-field';

const MentionSuggestions = lazy(() => import('./mention-suggestions'));

const MAX_LENGTH = 2000;

type CommentFormProps = {
    storeUrl: string;
    participantsUrl: string | null;
    parentId?: number;
    label?: string;
    initialBody?: string;
    /** Set for a reply: shows "cancel" and closes after success. */
    onDone?: () => void;
};

export function CommentForm({
    storeUrl,
    participantsUrl,
    parentId,
    label,
    initialBody = '',
    onDone,
}: CommentFormProps) {
    const { t } = useTranslation();
    const field = useRef<HTMLTextAreaElement>(null);
    const mentioned = useRef<Participant[]>([]);
    const [query, setQuery] = useState<string | null>(null);
    const [requestError, setRequestError] = useState<string>();
    const form = useForm({
        body: initialBody,
        parent_id: parentId ?? null,
        website: '',
        turnstile_token: '',
    });
    const [challengeRound, setChallengeRound] = useState(0);
    const errors = form.errors as Partial<Record<string, string>>;

    const change = (body: string) => {
        form.setData('body', body);
        const caret = field.current?.selectionStart ?? body.length;
        const match = /(?:^|\s)@([^@\n]{0,40})$/.exec(body.slice(0, caret));
        setQuery(match ? match[1] : null);
    };

    const pick = (participant: Participant) => {
        const body = form.data.body;
        const caret = field.current?.selectionStart ?? body.length;
        const start = body.slice(0, caret).lastIndexOf('@');
        mentioned.current = [...mentioned.current, participant];
        form.setData(
            'body',
            `${body.slice(0, start)}@${participant.name} ${body.slice(caret)}`,
        );
        setQuery(null);
        field.current?.focus();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setRequestError(undefined);
        form.transform((data) => ({
            ...data,
            mentions: [
                ...new Set(
                    mentioned.current
                        .filter(({ name }) => data.body.includes(`@${name}`))
                        .map(({ id }) => id),
                ),
            ],
        }));
        form.post(storeUrl, {
            preserveScroll: true,
            onSuccess: () => {
                form.setData('body', '');
                mentioned.current = [];
                setQuery(null);
                onDone?.();
            },
            onError: () => field.current?.focus(),
            // A token is valid once: the challenge restarts after every submit.
            onFinish: () => setChallengeRound((round) => round + 1),
            // A rate limit or another failure stays in the form instead of
            // the Inertia error modal; the text is kept.
            onHttpException: (response) => {
                setRequestError(
                    response.status === 429
                        ? t('comments.tooManyAttempts')
                        : t('comments.genericError'),
                );

                return false;
            },
            onNetworkError: () => {
                setRequestError(t('comments.genericError'));

                return false;
            },
        });
    };

    return (
        <form onSubmit={submit} noValidate className="flex flex-col gap-3">
            <TextareaField
                ref={field}
                name="body"
                label={label ?? t('comments.label')}
                placeholder={t('comments.placeholder')}
                value={form.data.body}
                onChange={change}
                error={requestError ?? errors.body ?? errors.parent_id}
                description={
                    form.data.body.length > MAX_LENGTH - 200
                        ? t('comments.counter', {
                              count: form.data.body.length,
                          })
                        : undefined
                }
                rows={parentId ? 3 : 4}
                required
            />
            {query !== null && participantsUrl && (
                <Suspense fallback={null}>
                    <MentionSuggestions
                        url={participantsUrl}
                        query={query}
                        label={t('comments.suggestions')}
                        onPick={pick}
                    />
                </Suspense>
            )}
            <div hidden>
                <input
                    aria-label="Website"
                    name="website"
                    tabIndex={-1}
                    autoComplete="off"
                    value={form.data.website}
                    onChange={(event) =>
                        form.setData('website', event.target.value)
                    }
                />
            </div>
            <TurnstileField
                onToken={(token) => form.setData('turnstile_token', token)}
                error={form.errors.turnstile_token}
                resetKey={challengeRound}
            />
            <div className="flex flex-wrap gap-2">
                <Button type="submit" isPending={form.processing}>
                    {t('comments.submit')}
                </Button>
                {onDone && (
                    <Button variant="ghost" onClick={onDone}>
                        {t('comments.cancel')}
                    </Button>
                )}
            </div>
        </form>
    );
}
