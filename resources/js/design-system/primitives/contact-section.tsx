import {
    Fragment,
    lazy,
    Suspense,
    useEffect,
    useId,
    useRef,
    type ReactNode,
} from 'react';
import { Alert } from './alert';
import { Button } from './button';
import { ErrorSummary, type ErrorSummaryItem } from './error-summary';
import { Heading } from './heading';
import { Section } from './section';
import type { SelectFieldOption } from './select-field';
import { Stack } from './stack';
import { Surface } from './surface';
import { Text } from './text';
import { TextField } from './text-field';
import { TextareaField } from './textarea-field';
import { useSubmitErrorFocus } from './use-submit-error-focus';

// Select and checkbox (Radix) load only for forms with extra fields, so the
// default contact form keeps the public page chunk small (bundle budget).
const ContactExtraFields = lazy(() =>
    import('./contact-extra-fields').then((module) => ({
        default: module.ContactExtraFields,
    })),
);

export type ContactSectionValues = {
    name: string;
    email: string;
    message: string;
};

export type ContactSectionErrors = Partial<
    Record<keyof ContactSectionValues, string>
>;

export type ContactSectionLabels = {
    name: string;
    email: string;
    message: string;
};

/**
 * Configured extra field (e.g. a budget select of a quote form). Questions
 * come before the message, checkboxes (consents) after it. Text fields take
 * a string, checkboxes a boolean.
 */
export type ContactSectionExtraField =
    | {
          name: string;
          type: 'text' | 'textarea' | 'select' | 'date';
          label: string;
          value: string;
          onChange: (value: string) => void;
          required?: boolean;
          error?: string;
          /** Select only. */
          options?: SelectFieldOption[];
          /** Select only: translated prompt shown before a choice. */
          placeholder?: string;
      }
    | {
          name: string;
          type: 'checkbox';
          label: string;
          value: boolean;
          onChange: (value: boolean) => void;
          required?: boolean;
          error?: string;
      };

/**
 * Honeypot field for spam bots: rendered off-screen, hidden from assistive
 * technology and removed from the tab order. People never fill it in.
 */
export type ContactSectionSpamTrap = {
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
};

export type ContactSectionProps = {
    /** Short label above the title. */
    eyebrow?: string;
    title: string;
    description?: string;
    labels: ContactSectionLabels;
    /** Translated heading for the error summary shown above the form when validation fails. */
    errorSummaryTitle: string;
    values: ContactSectionValues;
    onChange: (values: ContactSectionValues) => void;
    /** The caller owns the actual submission request; no backend contract is assumed. */
    onSubmit: () => void;
    errors?: ContactSectionErrors;
    /** Form-level error not tied to a field (e.g. rate limit, expired form). */
    formError?: string;
    spamTrap?: ContactSectionSpamTrap;
    /** Anti-spam challenge shown above the submit button, e.g. `TurnstileField`. */
    challenge?: ReactNode;
    submitLabel: string;
    isPending?: boolean;
    /** Rendered instead of the form after a successful submission. */
    success?: ReactNode;
    /**
     * Supporting content (e.g. a reply promise and the next steps) under the
     * heading. With it the heading column sits beside the form on large
     * screens and the form gets a raised panel.
     */
    aside?: ReactNode;
    /** Band background, e.g. to alternate with the neighbouring sections. */
    tone?: 'default' | 'subtle';
    /**
     * Only the form (or the success message), without the section band and
     * heading: for a `Dialog`, which brings its own title.
     */
    embedded?: boolean;
    /** Configured fields, in order; see `ContactSectionExtraField`. */
    extraFields?: ContactSectionExtraField[];
    fieldOrder?: Array<'name' | 'email' | 'questions' | 'message'>;
};

export function ContactSection({
    eyebrow,
    title,
    description,
    labels,
    errorSummaryTitle,
    values,
    onChange,
    onSubmit,
    errors = {},
    formError,
    spamTrap,
    challenge,
    submitLabel,
    isPending = false,
    success,
    aside,
    tone = 'default',
    embedded = false,
    extraFields = [],
    fieldOrder,
}: ContactSectionProps) {
    const reactId = useId();
    const nameFieldId = `${reactId}-name`;
    const emailFieldId = `${reactId}-email`;
    const messageFieldId = `${reactId}-message`;

    const extraFieldId = (name: string) => `${reactId}-extra-${name}`;
    const questions = extraFields.filter((field) => field.type !== 'checkbox');
    const consents = extraFields.filter((field) => field.type === 'checkbox');
    const order: NonNullable<ContactSectionProps['fieldOrder']> =
        fieldOrder ?? ['name', 'email', 'questions', 'message'];
    const extraErrors = (fields: ContactSectionExtraField[]) =>
        fields.flatMap((field) =>
            field.error
                ? [
                      {
                          fieldId: extraFieldId(field.name),
                          label: field.label,
                          message: field.error,
                      },
                  ]
                : [],
        );
    const ids = {
        name: nameFieldId,
        email: emailFieldId,
        message: messageFieldId,
    };
    const summaryItems: ErrorSummaryItem[] = order.flatMap((key) => {
        if (key === 'questions') {
            return extraErrors(questions);
        }
        const message = errors[key];
        return message
            ? [{ fieldId: ids[key], label: labels[key], message }]
            : [];
    });
    summaryItems.push(...extraErrors(consents));

    const hasSuccess = success !== undefined && success !== null;
    const successRef = useRef<HTMLDivElement>(null);
    const hadSuccessRef = useRef(hasSuccess);

    // After a successful submission the form (and its focused submit button)
    // disappears; move focus to the announced message instead of the body.
    // A message present on first render (e.g. a static demo) takes no focus.
    useEffect(() => {
        if (hasSuccess && !hadSuccessRef.current) {
            successRef.current?.focus();
        }
        hadSuccessRef.current = hasSuccess;
    }, [hasSuccess]);

    const markSubmitted = useSubmitErrorFocus(
        summaryItems.map((item) => item.fieldId),
        errors,
        isPending,
    );

    const renderExtraFields = (fields: ContactSectionExtraField[]) =>
        fields.length > 0 && (
            <Suspense fallback={null}>
                <ContactExtraFields
                    fields={fields}
                    fieldId={extraFieldId}
                    disabled={isPending}
                />
            </Suspense>
        );

    const align = aside ? 'start' : 'center';
    const heading = (
        <Stack gap="tight">
            {eyebrow && (
                <Text variant="label" tone="primary" align={align}>
                    {eyebrow}
                </Text>
            )}
            <Heading
                level={2}
                variant={aside ? 'page' : 'section'}
                align={align}
            >
                {title}
            </Heading>
            {description && (
                <Text variant="lead" tone="muted" align={align}>
                    {description}
                </Text>
            )}
        </Stack>
    );
    const fields = {
        name: (
            <TextField
                id={nameFieldId}
                name="name"
                label={labels.name}
                value={values.name}
                onChange={(name) => onChange({ ...values, name })}
                error={errors.name}
                autoComplete="name"
                disabled={isPending}
                required
            />
        ),
        email: (
            <TextField
                id={emailFieldId}
                name="email"
                type="email"
                label={labels.email}
                value={values.email}
                onChange={(email) => onChange({ ...values, email })}
                error={errors.email}
                autoComplete="email"
                disabled={isPending}
                required
            />
        ),
        questions: renderExtraFields(questions),
        message: (
            <TextareaField
                id={messageFieldId}
                name="message"
                label={labels.message}
                value={values.message}
                onChange={(message) => onChange({ ...values, message })}
                error={errors.message}
                disabled={isPending}
                required
            />
        ),
    };
    const content = hasSuccess ? (
        <div
            ref={successRef}
            role="status"
            tabIndex={-1}
            className="rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            {success}
        </div>
    ) : (
        <form
            data-slot="contact-form"
            onSubmit={(event) => {
                event.preventDefault();
                if (isPending) {
                    return;
                }
                markSubmitted();
                onSubmit();
            }}
            className="flex flex-col gap-4"
            noValidate
        >
            {formError && <Alert title={formError} tone="danger" />}
            <ErrorSummary title={errorSummaryTitle} items={summaryItems} />
            {embedded && order.join(',') === 'name,email,questions,message' ? (
                <>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        {fields.name}
                        {fields.email}
                    </div>
                    {fields.questions}
                    {fields.message}
                </>
            ) : (
                order.map((key) => <Fragment key={key}>{fields[key]}</Fragment>)
            )}
            {renderExtraFields(consents)}
            {spamTrap && (
                <div aria-hidden="true" className="sr-only">
                    <label htmlFor={`${reactId}-${spamTrap.name}`}>
                        {spamTrap.label}
                    </label>
                    <input
                        id={`${reactId}-${spamTrap.name}`}
                        type="text"
                        name={spamTrap.name}
                        value={spamTrap.value}
                        onChange={(event) =>
                            spamTrap.onChange(event.target.value)
                        }
                        tabIndex={-1}
                        autoComplete="off"
                    />
                </div>
            )}
            {challenge}
            <Button type="submit" size="lg" isPending={isPending}>
                {submitLabel}
            </Button>
        </form>
    );

    if (embedded) {
        return content;
    }

    if (aside) {
        return (
            <Section spacing="default" tone={tone} container="wide">
                <div
                    data-slot="contact-layout"
                    className="grid items-start gap-6 lg:grid-cols-[5fr_7fr] lg:grid-rows-[auto_1fr] lg:gap-12"
                >
                    {heading}
                    <div
                        data-slot="contact-panel"
                        className="min-w-0 lg:col-start-2 lg:row-span-2 lg:row-start-1"
                    >
                        <Surface tone="raised" radius="lg" padding="default">
                            {content}
                        </Surface>
                    </div>
                    <div
                        data-slot="contact-aside"
                        className="min-w-0 lg:col-start-1 lg:row-start-2"
                    >
                        {aside}
                    </div>
                </div>
            </Section>
        );
    }

    return (
        <Section spacing="default" tone={tone} container="reading">
            <Stack gap="default">
                {heading}
                {content}
            </Stack>
        </Section>
    );
}
