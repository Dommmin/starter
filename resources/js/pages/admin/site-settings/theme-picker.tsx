import { router } from '@inertiajs/react';
import {
    Alert,
    AppearancePreview,
    Badge,
    Button,
    Grid,
    Heading,
    Inline,
    Stack,
    Surface,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { styles } from '@/routes/admin/themes';
import {
    destroy as previewDestroy,
    store as previewStore,
} from '@/routes/admin/themes/preview';

type ThemePickerProps = {
    themes: string[];
    /** Current form value; '' means the configured theme. */
    value: string;
    /** The theme visitors see now. */
    activeTheme: string;
    /** The theme this session previews. */
    previewTheme: string | null;
    onSelect: (theme: string) => void;
    disabled?: boolean;
};

const MODES = ['light', 'dark'] as const;

/**
 * Themes of the public site with a light and a dark sample of each. Choosing
 * one only fills the form; the form saves it. "Preview" shows it on the site
 * to this administrator alone.
 */
export function ThemePicker({
    themes,
    value,
    activeTheme,
    previewTheme,
    onSelect,
    disabled = false,
}: ThemePickerProps) {
    const { t } = useTranslation();
    const selected = value === '' ? activeTheme : value;

    return (
        <Surface>
            <link rel="stylesheet" href={styles.url()} />
            <Stack gap="default">
                <Stack gap="tight">
                    <Heading level={2} variant="group">
                        {t('admin.themes.title')}
                    </Heading>
                    <Text variant="caption" tone="muted">
                        {t('admin.themes.help')}
                    </Text>
                </Stack>

                {previewTheme !== null && (
                    <Alert
                        tone="neutral"
                        title={t('admin.themes.previewing', {
                            name: t(`admin.themes.${previewTheme}.name`),
                        })}
                        description={
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    router.delete(previewDestroy.url())
                                }
                            >
                                {t('admin.themes.endPreview')}
                            </Button>
                        }
                    />
                )}

                <Grid layout="cards" gap="default">
                    {themes.map((theme) => {
                        const name = t(`admin.themes.${theme}.name`);
                        const isApplied = theme === selected;
                        const isSaved = theme === activeTheme;

                        return (
                            <Stack key={theme} gap="tight">
                                {MODES.map((mode) => (
                                    <AppearancePreview
                                        key={mode}
                                        theme={theme}
                                        mode={mode}
                                        label={t(
                                            `admin.themes.sample.${mode}`,
                                            {
                                                name,
                                            },
                                        )}
                                    >
                                        <Stack gap="tight">
                                            <Heading
                                                level={3}
                                                variant="section"
                                            >
                                                {t('admin.themes.sample.title')}
                                            </Heading>
                                            <Inline gap="tight">
                                                <Button variant="primary">
                                                    {t(
                                                        'admin.themes.sample.action',
                                                    )}
                                                </Button>
                                                <Badge tone="primary">
                                                    {t(
                                                        'admin.themes.sample.badge',
                                                    )}
                                                </Badge>
                                            </Inline>
                                        </Stack>
                                    </AppearancePreview>
                                ))}
                                <Inline gap="tight" justify="between">
                                    <Heading level={3} variant="group">
                                        {name}
                                    </Heading>
                                    {isApplied && isSaved && (
                                        <Badge tone="success">
                                            {t('admin.themes.current')}
                                        </Badge>
                                    )}
                                    {isApplied && !isSaved && (
                                        <Badge tone="primary">
                                            {t('admin.themes.unsaved')}
                                        </Badge>
                                    )}
                                </Inline>
                                <Text variant="caption" tone="muted">
                                    {t(`admin.themes.${theme}.description`)}
                                </Text>
                                <Inline gap="tight">
                                    {!isApplied && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled={disabled}
                                            onClick={() => onSelect(theme)}
                                            ariaLabel={t(
                                                'admin.themes.chooseNamed',
                                                { name },
                                            )}
                                        >
                                            {t('admin.themes.choose')}
                                        </Button>
                                    )}
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        disabled={disabled}
                                        onClick={() =>
                                            router.post(previewStore.url(), {
                                                theme,
                                            })
                                        }
                                        ariaLabel={t(
                                            'admin.themes.previewNamed',
                                            { name },
                                        )}
                                    >
                                        {t('admin.themes.preview')}
                                    </Button>
                                </Inline>
                            </Stack>
                        );
                    })}
                </Grid>
            </Stack>
        </Surface>
    );
}
