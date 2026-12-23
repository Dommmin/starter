import { router } from '@inertiajs/react';
import { Palette } from 'lucide-react';
import {
    Alert,
    Badge,
    Button,
    DisclosureCard,
    Inline,
    Stack,
    Text,
    ThemeChoiceGroup,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as themesIndex, styles } from '@/routes/admin/themes';
import {
    destroy as previewDestroy,
    store as previewStore,
} from '@/routes/admin/themes/preview';

type ThemePickerProps = {
    themes: string[];
    /** Name by theme. */
    names: Record<string, string>;
    /** Description by theme; themes made in the panel have none. */
    descriptions: Record<string, string>;
    /** Decorative effect by theme, for themes that have one. */
    effects: Record<string, string>;
    /** Current form value; '' means the configured theme. */
    value: string;
    /** The theme visitors see now. */
    activeTheme: string;
    /** The theme in the saved settings; null means the configured one. */
    savedTheme: string | null;
    /** The theme this session previews. */
    previewTheme: string | null;
    onSelect: (theme: string) => void;
    /** Submits the settings form with the chosen theme. */
    onSave: () => void;
    disabled?: boolean;
    /** Shows the choice without previewing or saving it. */
    readOnly?: boolean;
};

/**
 * Themes of the public site as miniatures. Clicking one fills the form; below
 * them it can be saved, or tried on the site by this administrator alone.
 */
export function ThemePicker({
    themes,
    names,
    descriptions,
    effects,
    value,
    activeTheme,
    savedTheme,
    previewTheme,
    onSelect,
    onSave,
    disabled = false,
    readOnly = false,
}: ThemePickerProps) {
    const { t } = useTranslation();
    // A saved theme that no longer works is not on the list.
    const selected = themes.includes(value) ? value : activeTheme;
    const selectedName = names[selected];
    // Visitors then see another theme than the one in the settings.
    const isBroken = savedTheme !== null && !themes.includes(savedTheme);
    const isSaved = isBroken ? value === savedTheme : selected === activeTheme;

    return (
        <DisclosureCard
            title={t('admin.themes.title')}
            icon={Palette}
            description={t('admin.themes.active', {
                name: names[activeTheme],
            })}
            defaultOpen
            anchor="section-theme"
            forceOpen={!isSaved}
        >
            <link rel="stylesheet" href={styles.url()} />
            <Stack gap="default">
                <Text variant="caption" tone="muted">
                    {t('admin.themes.help')}
                </Text>

                {isBroken && (
                    <Alert
                        tone="danger"
                        title={t('admin.themes.picker.broken', {
                            name: names[activeTheme],
                        })}
                        description={
                            readOnly || !isSaved ? undefined : (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={disabled}
                                    onClick={() => onSelect(activeTheme)}
                                >
                                    {t('admin.themes.picker.chooseFallback', {
                                        name: names[activeTheme],
                                    })}
                                </Button>
                            )
                        }
                    />
                )}

                {previewTheme !== null && (
                    <Alert
                        tone="neutral"
                        title={t('admin.themes.previewing', {
                            name: names[previewTheme],
                        })}
                        description={
                            readOnly ? undefined : (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.delete(previewDestroy.url())
                                    }
                                >
                                    {t('admin.themes.endPreview')}
                                </Button>
                            )
                        }
                    />
                )}

                <ThemeChoiceGroup
                    name="theme-choice"
                    legend={t('admin.themes.title')}
                    modeLegend={t('admin.themes.mode.legend')}
                    lightLabel={t('admin.themes.mode.light')}
                    darkLabel={t('admin.themes.mode.dark')}
                    value={selected}
                    onChange={onSelect}
                    disabled={disabled || readOnly}
                    options={themes.map((theme) => ({
                        value: theme,
                        label: names[theme],
                        effect: effects[theme] ?? null,
                        note:
                            theme === activeTheme && (isSaved || !isBroken) ? (
                                <Badge tone="success">
                                    {t('admin.themes.index.onSite')}
                                </Badge>
                            ) : theme === selected ? (
                                <Badge tone="primary">
                                    {t('admin.themes.unsaved')}
                                </Badge>
                            ) : undefined,
                    }))}
                />

                <Inline gap="default" justify="between">
                    <Stack gap="tight">
                        <Text variant="body">{selectedName}</Text>
                        {descriptions[selected] && (
                            <Text variant="caption" tone="muted">
                                {descriptions[selected]}
                            </Text>
                        )}
                    </Stack>
                    <Inline gap="tight" wrap>
                        <Button variant="ghost" size="sm" href={themesIndex()}>
                            {t(
                                `admin.themes.picker.${readOnly ? 'viewThemes' : 'editThemes'}`,
                            )}
                        </Button>
                        {!readOnly && (
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={disabled}
                                onClick={() =>
                                    router.post(previewStore.url(), {
                                        theme: selected,
                                    })
                                }
                                ariaLabel={t('admin.themes.previewNamed', {
                                    name: selectedName,
                                })}
                            >
                                {t('admin.themes.preview')}
                            </Button>
                        )}
                        {!readOnly && !isSaved && (
                            <Button
                                size="sm"
                                disabled={disabled}
                                onClick={onSave}
                            >
                                {t('admin.themes.save')}
                            </Button>
                        )}
                    </Inline>
                </Inline>
            </Stack>
        </DisclosureCard>
    );
}
