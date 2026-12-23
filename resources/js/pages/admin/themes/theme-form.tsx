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
    ThemeSample,
    useThemePreview,
    type ThemePreviewRequest,
} from './theme-live-preview';
import {
    fieldToCorrect,
    readabilityCauses,
    ThemeReadability,
} from './theme-readability';

type Editor = App.Data.Admin.Themes.ThemeEditorData;
type Settings = App.Data.Admin.Themes.ThemeSettingsData;
type Failure = App.Data.Admin.Themes.ContrastFailureData;

const COLORS = ['primary', 'background', 'text'] as const;
const CHOICES = ['headingFont', 'bodyFont', 'radius', 'effect'] as const;

type ColorName = (typeof COLORS)[number];
type ChoiceName = (typeof CHOICES)[number];

/**
 * A colour is the entry as typed, '' as in the base theme. The version belongs
 * to the values: whoever restores the ones must send the other with them.
 */
type FormValues = Record<'name' | 'version' | ColorName | ChoiceName, string>;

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
}): FormValues {
    const { settings } = form;

    return {
        name: form.name ?? '',
        version: form.version ?? '',
        primary: settings.primary ?? '',
        background: settings.background ?? '',
        text: settings.text ?? '',
        headingFont: settings.headingFont ?? AS_IN_BASE,
        bodyFont: settings.bodyFont ?? AS_IN_BASE,
        radius: settings.radius ?? AS_IN_BASE,
        effect: settings.effect ?? AS_IN_BASE,
    };
}

function settingsOf(values: FormValues): Settings {
    const choice = (name: ChoiceName) =>
        values[name] === AS_IN_BASE ? null : values[name];

    return {
        primary: parseHexColor(values.primary),
        background: parseHexColor(values.background),
        text: parseHexColor(values.text),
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

function isSame(first: FormValues, second: FormValues): boolean {
    return (
        first.name === second.name &&
        invalidColors(first).length === 0 &&
        JSON.stringify(settingsOf(first)) === JSON.stringify(settingsOf(second))
    );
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
        ? (router.restore(rememberKey) as FormValues | undefined)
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
    kept: FormValues | undefined;
}) {
    const { theme, source, draft, base, options, can } = editor;
    const { t } = useTranslation();
    const text = (key: string, values?: Record<string, string>) =>
        t(`admin.themes.editor.${key}`, values);
    const id = useId();
    const isWide = useIsWide();
    const errors = usePage().props.errors as Partial<Record<string, string>>;

    const saved = valuesOf(theme ?? { name: null, settings: source!.settings });
    const target =
        theme === null ? { source: source!.slug } : { theme_id: theme.id };

    const [initial] = useState(
        () => kept ?? (draft === null ? saved : valuesOf(draft)),
    );
    const form = useForm<FormValues>(initial);
    const values = form.data;
    const [hadUnsaved, setHadUnsaved] = useState(() => !isSame(initial, saved));
    const isDirty = !isSame(values, saved);

    /** Colours whose entry was finished, so an invalid one is an error. */
    const [finished, setFinished] = useState<ColorName[]>([]);
    const [isSummaryShown, setIsSummaryShown] = useState(false);
    /** Pairs the server refused to save, with the settings it refused. */
    const [refused, setRefused] = useState<{
        settings: string;
        failures: Failure[];
    } | null>(null);
    /** Counts the refusals, so that the same message is announced again. */
    const [refusals, setRefusals] = useState(0);
    const [correction, setCorrection] = useState<{
        field: ColorName;
        /** The reason is the advice below the colours. */
        isUnreadable: boolean;
    } | null>(null);
    const readability = useRef<HTMLDivElement>(null);
    const [mode, setMode] = useState<'light' | 'dark'>('light');
    const [isPreviewOpen, setIsPreviewOpen] = useState(false);
    const [isOpeningSite, setIsOpeningSite] = useState(false);
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);

    const isEditable = can.update && base !== null;
    const isBusy = form.processing || isOpeningSite;
    const invalid = invalidColors(values);
    const settings = settingsOf(values);
    const settingsKey = JSON.stringify(settings);
    const preview = useThemePreview(
        isEditable && invalid.length === 0
            ? ({ ...target, settings } as ThemePreviewRequest)
            : null,
    );
    const isRefused = refused?.settings === settingsKey;
    const causes = readabilityCauses(
        isRefused
            ? refused.failures
            : preview.isUnavailable
              ? []
              : (preview.failures ?? []),
    );
    const isKnownUnreadable =
        causes.length > 0 && (isRefused || preview.isCurrent);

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

    function change(name: keyof FormValues, value: string) {
        form.setData((data) => ({ ...data, [name]: value }));
    }

    /** Takes over the saved state, e.g. after a save. */
    function adopt(savedTheme: App.Data.Admin.Themes.ThemeFormData) {
        form.setData(valuesOf(savedTheme));
        setHadUnsaved(false);
        setFinished([]);
        setIsSummaryShown(false);
    }

    function refuse(failures: Failure[]) {
        setRefusals((count) => count + 1);
        setCorrection({
            field: fieldToCorrect(readabilityCauses(failures)),
            isUnreadable: true,
        });
    }

    function submit() {
        if (isBusy || !isEditable) {
            return;
        }

        if (invalid.length > 0) {
            setFinished([...COLORS]);
            setIsSummaryShown(true);
            setCorrection({ field: invalid[0], isUnreadable: false });

            return;
        }

        if (isKnownUnreadable) {
            refuse(isRefused ? refused.failures : (preview.failures ?? []));

            return;
        }

        form.transform((data) => ({
            name: data.name,
            settings,
            ...(theme === null ? target : { version: data.version }),
        }));
        form.submit(theme === null ? store() : update(theme.id), {
            preserveScroll: true,
            onFlash: ({ contrastFailures }) => {
                const failures = contrastFailures as Failure[] | undefined;

                if (failures && failures.length > 0) {
                    setRefused({ settings: settingsKey, failures });
                    refuse(failures);
                }
            },
            onError: (refusal) => setIsConflictOpen('conflict' in refusal),
            onSuccess: (page) => {
                const savedTheme = (page.props as unknown as Editor).theme;

                if (theme !== null && savedTheme) {
                    adopt(savedTheme);
                }
            },
        });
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
                ...(theme === null ? {} : { version: values.version }),
            },
            {
                preserveScroll: true,
                onStart: () => setIsOpeningSite(true),
                onFinish: () => setIsOpeningSite(false),
                onError: () => setIsPreviewOpen(false),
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

    const generalErrors = Object.entries(errors)
        .filter(
            ([key]) =>
                !PLACED_ERRORS.includes(key) &&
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
                        {text(theme.isActive ? 'activeNote' : 'inactive', {
                            name: base.name,
                        })}{' '}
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

    if (base === null) {
        return (
            <Stack gap="default">
                {header}
                <Alert
                    tone="danger"
                    title={text('baseGone')}
                    description={<Link href={index()}>{text('toList')}</Link>}
                />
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
            disabled={invalid.length > 0 || form.processing}
            onClick={seeOnSite}
        >
            {text('seeOnSite')}
        </Button>
    );
    const siteHint = isEditable && (
        <Text variant="caption" tone="muted">
            {text(invalid.length > 0 ? 'seeOnSiteBlocked' : 'seeOnSiteHint')}
        </Text>
    );

    const choiceField = (
        name: ChoiceName,
        choices: { value: string; label: string }[],
    ) => (
        <SelectField
            id={`${id}-${name}`}
            name={name}
            label={text(name)}
            value={values[name]}
            onChange={(value) => change(name, value)}
            error={errors[`settings.${name}`]}
            disabled={!isEditable || isBusy}
            options={[
                {
                    value: AS_IN_BASE,
                    label: text('asInBase', { name: base.name }),
                },
                ...choices,
            ]}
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
                <ErrorSummary title={text('errorTitle')} items={summary} />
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
                        </div>
                    )}
                </FormSection>

                <FormSection title={text('fonts')}>
                    {choiceField('headingFont', options.fonts)}
                    {choiceField('bodyFont', options.fonts)}
                </FormSection>

                <FormSection title={text('shape')}>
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

                {(isEditable || !isWide) && (
                    <FormActions sticky>
                        {/* One at a time: unreadable colours publish nothing. */}
                        {(isKnownUnreadable || theme?.isActive) &&
                            isEditable && (
                                <Text variant="caption">
                                    {text(
                                        isKnownUnreadable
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
            {deleteDialog}
        </Stack>
    );
}
