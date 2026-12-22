import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { Alert } from './alert';
import { Button, type ButtonProps } from './button';
import { CheckboxField } from './checkbox-field';
import { DateField } from './date-field';
import { ErrorSummary, type ErrorSummaryItem } from './error-summary';
import { FormActions } from './form-actions';
import { FormSection } from './form-section';
import {
    MultiSelectField,
    type MultiSelectFieldLabels,
    type MultiSelectOption,
} from './multi-select-field';
import {
    ImagePickerField,
    type ImagePickerFieldLabels,
} from './image-picker-field';
import {
    LocalizedField,
    type LocalizedFieldLabels,
    type LocalizedTab,
} from './localized-field';
import { MarkdownField, type MarkdownFieldLabels } from './markdown-field';
import type { MarkdownMedia } from './markdown-media-image';
import { NumberField } from './number-field';
import { RadioGroupField, type RadioGroupOption } from './radio-group-field';
import {
    RepeaterField,
    type RepeaterFieldLabels,
    type RepeaterItem,
    type RepeaterItemField,
} from './repeater-field';
import {
    RichTextField,
    type RichTextDocument,
    type RichTextFieldLabels,
    type RichTextImagePicker,
    type RichTextLinkPicker,
} from './rich-text-field';
import { SelectField, type SelectFieldOption } from './select-field';
import { Tabs } from './tabs';
import { Stack } from './stack';
import { SwitchField } from './switch-field';
import type { FieldAssistProp } from './field-assist';
import { TextField } from './text-field';
import { TextareaField } from './textarea-field';
import { useSubmitErrorFocus } from './use-submit-error-focus';

/**
 * Form values handled by `ResourceForm`: flat string/boolean fields (number
 * and date inputs keep their raw string), string lists (multi-select),
 * rich text documents and repeated items (lists of flat string records).
 */
export type ResourceFormValues = Record<
    string,
    string | boolean | string[] | RichTextDocument | ResourceFormRepeaterItem[]
>;

/** One item of a `repeater` field. */
export type ResourceFormRepeaterItem = RepeaterItem;
export type ResourceFormRepeaterItemField = RepeaterItemField;
export type ResourceFormRepeaterLabels = RepeaterFieldLabels;

type KeysOfType<Values, Type> = {
    [Key in keyof Values & string]: Values[Key] extends Type ? Key : never;
}[keyof Values & string];

function stringValue(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

function firstLocaleCode<Values extends ResourceFormValues>(
    sections: ResourceFormSection<Values>[],
): string {
    for (const section of sections) {
        for (const field of section.fields) {
            if (field.type === 'localized') {
                return field.locales[0]?.code ?? '';
            }
        }
    }

    return '';
}

function firstInvalidLocaleCode<Values extends ResourceFormValues>(
    sections: ResourceFormSection<Values>[],
    errors: Partial<Record<string, string>>,
): string | undefined {
    for (const section of sections) {
        for (const field of section.fields) {
            if (field.type !== 'localized') {
                continue;
            }

            const invalid = field.locales.find((item) => errors[item.name]);

            if (invalid) {
                return invalid.code;
            }
        }
    }

    return undefined;
}

function repeaterItems(value: unknown): ResourceFormRepeaterItem[] {
    return Array.isArray(value)
        ? value.filter(
              (item): item is ResourceFormRepeaterItem =>
                  typeof item === 'object' && item !== null,
          )
        : [];
}

function stringListValue(value: unknown): string[] {
    return Array.isArray(value)
        ? value.filter((item): item is string => typeof item === 'string')
        : [];
}

type ResourceFormFieldBase = {
    /** Translated label. */
    label: string;
    /** Translated help text rendered under the control. */
    hint?: string;
    required?: boolean;
    disabled?: boolean;
};

export type ResourceFormField<Values extends ResourceFormValues> =
    ResourceFormFieldBase &
        (
            | {
                  type: 'text';
                  name: KeysOfType<Values, string>;
                  inputType?: 'text' | 'email' | 'url' | 'tel';
                  autoComplete?: string;
                  placeholder?: string;
                  /** Optional "suggest" helper(s) (see `FieldAssist`). */
                  assist?: FieldAssistProp;
              }
            | {
                  type: 'textarea';
                  name: KeysOfType<Values, string>;
                  rows?: number;
                  placeholder?: string;
                  /** Optional "suggest" helper(s) (see `FieldAssist`). */
                  assist?: FieldAssistProp;
              }
            | {
                  /**
                   * One text control with a tab per language. `locales[0]` is
                   * the default language and its `name` must equal `name`;
                   * only that one is `required`. Languages left empty are
                   * simply not offered.
                   */
                  type: 'localized';
                  name: KeysOfType<Values, string>;
                  control: 'text' | 'textarea';
                  locales: {
                      code: string;
                      /** Native language name shown on the tab. */
                      label: string;
                      name: KeysOfType<Values, string>;
                  }[];
                  labels: LocalizedFieldLabels;
                  rows?: number;
              }
            | {
                  /** Native number input; the value stays a string (`''` = empty). */
                  type: 'number';
                  name: KeysOfType<Values, string>;
                  min?: number;
                  max?: number;
                  /** e.g. `1` for integers, `0.01` for two decimals, `'any'`. */
                  step?: number | 'any';
                  placeholder?: string;
              }
            | {
                  /** Native date input; the value is `YYYY-MM-DD` or `''`. */
                  type: 'date';
                  name: KeysOfType<Values, string>;
                  min?: string;
                  max?: string;
              }
            | {
                  type: 'select';
                  name: KeysOfType<Values, string>;
                  options: SelectFieldOption[];
                  placeholder?: string;
              }
            | {
                  type: 'radio';
                  name: KeysOfType<Values, string>;
                  options: RadioGroupOption[];
              }
            | {
                  /**
                   * Searchable multiple choice; the value is the list of
                   * selected option values. Item errors
                   * (`errors['<name>.<index>']`) are shown on the field.
                   */
                  type: 'multiSelect';
                  name: KeysOfType<Values, string[]>;
                  options: MultiSelectOption[];
                  labels: MultiSelectFieldLabels;
                  placeholder?: string;
                  max?: number;
              }
            | {
                  type: 'switch' | 'checkbox';
                  name: KeysOfType<Values, boolean>;
              }
            | {
                  type: 'richText';
                  name: KeysOfType<Values, RichTextDocument>;
                  /** Translated toolbar/link-dialog labels. */
                  labels: RichTextFieldLabels;
                  /** Enables inserting images from the DAM picker. */
                  imagePicker?: RichTextImagePicker;
                  /** Search of own content in the link dialog. */
                  linkPicker?: RichTextLinkPicker;
              }
            | {
                  /**
                   * Markdown body with a source and a visual mode; the value
                   * is the markdown source.
                   */
                  type: 'markdown';
                  name: KeysOfType<Values, string>;
                  /** Translated toolbar, mode and preview labels. */
                  labels: MarkdownFieldLabels;
                  /** Enables inserting images from the DAM picker. */
                  imagePicker?: RichTextImagePicker;
                  /** DAM images of the body for the source preview. */
                  media?: Record<string, MarkdownMedia>;
              }
            | {
                  /** One DAM image; the value is the asset id as a string (`''` = none). */
                  type: 'image';
                  name: KeysOfType<Values, string>;
                  picker: RichTextImagePicker;
                  /** Translated choose/change/remove/empty/preview labels. */
                  labels: ImagePickerFieldLabels;
              }
            | {
                  /**
                   * List of structured items (add/remove/move up/down, at
                   * most `maxItems`). Item errors are read from
                   * `errors['<name>.<index>.<field>']`.
                   */
                  type: 'repeater';
                  name: KeysOfType<Values, ResourceFormRepeaterItem[]>;
                  itemFields: ResourceFormRepeaterItemField[];
                  newItem: () => ResourceFormRepeaterItem;
                  maxItems: number;
                  labels: ResourceFormRepeaterLabels;
              }
        );

export type ResourceFormSection<Values extends ResourceFormValues> = {
    id: string;
    title: string;
    description?: string;
    fields: ResourceFormField<Values>[];
    /** Read-only content under the fields, e.g. a preview of the result. */
    footer?: ReactNode;
    /** Secondary settings: starts folded and unfolds on a validation error. */
    collapsible?: boolean;
    /** Id of the tab showing this section; the first tab without it. */
    tab?: string;
};

export type ResourceFormTabs = {
    /** Translated accessible label of the tab list. */
    label: string;
    items: { id: string; label: string }[];
};

export type ResourceFormLabels = {
    submit: string;
    cancel?: string;
    /** Heading of the error summary, e.g. "Please correct the highlighted fields". */
    errorSummaryTitle: string;
    /** Confirmation shown while `recentlySuccessful` is true. */
    saved?: string;
};

export type ResourceFormProps<Values extends ResourceFormValues> = {
    /** Shared create/edit definition; fields render in declaration order. */
    sections: ResourceFormSection<Values>[];
    values: Values;
    /** Server (422) or client messages keyed by field name, e.g. Inertia `form.errors`. */
    errors?: Partial<Record<string, string>>;
    onChange: <Key extends keyof Values & string>(
        name: Key,
        value: Values[Key],
    ) => void;
    /** Issue the request, e.g. `form.submit(update(user))`. Never called while pending. */
    onSubmit: () => void;
    /** Typically Inertia `form.processing`. */
    isPending?: boolean;
    /** Typically Inertia `form.recentlySuccessful`. */
    recentlySuccessful?: boolean;
    labels: ResourceFormLabels;
    cancelHref?: ButtonProps['href'];
    onCancel?: () => void;
    /**
     * Shows the record without the right to change it (e.g. the `viewer`
     * role): every field is disabled, there is no submit button and
     * `onSubmit` is never called. The backend still refuses every change.
     */
    readOnly?: boolean;
    /**
     * Keeps Save on screen while a long record form scrolls. Leave off for
     * small forms inside a card, where a floating bar covers the content.
     */
    stickyActions?: boolean;
    /**
     * Splits the sections between tabs. A failed save opens the tab of the
     * first invalid field.
     */
    tabs?: ResourceFormTabs;
    className?: never;
    style?: never;
};

/**
 * Create/edit form composed from one field definition: sections, typed
 * fields with inline errors, an `ErrorSummary` that moves focus to the first
 * invalid field after a failed submit, and pending-safe actions.
 */
export function ResourceForm<Values extends ResourceFormValues>({
    sections,
    values,
    errors = {},
    onChange,
    onSubmit,
    isPending = false,
    recentlySuccessful = false,
    labels,
    cancelHref,
    onCancel,
    readOnly = false,
    stickyActions = false,
    tabs,
}: ResourceFormProps<Values>) {
    const formId = useId();
    const submitLockRef = useRef(false);
    const defaultLocale = firstLocaleCode(sections);
    const invalidLocale = firstInvalidLocaleCode(sections, errors);
    const [locale, setLocale] = useState(invalidLocale ?? defaultLocale);
    const [seenInvalidLocale, setSeenInvalidLocale] = useState(invalidLocale);

    // Adjusted during render so the language is already visible when the
    // form moves focus to the first invalid control.
    if (invalidLocale !== seenInvalidLocale) {
        setSeenInvalidLocale(invalidLocale);

        if (invalidLocale !== undefined) {
            setLocale(invalidLocale);
        }
    }

    useEffect(() => {
        if (!isPending) {
            submitLockRef.current = false;
        }
    });

    const fieldId = (name: string) => `${formId}-${name}`;

    const summaryItems: ErrorSummaryItem[] = sections.flatMap((section) =>
        section.fields.flatMap((field) => {
            if (field.type === 'localized') {
                return field.locales.flatMap((locale) => {
                    const message = errors[locale.name];

                    return message
                        ? [
                              {
                                  fieldId: fieldId(locale.name),
                                  label: `${field.label} (${locale.label})`,
                                  message,
                              },
                          ]
                        : [];
                });
            }

            const message = errors[field.name];
            const own = message
                ? [
                      {
                          fieldId: fieldId(field.name),
                          label: field.label,
                          message,
                      },
                  ]
                : [];

            if (field.type !== 'repeater') {
                return own;
            }

            const nested = repeaterItems(values[field.name]).flatMap(
                (_, index) =>
                    field.itemFields.flatMap((itemField) => {
                        const itemMessage =
                            errors[`${field.name}.${index}.${itemField.name}`];

                        return itemMessage
                            ? [
                                  {
                                      fieldId: `${fieldId(field.name)}-${index}-${itemField.name}`,
                                      label: `${field.labels.item(index + 1)}: ${itemField.label}`,
                                      message: itemMessage,
                                  },
                              ]
                            : [];
                    }),
            );

            return [...own, ...nested];
        }),
    );

    const markSubmitted = useSubmitErrorFocus(
        summaryItems.map((item) => item.fieldId),
        errors,
        isPending,
    );

    function hasErrors(section: ResourceFormSection<Values>) {
        const names = section.fields.flatMap((field) =>
            field.type === 'localized'
                ? field.locales.map((item) => item.name as string)
                : [field.name as string],
        );

        return Object.entries(errors).some(
            ([key, message]) =>
                Boolean(message) &&
                names.some(
                    (name) => key === name || key.startsWith(`${name}.`),
                ),
        );
    }

    const tabOf = (section: ResourceFormSection<Values>) =>
        section.tab ?? tabs?.items[0]?.id;
    const invalidSection = sections.find(hasErrors);
    const invalidTab = invalidSection && tabOf(invalidSection);
    const [tab, setTab] = useState(invalidTab ?? tabs?.items[0]?.id);
    const [seenInvalidTab, setSeenInvalidTab] = useState(invalidTab);

    // During render for the same reason as the language above.
    if (invalidTab !== seenInvalidTab) {
        setSeenInvalidTab(invalidTab);

        if (invalidTab !== undefined) {
            setTab(invalidTab);
        }
    }

    function showTabOfField(id: string) {
        const section = sections.find((candidate) =>
            candidate.fields.some((field) =>
                field.type === 'localized'
                    ? field.locales.some((item) => id === fieldId(item.name))
                    : id === fieldId(field.name) ||
                      id.startsWith(`${fieldId(field.name)}-`),
            ),
        );

        if (section) {
            flushSync(() => setTab(tabOf(section)));
        }
    }

    function renderSection(section: ResourceFormSection<Values>) {
        return (
            <FormSection
                key={section.id}
                title={section.title}
                description={section.description}
                collapsible={section.collapsible}
                forceOpen={hasErrors(section)}
                anchor={`section-${section.id}`}
            >
                {section.fields.map((field) =>
                    renderField(
                        field,
                        field === firstLocalized(section)
                            ? localizedTabs(section)
                            : undefined,
                    ),
                )}
                {section.footer}
            </FormSection>
        );
    }

    function firstLocalized(section: ResourceFormSection<Values>) {
        return section.fields.find((field) => field.type === 'localized');
    }

    /** Tabs of a section: a language is filled/invalid if any localized field is. */
    function localizedTabs(
        section: ResourceFormSection<Values>,
    ): LocalizedTab[] {
        const fields = section.fields.filter(
            (field) => field.type === 'localized',
        );

        return (fields[0]?.locales ?? []).map((item, index) => ({
            code: item.code,
            label: item.label,
            filled: fields.some(
                (field) =>
                    stringValue(values[field.locales[index].name]).trim() !==
                    '',
            ),
            invalid: fields.some((field) =>
                Boolean(errors[field.locales[index].name]),
            ),
        }));
    }

    function renderField(
        field: ResourceFormField<Values>,
        tabs?: LocalizedTab[],
    ) {
        const common = {
            id: fieldId(field.name),
            name: field.name,
            label: field.label,
            description: field.hint,
            error: errors[field.name],
            disabled: isPending || readOnly || field.disabled,
        };

        switch (field.type) {
            case 'text':
                return (
                    <TextField
                        key={field.name}
                        {...common}
                        type={field.inputType}
                        autoComplete={field.autoComplete}
                        placeholder={field.placeholder}
                        required={field.required}
                        assist={field.assist}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'textarea':
                return (
                    <TextareaField
                        key={field.name}
                        {...common}
                        rows={field.rows}
                        placeholder={field.placeholder}
                        required={field.required}
                        assist={field.assist}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'localized':
                return (
                    <LocalizedField
                        key={field.name}
                        label={field.label}
                        description={field.hint}
                        control={field.control}
                        selected={locale}
                        onSelect={setLocale}
                        tabs={tabs}
                        rows={field.rows}
                        labels={field.labels}
                        required={field.required}
                        disabled={common.disabled}
                        entries={field.locales.map((locale) => ({
                            code: locale.code,
                            label: locale.label,
                            name: locale.name,
                            id: fieldId(locale.name),
                            value: stringValue(values[locale.name]),
                            error: errors[locale.name],
                        }))}
                        onChange={(code, value) => {
                            const target = field.locales.find(
                                (locale) => locale.code === code,
                            );

                            if (target) {
                                onChange(
                                    target.name,
                                    value as Values[typeof target.name],
                                );
                            }
                        }}
                    />
                );
            case 'number':
                return (
                    <NumberField
                        key={field.name}
                        {...common}
                        min={field.min}
                        max={field.max}
                        step={field.step}
                        placeholder={field.placeholder}
                        required={field.required}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'date':
                return (
                    <DateField
                        key={field.name}
                        {...common}
                        min={field.min}
                        max={field.max}
                        required={field.required}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'radio':
                return (
                    <RadioGroupField
                        key={field.name}
                        {...common}
                        options={field.options}
                        required={field.required}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'select':
                return (
                    <SelectField
                        key={field.name}
                        {...common}
                        options={field.options}
                        placeholder={field.placeholder}
                        required={field.required}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'multiSelect': {
                const itemError = Object.entries(errors).find(([key]) =>
                    key.startsWith(`${field.name}.`),
                )?.[1];

                return (
                    <MultiSelectField
                        key={field.name}
                        {...common}
                        error={common.error ?? itemError}
                        options={field.options}
                        labels={field.labels}
                        placeholder={field.placeholder}
                        max={field.max}
                        required={field.required}
                        value={stringListValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            }
            case 'switch':
                return (
                    <SwitchField
                        key={field.name}
                        {...common}
                        checked={values[field.name] === true}
                        onChange={(checked) =>
                            onChange(
                                field.name,
                                checked as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'checkbox':
                return (
                    <CheckboxField
                        key={field.name}
                        {...common}
                        required={field.required}
                        checked={values[field.name] === true}
                        onChange={(checked) =>
                            onChange(
                                field.name,
                                checked as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'image':
                return (
                    <ImagePickerField
                        key={field.name}
                        id={common.id}
                        name={common.name}
                        label={common.label}
                        hint={common.description}
                        error={common.error}
                        disabled={common.disabled}
                        required={field.required}
                        picker={field.picker}
                        labels={field.labels}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'repeater': {
                const prefix = `${field.name}.`;
                const itemErrors: Partial<Record<string, string>> = {};
                for (const [key, message] of Object.entries(errors)) {
                    if (key.startsWith(prefix)) {
                        itemErrors[key.slice(prefix.length)] = message;
                    }
                }
                return (
                    <RepeaterField
                        key={field.name}
                        id={common.id}
                        name={common.name}
                        label={common.label}
                        hint={common.description}
                        error={common.error}
                        itemErrors={itemErrors}
                        disabled={common.disabled}
                        items={repeaterItems(values[field.name])}
                        itemFields={field.itemFields}
                        newItem={field.newItem}
                        maxItems={field.maxItems}
                        labels={field.labels}
                        onChange={(next) =>
                            onChange(
                                field.name,
                                next as Values[typeof field.name],
                            )
                        }
                    />
                );
            }
            case 'markdown':
                return (
                    <MarkdownField
                        key={field.name}
                        id={common.id}
                        name={common.name}
                        label={common.label}
                        hint={common.description}
                        error={common.error}
                        disabled={common.disabled}
                        required={field.required}
                        labels={field.labels}
                        imagePicker={field.imagePicker}
                        media={field.media}
                        value={stringValue(values[field.name])}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
            case 'richText':
                return (
                    <RichTextField
                        key={field.name}
                        id={common.id}
                        name={common.name}
                        label={common.label}
                        hint={common.description}
                        error={common.error}
                        disabled={common.disabled}
                        required={field.required}
                        labels={field.labels}
                        imagePicker={field.imagePicker}
                        linkPicker={field.linkPicker}
                        value={values[field.name] as RichTextDocument}
                        onChange={(value) =>
                            onChange(
                                field.name,
                                value as Values[typeof field.name],
                            )
                        }
                    />
                );
        }
    }

    const hasCancel = Boolean(labels.cancel && (cancelHref || onCancel));

    return (
        <form
            noValidate
            aria-busy={isPending}
            onSubmit={(event) => {
                event.preventDefault();

                if (readOnly || isPending || submitLockRef.current) {
                    return;
                }

                submitLockRef.current = true;
                markSubmitted();
                onSubmit();
            }}
        >
            <Stack gap="default">
                <ErrorSummary
                    title={labels.errorSummaryTitle}
                    items={summaryItems}
                    onSelect={tabs ? showTabOfField : undefined}
                />

                {recentlySuccessful && labels.saved && (
                    <Alert tone="success" title={labels.saved} />
                )}

                {tabs ? (
                    <Tabs
                        keepMounted
                        ariaLabel={tabs.label}
                        value={tab}
                        onValueChange={setTab}
                        items={tabs.items.map((item) => ({
                            value: item.id,
                            label: item.label,
                            content: (
                                <Stack gap="default">
                                    {sections
                                        .filter(
                                            (section) =>
                                                tabOf(section) === item.id,
                                        )
                                        .map(renderSection)}
                                </Stack>
                            ),
                        }))}
                    />
                ) : (
                    sections.map(renderSection)
                )}

                {(hasCancel || !readOnly) && (
                    <FormActions sticky={stickyActions}>
                        {hasCancel && (
                            <Button
                                variant="outline"
                                href={cancelHref}
                                onClick={onCancel}
                                disabled={isPending}
                            >
                                {labels.cancel}
                            </Button>
                        )}
                        {!readOnly && (
                            <Button type="submit" isPending={isPending}>
                                {labels.submit}
                            </Button>
                        )}
                    </FormActions>
                )}
            </Stack>
        </form>
    );
}
