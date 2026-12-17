import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import {
    Alert,
    ContactSection,
    TurnstileField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { visitSource } from '@/lib/visit-source';
import { store as contactStore } from '@/routes/contact';
import { store as localizedContactStore } from '@/routes/localized/contact';

type ContactFormProps = {
    /** Server-issued form state (encrypted render-time token). */
    contactForm: App.Data.Contact.ContactFormData;
    /** Short label above the heading. */
    eyebrow?: string;
    /** Section heading; the translated default when omitted. */
    title?: string;
    description?: string | null;
    /** Supporting content beside the form, see `ContactSection`. */
    aside?: ReactNode;
    /** Band background, see `ContactSection`. */
    tone?: 'default' | 'subtle';
    /** Only the form, for a container with its own heading (a dialog). */
    embedded?: boolean;
};

type ContactFormFields = {
    name: string;
    email: string;
    message: string;
    website: string;
    form_token: string;
    turnstile_token: string;
    form: string | null;
    fields: Record<string, string | boolean>;
};

type ExtraField = App.Data.Contact.PublicContactFieldData;

function emptyExtraValues(
    fields: ExtraField[],
): Record<string, string | boolean> {
    return Object.fromEntries(
        fields.map((field) => [
            field.key,
            field.type === 'checkbox' ? false : '',
        ]),
    );
}

function applyRules(
    fields: ContactFormFields['fields'],
    rules: App.Data.Contact.ContactFormConfiguration['rules'],
): ContactFormFields['fields'] {
    for (const rule of rules) {
        if (fields[rule.source] === rule.value && rule.target in fields) {
            fields[rule.target] = rule.selection;
        }
    }

    return fields;
}

const HONEYPOT_FIELD = 'website';

/**
 * Public contact form wired to `contact.store` in the current public locale.
 * Field errors come from the backend (422 → redirect with errors); a rate
 * limit (429) or another HTTP failure shows a form-level alert instead of
 * the Inertia error modal. The response never reveals delivery status.
 */
export function ContactForm({
    contactForm,
    eyebrow,
    title,
    description,
    aside,
    tone,
    embedded,
}: ContactFormProps) {
    const { t, locale, defaultLocale } = useTranslation();
    const [isSent, setIsSent] = useState(false);
    const [requestError, setRequestError] = useState<string | undefined>();
    const [challengeRound, setChallengeRound] = useState(0);
    const configuration = contactForm.form?.configuration;
    const extraFields = contactForm.form?.fields ?? [];
    const form = useForm<ContactFormFields>({
        name: '',
        email: '',
        message: '',
        website: '',
        form_token: contactForm.token,
        turnstile_token: '',
        form: contactForm.form?.key ?? null,
        fields: emptyExtraValues(extraFields),
    });
    // Apply the hint once after hydration. The form owns subsequent edits.
    const initialized = useRef(false);
    useEffect(() => {
        if (embedded || initialized.current) {
            return;
        }
        initialized.current = true;
        const key = new URLSearchParams(window.location.hash.slice(1)).get(
            'service',
        );
        if (!key) {
            return;
        }
        const field = extraFields.find(
            (item) =>
                item.type === 'select' &&
                (item.key === 'service' || item.key === 'treatment') &&
                item.options.some((option) => option.value === key),
        );
        if (field && !form.data.fields[field.key]) {
            form.setData((data) => ({
                ...data,
                fields: applyRules(
                    { ...data.fields, [field.key]: key },
                    configuration?.rules ?? [],
                ),
            }));
        }
    }, [configuration, embedded, extraFields, form]);

    const errors = form.errors as Partial<Record<string, string>>;

    function setExtraValue(key: string, value: string | boolean) {
        form.setData((data) => ({
            ...data,
            fields: applyRules(
                { ...data.fields, [key]: value },
                configuration?.rules ?? [],
            ),
        }));
    }

    function submit() {
        setRequestError(undefined);
        // Direct route imports keep the public page chunk small (bundle budget).
        const route =
            locale === defaultLocale
                ? contactStore()
                : localizedContactStore({ locale });

        form.transform((data) => ({ ...data, source: visitSource() }));
        form.submit(route, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setIsSent(true);
                form.reset();
            },
            // A token is valid once: the challenge restarts after every submit.
            onFinish: () => setChallengeRound((round) => round + 1),
            onHttpException: (response) => {
                setRequestError(
                    response.status === 429
                        ? t('contact.tooManyAttempts')
                        : t('contact.genericError'),
                );

                return false;
            },
            onNetworkError: () => {
                setRequestError(t('contact.genericError'));

                return false;
            },
        });
    }

    return (
        <ContactSection
            fieldOrder={configuration?.order}
            eyebrow={eyebrow}
            title={title ?? t('contact.title')}
            description={
                description === undefined
                    ? t('contact.description')
                    : (description ?? undefined)
            }
            labels={{
                name: t('contact.fields.name'),
                email: t('contact.fields.email'),
                message: t('contact.fields.message'),
            }}
            errorSummaryTitle={t('contact.errorSummaryTitle')}
            values={{
                name: form.data.name,
                email: form.data.email,
                message: form.data.message,
            }}
            onChange={(values) =>
                form.setData((data) => ({ ...data, ...values }))
            }
            extraFields={extraFields.map((field) =>
                field.type === 'checkbox'
                    ? {
                          name: `fields[${field.key}]`,
                          type: 'checkbox' as const,
                          label: field.label,
                          required: field.required,
                          value: form.data.fields[field.key] === true,
                          error: errors[`fields.${field.key}`],
                          onChange: (value: boolean) =>
                              setExtraValue(field.key, value),
                      }
                    : {
                          name: `fields[${field.key}]`,
                          type: field.type,
                          label: field.label,
                          required: field.required,
                          value: String(form.data.fields[field.key] ?? ''),
                          error: errors[`fields.${field.key}`],
                          options: field.options.filter((option) =>
                              (configuration?.rules ?? []).every(
                                  (rule) =>
                                      rule.target !== field.key ||
                                      form.data.fields[rule.source] !==
                                          rule.value ||
                                      option.value === rule.selection,
                              ),
                          ),
                          placeholder: t('contact.selectPlaceholder'),
                          onChange: (value: string) =>
                              setExtraValue(field.key, value),
                      },
            )}
            onSubmit={submit}
            errors={{
                name: form.errors.name,
                email: form.errors.email,
                message: form.errors.message,
            }}
            formError={requestError ?? form.errors.form_token ?? errors.form}
            challenge={
                <TurnstileField
                    onToken={(token) => form.setData('turnstile_token', token)}
                    error={form.errors.turnstile_token}
                    resetKey={challengeRound}
                />
            }
            spamTrap={{
                name: HONEYPOT_FIELD,
                label: t('contact.honeypotLabel'),
                value: form.data.website,
                onChange: (value) => form.setData('website', value),
            }}
            aside={aside}
            tone={tone}
            embedded={embedded}
            submitLabel={t('contact.submit')}
            isPending={form.processing}
            success={
                isSent ? (
                    <Alert
                        tone="success"
                        title={t('contact.successTitle')}
                        description={t('contact.successDescription')}
                    />
                ) : undefined
            }
        />
    );
}
