import { useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { useTranslation } from '@/i18n';
import { store } from '@/routes/lead-magnets';
import { store as storeLocalized } from '@/routes/localized/lead-magnets';
import { Button } from './button';
import { CheckboxField } from './checkbox-field';
import { Link } from './link';
import { TextField } from './text-field';
import { TurnstileField } from './turnstile-field';

export type LeadMagnetOfferProps = {
    /** Address of the material the reader gets after signing up. */
    slug: string;
    /** Label of the submit button, in the reader's language. */
    ctaLabel: string;
    /** Where the form stands: under an article or on the page of the material. */
    source: 'article' | 'page';
    privacyUrl?: string | null;
    className?: never;
    style?: never;
};

/**
 * Sign-up form of one material: the address, the consent, the challenge and
 * the button of the newsletter form, sending the slug of the material. The
 * answer is the same whatever the address already is, so the screen only
 * says that the inbox is worth a look.
 */
export function LeadMagnetOffer({
    slug,
    ctaLabel,
    source,
    privacyUrl,
}: LeadMagnetOfferProps) {
    const { t } = useTranslation();
    const { i18n } = usePage().props;
    const localePrefix =
        i18n && i18n.locale !== i18n.defaultLocale ? i18n.locale : null;
    const [isDone, setIsDone] = useState(false);
    const form = useForm({
        magnet: slug,
        source,
        newsletter_email: '',
        newsletter_consent: false,
        website: '',
        turnstile_token: '',
    });
    const [challengeRound, setChallengeRound] = useState(0);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(
            localePrefix ? storeLocalized.url(localePrefix) : store.url(),
            {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    setIsDone(true);
                },
                // A token is valid once: the challenge restarts after every submit.
                onFinish: () => setChallengeRound((round) => round + 1),
            },
        );
    };

    return (
        <form
            onSubmit={submit}
            noValidate
            aria-label={ctaLabel}
            className="flex flex-col gap-4"
        >
            <TextField
                name="newsletter_email"
                type="email"
                autoComplete="email"
                label={t('lead_magnets.email')}
                value={form.data.newsletter_email}
                onChange={(value) => form.setData('newsletter_email', value)}
                error={form.errors.newsletter_email}
                required
            />
            <div hidden>
                <label htmlFor={`lead-magnet-website-${slug}`}>Website</label>
                <input
                    id={`lead-magnet-website-${slug}`}
                    name="website"
                    tabIndex={-1}
                    autoComplete="off"
                    value={form.data.website}
                    onChange={(event) =>
                        form.setData('website', event.target.value)
                    }
                />
            </div>
            <CheckboxField
                name="newsletter_consent"
                label={t('lead_magnets.consent')}
                checked={form.data.newsletter_consent}
                onChange={(checked) =>
                    form.setData('newsletter_consent', checked)
                }
                error={form.errors.newsletter_consent}
                required
            />
            <TurnstileField
                onToken={(token) => form.setData('turnstile_token', token)}
                error={form.errors.turnstile_token}
                resetKey={challengeRound}
            />
            {privacyUrl && (
                <Link href={privacyUrl} tone="muted">
                    {t('lead_magnets.privacy')}
                </Link>
            )}
            <div>
                <Button type="submit" isPending={form.processing}>
                    {ctaLabel}
                </Button>
            </div>
            <p role="status" className="text-sm text-muted-foreground">
                {isDone ? t('lead_magnets.done') : ''}
            </p>
            <p className="text-sm text-muted-foreground">
                {t('lead_magnets.note')}
            </p>
        </form>
    );
}
