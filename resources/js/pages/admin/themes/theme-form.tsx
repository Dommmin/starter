import { router, useForm, usePage } from '@inertiajs/react';
import {
    useEffect,
    useId,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import {
    Alert,
    Button,
    ColorField,
    ConfirmDialog,
    ConflictDialog,
    Dialog,
    ErrorSummary,
    FormActions,
    FormSection,
    Link,
    PageHeader,
    parseHexColor,
    SelectField,
    SplitLayout,
    Stack,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { useTranslation } from '@/i18n';
import { edit as siteSettingsEdit } from '@/routes/admin/site-settings';
import {
    create,
    destroy,
    edit,
    index,
    store,
    styles,
    update,
} from '@/routes/admin/themes';
import { store as draftStore } from '@/routes/admin/themes/draft';
import {
    AcceptWeakDialog,
    AdvancedFields,
    CSS_FIELD,
    overrideField,
    useContrastPairs,
    WeakPairs,
} from './advanced-fields';
import {
    ThemeSample,
    useThemePreview,
    type ThemePreviewRequest,
} from './theme-live-preview';
import {
    chosenOverrides,
    invalidOverrides,
    MODES,
    OVERLAY,
    parseOverride,
    perMode,
    tokenLabelKey,
    type Mode,
    type Overrides,
} from './theme-overrides';
import {
    fieldToCorrect,
    readabilityCauses,
    ThemeReadability,
} from './theme-readability';

type Editor = App.Data.Admin.Themes.ThemeEditorData;
type Settings = App.Data.Admin.Themes.ThemeSettingsData;
type Failure = App.Data.Admin.Themes.ContrastFailureData;
type Advanced = App.Data.Admin.Themes.ThemeAdvancedData;

const COLORS = ['primary', 'background', 'text'] as const;
const CHOICES = [
    'headingFont',
    'bodyFont',
    'layout',
    'radius',
    'effect',
] as const;

type ColorName = (typeof COLORS)[number];
type ChoiceName = (typeof CHOICES)[number];

/**
 * A colour is the entry as typed, '' as in the base theme. The version belongs
 * to the values: whoever restores the ones must send the other with them.
 */
type FormValues = Record<
    'name' | 'version' | 'customCss' | ColorName | ChoiceName,
    string
> & {
    /** Empty, like the CSS, for an account without the advanced part. */
    overrides: Overrides;
};

/** Option of a select for "as in the base theme"; sent as null. */
const AS_IN_BASE = 'base';

/** Errors with a place of their own; any other goes above the form. */
const PLACED_ERRORS = [
    'conflict',
    'name',
    ...[...COLORS, ...CHOICES].map((field) => `settings.${field}`),
];

function valuesOf(form: {
    name: string | null;
    settings: Settings;
    version?: string | null;
    advanced: Advanced | null;
}): FormValues {
    const { settings, advanced } = form;

    return {
        name: form.name ?? '',
        version: form.version ?? '',
        primary: settings.primary ?? '',
        background: settings.background ?? '',
        text: settings.text ?? '',
        layout: settings.layout ?? AS_IN_BASE,
        headingFont: settings.headingFont ?? AS_IN_BASE,
        bodyFont: settings.bodyFont ?? AS_IN_BASE,
        radius: settings.radius ?? AS_IN_BASE,
        effect: settings.effect ?? AS_IN_BASE,
        // Copies: PHP writes an empty map as a list.
        overrides: perMode((mode) => ({ ...advanced?.overrides[mode] })),
        customCss: advanced?.customCss ?? '',
    };
}

function settingsOf(values: FormValues): Settings {
    const choice = (name: ChoiceName) =>
        values[name] === AS_IN_BASE ? null : values[name];

    return {
        primary: parseHexColor(values.primary),
        background: parseHexColor(values.background),
        text: parseHexColor(values.text),
        layout: choice('layout') as Settings['layout'],
        headingFont: choice('headingFont') as Settings['headingFont'],
        bodyFont: choice('bodyFont') as Settings['bodyFont'],
        radius: choice('radius'),
        effect: choice('effect'),
    };
}

/** Colours whose entry is no colour. */
function invalidColors(values: FormValues): ColorName[] {
    return COLORS.filter(
        (color) =>
            values[color].trim() !== '' &&
            parseHexColor(values[color]) === null,
    );
}

/** Everything the colours of the sample depend on, to be compared. */
function lookOf(values: FormValues): string {
    return JSON.stringify([
        settingsOf(values),
        chosenOverrides(values.overrides),
    ]);
}

function isSame(first: FormValues, second: FormValues): boolean {
    return (
        first.name === second.name &&
        invalidColors(first).length === 0 &&
        invalidOverrides(first.overrides).length === 0 &&
        // The server saves it without the space around it.
        first.customCss.trim() === second.customCss.trim() &&
        lookOf(first) === lookOf(second)
    );
}

/** Whether the advanced part holds anything, also an entry that is no colour. */
function hasAdvanced({ customCss, overrides }: FormValues): boolean {
    return (
        customCss !== '' ||
        MODES.some((mode) =>
            Object.values(overrides[mode]).some((entry) => entry !== ''),
        )
    );
}

/** The field of the advanced part an error key belongs to, if any. */
function advancedFieldOf(key: string | undefined): string | null {
    if (key === 'custom_css') {
        return CSS_FIELD;
    }

    const [, shown, token] =
        /^overrides\.(light|dark)\.(--.+)$/.exec(key ?? '') ?? [];

    return token ? overrideField(shown as Mode, token) : null;
}

/** The width from which the sample fits next to the form (as `SplitLayout`). */
const WIDE_QUERY = '(min-width: 1024px)';

function subscribeToWidth(onChange: () => void): () => void {
    const query = window.matchMedia?.(WIDE_QUERY);
    query?.addEventListener('change', onChange);

    return () => query?.removeEventListener('change', onChange);
}

/** The server cannot know the width; there the sample stays next to the form. */
function useIsWide(): boolean {
    return useSyncExternalStore(
        subscribeToWidth,
        () => window.matchMedia?.(WIDE_QUERY).matches ?? true,
        () => true,
    );
}

const subscribeToNothing = () => () => {};

/** False on the server and while its HTML is taken over. */
function useIsHydrated(): boolean {
    return useSyncExternalStore(
        subscribeToNothing,
        () => true,
        () => false,
    );
}

/**
 * Create/edit screen of a theme made in the panel: a few settings next to a
 * live sample. Colours nobody could read are explained and not saved.
 */
export function ThemeForm({ editor }: { editor: Editor }) {
    const isHydrated = useIsHydrated();
    // Kept with the entry in the browser's history, so that its Back button
    // brings the unsaved values back too. The server knows nothing of them:
    // the form starts anew with them once its HTML has been taken over.
    const rememberKey = `theme-form:${editor.theme?.id ?? editor.source!.slug}`;
    const kept = isHydrated
        ? (router.restore(rememberKey) as Partial<FormValues> | undefined)
        : undefined;

    return (
        <EditorForm
            key={isHydrated ? 'browser' : 'server'}
            editor={editor}
            rememberKey={rememberKey}
            kept={kept}
        />
    );
}

function EditorForm({
    editor,
    rememberKey,
    kept,
}: {
    editor: Editor;
    rememberKey: string;
    /** Values of the history entry; they only matter at the start. */
    kept: Partial<FormValues> | undefined;
}) {
    const { theme, source, draft, base, options, can, advanced } = editor;
    const { t } = useTranslation();
    const text = (key: string, values?: Record<string, string>) =>
        t(`admin.themes.editor.${key}`, values);
    const id = useId();
    const isWide = useIsWide();
    const errors = usePage().props.errors as Partial<Record<string, string>>;

    const pairsOf = useContrastPairs();

    const saved = valuesOf(theme ?? { ...source!, name: null });
    const target =
        theme === null ? { source: source!.slug } : { theme_id: theme.id };

    const [initial] = useState((): FormValues => {
        if (!kept) {
            return draft === null ? saved : valuesOf(draft);
        }

        return {
            ...saved,
            ...kept,
            // The entry may be older than the loss of the permission.
            ...(advanced === null
                ? { overrides: saved.overrides, customCss: saved.customCss }
                : {}),
        };
    });
    const form = useForm<FormValues>(initial);
    const values = form.data;
    const [hasAdvancedAtStart] = useState(() => hasAdvanced(initial));
    const [hadUnsaved, setHadUnsaved] = useState(() => !isSame(initial, saved));
    const isDirty = !isSame(values, saved);

    /** Colours whose entry was finished, so an invalid one is an error. */
    const [finished, setFinished] = useState<ColorName[]>([]);
    const [isSummaryShown, setIsSummaryShown] = useState(false);
    /** The same for the overrides, as `overrideField`. */
    const [finishedOverrides, setFinishedOverrides] = useState<string[]>([]);
    /** Pairs the server refused to save, with the look it refused. */
    const [refused, setRefused] = useState<{
        look: string;
        failures: Failure[];
    } | null>(null);
    /** Counts the refusals, so that the same message is announced again. */
    const [refusals, setRefusals] = useState(0);
    const [correction, setCorrection] = useState<{
        /** Id of the field, without the prefix of the form. */
        field: string;
        /** The reason is the advice below the colours. */
        isUnreadable: boolean;
    } | null>(null);
    const readability = useRef<HTMLDivElement>(null);
    const [mode, setMode] = useState<Mode>('light');
    const [isPreviewOpen, setIsPreviewOpen] = useState(false);
    const [isOpeningSite, setIsOpeningSite] = useState(false);
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [isAcceptOpen, setIsAcceptOpen] = useState(false);

    const isEditable = can.update && base !== null;
    const isBusy = form.processing || isOpeningSite;
    const invalid = invalidColors(values);
    const invalidAdvanced = invalidOverrides(values.overrides);
    const hasInvalid = invalid.length > 0 || invalidAdvanced.length > 0;
    const settings = settingsOf(values);
    const overrides = chosenOverrides(values.overrides);
    const look = lookOf(values);
    const preview = useThemePreview(
        isEditable && !hasInvalid
            ? ({
                  ...target,
                  settings,
                  ...(advanced === null ? {} : { overrides }),
              } as ThemePreviewRequest)
            : null,
    );
    const isRefused = refused?.look === look;
    const failures = isRefused
        ? refused.failures
        : preview.isUnavailable
          ? []
          : (preview.failures ?? []);
    const causes = readabilityCauses(failures);
    // Accepted by whoever built the site; only a new look has to be readable.
    const isWeakKept =
        advanced === null &&
        causes.length > 0 &&
        !isRefused &&
        look === lookOf(saved);
    const isKnownUnreadable =
        causes.length > 0 && !isWeakKept && (isRefused || preview.isCurrent);
    const isReserved = (theme ?? source!).hasReservedSettings;

    useUnsavedChangesGuard(isEditable && isDirty, text('leave'));

    useEffect(() => {
        // Not on every step of a colour picker: browsers limit the changes of
        // the history.
        const timer = window.setTimeout(
            () => router.remember(values, rememberKey),
            200,
        );

        return () => window.clearTimeout(timer);
    }, [values, rememberKey]);

    useEffect(() => {
        // The fields are disabled while a request runs.
        if (correction !== null && !form.processing) {
            document.getElementById(`${id}-${correction.field}`)?.focus();
            setCorrection(null);

            // The sticky bar may cover it.
            if (correction.isUnreadable) {
                readability.current?.scrollIntoView({ block: 'center' });
            }
        }
    }, [correction, form.processing, id]);

    function change(
        name: Exclude<keyof FormValues, 'overrides'>,
        value: string,
    ) {
        form.setData((data) => ({ ...data, [name]: value }));
    }

    function changeOverride(shown: Mode, token: string, entry: string) {
        form.setData((data) => ({
            ...data,
            overrides: {
                ...data.overrides,
                [shown]: { ...data.overrides[shown], [token]: entry },
            },
        }));
        setFinishedOverrides((fields) =>
            fields.filter((field) => field !== overrideField(shown, token)),
        );
    }

    /** Like every other change, it only counts once the form is saved. */
    function restoreAdvanced() {
        form.setData((data) => ({
            ...data,
            overrides: perMode(() => ({})),
            customCss: '',
        }));
        setFinishedOverrides([]);
        // The button that opened the question is gone.
        correct(CSS_FIELD);
    }

    /** Moves the focus to a field, also one of the folded part or other mode. */
    function correct(field: string, isUnreadable = false) {
        const hidden = field.startsWith('dark--')
            ? 'dark'
            : field.startsWith('light--')
              ? 'light'
              : null;

        if (hidden !== null) {
            setMode(hidden);
        }

        setCorrection({ field, isUnreadable });
    }

    /** The summary leads to the first field, unless the folded part hides it. */
    function showRefused(refusal: Partial<Record<string, string>>) {
        const [first] = Object.keys(refusal);
        const field = advanced === null ? null : advancedFieldOf(first);

        if (field !== null) {
            correct(field);
        }
    }

    /** Takes over the saved state, e.g. after a save. */
    function adopt(savedTheme: App.Data.Admin.Themes.ThemeFormData) {
        form.setData(valuesOf(savedTheme));
        setHadUnsaved(false);
        setFinished([]);
        setFinishedOverrides([]);
        setIsSummaryShown(false);
    }

    function refuse(pairs: Failure[]) {
        // With the right to accept them the pairs are shown in a question.
        if (advanced !== null) {
            setIsAcceptOpen(true);

            return;
        }

        setRefusals((count) => count + 1);
        correct(fieldToCorrect(readabilityCauses(pairs)), true);
    }

    function submit(acceptsContrast = false) {
        if (isBusy || !isEditable) {
            return;
        }

        if (hasInvalid) {
            const fields = invalidAdvanced.map(({ mode: shown, token }) =>
                overrideField(shown, token),
            );
            setFinished([...COLORS]);
            setFinishedOverrides(fields);
            setIsSummaryShown(true);
            correct([...invalid, ...fields][0]);

            return;
        }

        if (isKnownUnreadable && !acceptsContrast) {
            refuse(failures);

            return;
        }

        form.transform((data) => ({
            name: data.name,
            settings,
            ...advancedPayload(acceptsContrast),
            ...(theme === null ? target : { version: data.version }),
        }));
        form.submit(theme === null ? store() : update(theme.id), {
            preserveScroll: true,
            onFlash: ({ contrastFailures }) => {
                const pairs = contrastFailures as Failure[] | undefined;

                if (pairs && pairs.length > 0) {
                    setRefused({ look, failures: pairs });
                    refuse(pairs);
                }
            },
            onError: (refusal) => {
                setIsConflictOpen('conflict' in refusal);
                showRefused(refusal);
            },
            onSuccess: (page) => {
                const savedTheme = (page.props as unknown as Editor).theme;

                if (theme !== null && savedTheme) {
                    adopt(savedTheme);
                }
            },
        });
    }

    /** Not even empty values: the server refuses them from anyone else. */
    function advancedPayload(acceptsContrast = false) {
        return advanced === null
            ? {}
            : {
                  overrides,
                  custom_css: values.customCss,
                  ...(acceptsContrast ? { accept_contrast: true } : {}),
              };
    }

    function seeOnSite() {
        // The page is left for good: the last change may not be kept yet.
        router.remember(values, rememberKey);
        router.post(
            draftStore.url(),
            {
                ...target,
                name: values.name.trim() === '' ? null : values.name,
                settings,
                ...advancedPayload(),
                ...(theme === null ? {} : { version: values.version }),
            },
            {
                preserveScroll: true,
                onStart: () => setIsOpeningSite(true),
                onFinish: () => setIsOpeningSite(false),
                onError: (refusal) => {
                    setIsPreviewOpen(false);
                    showRefused(refusal);
                },
            },
        );
    }

    function loadNewerVersion() {
        if (theme === null) {
            return;
        }

        router.visit(edit.url(theme.id), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: (page) => {
                // Never the draft, which holds the changes being given up.
                const newer = (page.props as unknown as Editor).theme;

                if (newer) {
                    adopt(newer);
                }

                setIsConflictOpen(false);
            },
        });
    }

    const colorError = (color: ColorName) =>
        invalid.includes(color)
            ? finished.includes(color)
                ? text('invalidColor')
                : undefined
            : errors[`settings.${color}`];

    const overrideError = (shown: Mode, token: string) => {
        const entry = values.overrides[shown][token] ?? '';

        if (entry.trim() !== '' && parseOverride(token, entry) === null) {
            return finishedOverrides.includes(overrideField(shown, token))
                ? t(
                      token === OVERLAY
                          ? 'admin.themes.advanced.invalidOverlay'
                          : 'admin.themes.advanced.invalidColor',
                  )
                : undefined;
        }

        return errors[`overrides.${shown}.${token}`];
    };

    const generalErrors = Object.entries(errors)
        .filter(
            ([key]) =>
                !PLACED_ERRORS.includes(key) &&
                (advanced === null || advancedFieldOf(key) === null) &&
                // Explained next to the colours.
                !(key === 'contrast' && refused !== null),
        )
        .map(([, message]) => message ?? '')
        .filter((message) => message !== '');

    // Empty while saving, so that the same errors take the focus again.
    const summary = form.processing
        ? []
        : [
              ...(errors.name
                  ? [
                        {
                            field: 'name',
                            label: text('name'),
                            message: errors.name,
                        },
                    ]
                  : []),
              ...COLORS.flatMap((color) => {
                  const message = invalid.includes(color)
                      ? isSummaryShown
                          ? text('invalidColor')
                          : undefined
                      : errors[`settings.${color}`];

                  return message
                      ? [{ field: color, label: text(color), message }]
                      : [];
              }),
              ...CHOICES.flatMap((choice) => {
                  const message = errors[`settings.${choice}`];

                  return message
                      ? [{ field: choice, label: text(choice), message }]
                      : [];
              }),
              ...(advanced === null
                  ? []
                  : [
                        ...MODES.flatMap((shown) =>
                            advanced.groups
                                .flatMap((group) => group.tokens)
                                .flatMap((token) => {
                                    const message = overrideError(shown, token);
                                    const isTyped = invalidAdvanced.some(
                                        (entry) =>
                                            entry.mode === shown &&
                                            entry.token === token,
                                    );

                                    return message &&
                                        (isSummaryShown || !isTyped)
                                        ? [
                                              {
                                                  field: overrideField(
                                                      shown,
                                                      token,
                                                  ),
                                                  label: `${t(tokenLabelKey(token))} (${text(shown)})`,
                                                  message,
                                              },
                                          ]
                                        : [];
                                }),
                        ),
                        ...(errors.custom_css
                            ? [
                                  {
                                      field: CSS_FIELD,
                                      label: t('admin.themes.advanced.css'),
                                      message: errors.custom_css,
                                  },
                              ]
                            : []),
                    ]),
          ].map(({ field, ...item }) => ({
              fieldId: `${id}-${field}`,
              ...item,
          }));

    const header = (
        <PageHeader
            density="compact"
            title={theme?.name ?? t('admin.themes.createTitle')}
            description={
                theme === null ? (
                    text('copyOf', { name: source!.name })
                ) : base === null ? undefined : can.update ? (
                    <>
                        {/* Another theme on the site would not let them delete it. */}
                        {text(
                            !theme.isActive
                                ? 'inactive'
                                : isReserved
                                  ? 'activeReserved'
                                  : 'activeNote',
                            { name: base.name },
                        )}{' '}
                        <Link href={`${siteSettingsEdit.url()}#section-theme`}>
                            {text('settingsLink')}
                        </Link>
                        .
                    </>
                ) : (
                    text('basedOn', { name: base.name })
                )
            }
            actions={
                theme !== null &&
                (can.copy || can.delete) && (
                    <>
                        {can.copy && (
                            <Button
                                variant="outline"
                                href={create({ query: { source: theme.slug } })}
                            >
                                {text('copy')}
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                variant="ghost"
                                onClick={() => setIsDeleteOpen(true)}
                            >
                                {text('delete')}
                            </Button>
                        )}
                    </>
                )
            }
        />
    );

    const deleteDialog = theme !== null && (
        <ConfirmDialog
            open={isDeleteOpen}
            onOpenChange={setIsDeleteOpen}
            title={t('admin.themes.index.deleteTitle', { name: theme.name })}
            description={t('admin.themes.index.deleteDescription')}
            confirmLabel={t('admin.themes.index.deleteConfirm')}
            cancelLabel={t('admin.themes.index.cancel')}
            closeLabel={t('actions.close')}
            tone="destructive"
            onConfirm={() => {
                setIsDeleteOpen(false);
                router.delete(destroy.url(theme.id));
            }}
        />
    );

    const reservedNote = isReserved && can.update && (
        <Alert
            title={t(
                base === null
                    ? 'admin.themes.advanced.deleteReserved'
                    : 'admin.themes.advanced.reservedNote',
            )}
            description={
                base === null
                    ? undefined
                    : t(
                          theme === null
                              ? 'admin.themes.advanced.copyReserved'
                              : 'admin.themes.advanced.reservedHint',
                      )
            }
        />
    );

    if (base === null) {
        return (
            <Stack gap="default">
                {header}
                <Alert
                    tone="danger"
                    title={text('baseGone')}
                    description={<Link href={index()}>{text('toList')}</Link>}
                />
                {reservedNote}
                {errors.theme && <Alert tone="danger" title={errors.theme} />}
                {deleteDialog}
            </Stack>
        );
    }

    const sample = (
        <ThemeSample
            slug={editor.previewSlug}
            mode={mode}
            onModeChange={setMode}
            isLoading={
                isEditable &&
                preview.failures === null &&
                !preview.isUnavailable
            }
        />
    );
    const siteButton = isEditable && (
        <Button
            variant="outline"
            isPending={isOpeningSite}
            disabled={hasInvalid || form.processing}
            onClick={seeOnSite}
        >
            {text('seeOnSite')}
        </Button>
    );
    const siteHint = isEditable && (
        <Text variant="caption" tone="muted">
            {text(hasInvalid ? 'seeOnSiteBlocked' : 'seeOnSiteHint')}
        </Text>
    );

    const layout = options.layouts.find(({ value }) => value === values.layout);
    /** The chosen layout fills these in; the base theme does not. */
    const fromLayout: ChoiceName[] = [
        ...(layout?.setsHeadingFont ? (['headingFont'] as const) : []),
        ...(layout?.setsBodyFont ? (['bodyFont'] as const) : []),
        ...(layout?.setsRadius ? (['radius'] as const) : []),
    ];
    const layouts = [
        // Without a layout in the base it would change nothing worth a name.
        ...(base.layout !== 'default' || values.layout === 'default'
            ? ['default']
            : []),
        ...options.layouts.map(({ value }) => value),
    ];

    const choiceField = (
        name: ChoiceName,
        choices: { value: string; label: string }[],
        description?: string,
    ) => (
        <SelectField
            id={`${id}-${name}`}
            name={name}
            label={text(name)}
            description={description}
            value={values[name]}
            onChange={(value) => change(name, value)}
            error={errors[`settings.${name}`]}
            disabled={!isEditable || isBusy}
            options={[
                {
                    value: AS_IN_BASE,
                    label: fromLayout.includes(name)
                        ? text('asInLayout')
                        : text('asInBase', { name: base.name }),
                },
                ...choices,
            ]}
        />
    );

    const readabilityNote = isWeakKept ? (
        !isReserved && <Alert title={t('admin.themes.advanced.weakKept')} />
    ) : advanced !== null && causes.length > 0 ? (
        <WeakPairs pairs={pairsOf(failures)} />
    ) : (
        <ThemeReadability
            key={refusals}
            status={
                preview.isUnavailable
                    ? 'unavailable'
                    : preview.failures === null
                      ? 'checking'
                      : 'checked'
            }
            causes={causes}
            baseName={base.name}
        />
    );

    const fields = (
        <form
            noValidate
            aria-busy={form.processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <Stack gap="default">
                <ErrorSummary
                    title={text('errorTitle')}
                    items={summary}
                    onSelect={(fieldId) => {
                        const field = fieldId.slice(id.length + 1);

                        if (/^(css$|light--|dark--)/.test(field)) {
                            correct(field);
                        }
                    }}
                />
                {generalErrors.length > 0 && (
                    <Alert
                        tone="danger"
                        title={text('errorGeneral')}
                        description={generalErrors.join(' ')}
                    />
                )}

                <FormSection title={text('nameSection')}>
                    <TextField
                        id={`${id}-name`}
                        name="name"
                        label={text('name')}
                        description={isEditable ? text('nameHint') : undefined}
                        value={values.name}
                        onChange={(value) => change('name', value)}
                        error={form.processing ? undefined : errors.name}
                        autoComplete="off"
                        required={isEditable}
                        disabled={!isEditable || isBusy}
                    />
                </FormSection>

                <FormSection
                    title={text('colors')}
                    description={
                        isEditable ? text('colorsDescription') : undefined
                    }
                >
                    {COLORS.map((color) => (
                        <ColorField
                            key={color}
                            id={`${id}-${color}`}
                            name={color}
                            label={text(color)}
                            pickerLabel={text('picker')}
                            value={values[color]}
                            fallback={base.colors[color]}
                            hint={
                                values[color] === ''
                                    ? text('asInBase', { name: base.name })
                                    : text('ownColor')
                            }
                            resetLabel={text('resetColor', { name: base.name })}
                            onChange={(value) => {
                                change(color, value);
                                setFinished((colors) =>
                                    colors.filter((other) => other !== color),
                                );
                            }}
                            onBlur={() =>
                                setFinished((colors) => [...colors, color])
                            }
                            error={colorError(color)}
                            disabled={!isEditable || isBusy}
                        />
                    ))}
                    {isEditable && (
                        <div ref={readability}>
                            <Stack gap="tight">
                                {advanced === null &&
                                    isReserved &&
                                    causes.length > 0 && (
                                        <Alert
                                            title={t(
                                                'admin.themes.advanced.reservedWeak',
                                            )}
                                        />
                                    )}
                                {readabilityNote}
                            </Stack>
                        </div>
                    )}
                </FormSection>

                <FormSection title={text('fonts')}>
                    {choiceField('headingFont', options.fonts)}
                    {choiceField('bodyFont', options.fonts)}
                </FormSection>

                <FormSection title={text('shape')}>
                    {choiceField(
                        'layout',
                        layouts.map((value) => ({
                            value,
                            label: text(`layouts.${value}`),
                        })),
                        isEditable
                            ? [
                                  text('layoutHint'),
                                  ...(values.layout === 'editorial'
                                      ? [text('editorialHint')]
                                      : []),
                              ].join(' ')
                            : undefined,
                    )}
                    {choiceField(
                        'radius',
                        options.radii.map((value) => ({
                            value,
                            label: text(`radii.${value}`),
                        })),
                    )}
                    {choiceField(
                        'effect',
                        options.effects.map((value) => ({
                            value,
                            label: text(`effects.${value}`),
                        })),
                    )}
                </FormSection>

                {advanced !== null && isEditable && (
                    <AdvancedFields
                        id={id}
                        groups={advanced.groups}
                        colors={preview.colors ?? advanced.colors}
                        overrides={values.overrides}
                        onOverride={changeOverride}
                        onOverrideBlur={(shown, token) =>
                            setFinishedOverrides((fields) => [
                                ...fields,
                                overrideField(shown, token),
                            ])
                        }
                        customCss={values.customCss}
                        onCustomCss={(css) => change('customCss', css)}
                        onRestore={
                            hasAdvanced(values) ? restoreAdvanced : undefined
                        }
                        mode={mode}
                        onModeChange={setMode}
                        errorOf={overrideError}
                        cssError={
                            form.processing ? undefined : errors.custom_css
                        }
                        defaultOpen={hasAdvancedAtStart}
                        revealed={
                            correction !== null &&
                            /^(css$|light--|dark--)/.test(correction.field)
                                ? correction.field
                                : null
                        }
                        disabled={isBusy}
                    />
                )}

                {(isEditable || !isWide) && (
                    <FormActions sticky>
                        {/* One at a time: unreadable colours publish nothing. */}
                        {((isKnownUnreadable && advanced === null) ||
                            theme?.isActive) &&
                            isEditable && (
                                <Text variant="caption">
                                    {text(
                                        isKnownUnreadable && advanced === null
                                            ? 'unreadableNote'
                                            : 'activeWarning',
                                    )}
                                </Text>
                            )}
                        {!isWide && (
                            <Button
                                variant="outline"
                                onClick={() => setIsPreviewOpen(true)}
                            >
                                {text('preview')}
                            </Button>
                        )}
                        {isEditable && (
                            <Button type="submit" isPending={form.processing}>
                                {form.processing
                                    ? text('saving')
                                    : theme?.isActive
                                      ? text('saveActive')
                                      : text('save')}
                            </Button>
                        )}
                    </FormActions>
                )}
            </Stack>
        </form>
    );

    return (
        <Stack gap="default">
            {/* Without unsaved values the saved look is the whole sample. */}
            {!isEditable && <link rel="stylesheet" href={styles.url()} />}
            {header}

            {!can.update && <Alert title={text('readOnly')} />}
            {reservedNote}
            {isEditable && hadUnsaved && isDirty && (
                <Alert
                    title={text('unsavedTitle')}
                    description={text('unsavedDescription')}
                />
            )}

            {isWide ? (
                <SplitLayout
                    ratio="even"
                    stickyPrimary
                    primary={
                        <Stack gap="default">
                            {sample}
                            {isEditable && (
                                <Stack gap="tight" align="start">
                                    {siteButton}
                                    {siteHint}
                                </Stack>
                            )}
                        </Stack>
                    }
                    secondary={fields}
                />
            ) : (
                <>
                    {fields}
                    <Dialog
                        open={isPreviewOpen}
                        onOpenChange={setIsPreviewOpen}
                        title={text('preview')}
                        closeLabel={t('actions.close')}
                        isPending={isOpeningSite}
                        actions={siteButton || undefined}
                    >
                        {sample}
                        {siteHint}
                    </Dialog>
                </>
            )}

            <ConflictDialog
                open={isConflictOpen}
                onOpenChange={setIsConflictOpen}
                title={text('conflictTitle')}
                description={text('conflictDescription')}
                reloadLabel={text('conflictReload')}
                onReload={loadNewerVersion}
                overwriteLabel={text('conflictBack')}
                onOverwrite={() => setIsConflictOpen(false)}
            />
            <AcceptWeakDialog
                open={isAcceptOpen}
                onOpenChange={setIsAcceptOpen}
                pairs={pairsOf(failures)}
                onAccept={() => {
                    setIsAcceptOpen(false);
                    submit(true);
                }}
            />
            {deleteDialog}
        </Stack>
    );
}
