import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    AppearancePreview,
    Button,
    Card,
    CardTitle,
    Heading,
    Skeleton,
    Stack,
    Surface,
    Tabs,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { preview } from '@/routes/admin/themes/draft';
import type { Overrides } from './theme-overrides';

type Settings = App.Data.Admin.Themes.ThemeSettingsData;
type Answer = App.Data.Admin.Themes.ThemeDraftPreviewData;

/** The theme whose colours are tried: a stored one, or the one being copied. */
export type ThemePreviewRequest = {
    settings: Settings;
    /** Only with `themes.advanced`. */
    overrides?: Overrides;
} & ({ theme_id: number } | { source: string });

type Checked = {
    /** Request the answer belongs to. */
    key: string;
    failures: Answer['failures'];
    colors: Answer['colors'];
};

/** Wait after the last change, so that dragging in a picker sends one request. */
const PREVIEW_DELAY = 200;

/**
 * A stylesheet of this page alone: the panel's CSP allows no inline styles.
 * Null in a browser without constructed stylesheets; the sample then keeps the
 * default look and the form works as usual.
 */
function useAdoptedStyles() {
    const sheet = useRef<CSSStyleSheet | null>(null);

    useEffect(() => {
        if (
            !('adoptedStyleSheets' in document) ||
            typeof CSSStyleSheet !== 'function' ||
            !('replaceSync' in CSSStyleSheet.prototype)
        ) {
            return;
        }

        const adopted = new CSSStyleSheet();
        sheet.current = adopted;
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, adopted];

        return () => {
            sheet.current = null;
            document.adoptedStyleSheets = document.adoptedStyleSheets.filter(
                (other) => other !== adopted,
            );
        };
    }, []);

    return sheet;
}

/**
 * Asks the server for the look and the readability of unsaved settings and
 * applies the look to the sample. `null` (an unfinished colour) asks nothing.
 * After a failed request the last look stays; saving does not depend on it.
 */
export function useThemePreview(request: ThemePreviewRequest | null) {
    const http = useHttp<ThemePreviewRequest, Answer>(
        request ?? { source: '', settings: {} as Settings },
    );
    const client = useRef(http);
    const sheet = useAdoptedStyles();
    const lastSent = useRef(0);
    const lastApplied = useRef(0);
    const [checked, setChecked] = useState<Checked | null>(null);
    const [hasFailed, setHasFailed] = useState(false);
    const key = request === null ? null : JSON.stringify(request);

    useEffect(() => {
        client.current = http;
    });

    useEffect(() => {
        if (key === null) {
            return;
        }

        async function ask(body: string) {
            const order = ++lastSent.current;

            try {
                client.current.transform(
                    () => JSON.parse(body) as ThemePreviewRequest,
                );
                const answer = await client.current.post(preview.url());

                // A slow answer to an older question.
                if (order < lastApplied.current) {
                    return;
                }

                if (!answer) {
                    throw new Error('The settings were refused.');
                }

                lastApplied.current = order;
                sheet.current?.replaceSync(answer.css);
                setChecked({
                    key: body,
                    failures: answer.failures,
                    colors: answer.colors,
                });

                // A newer question that failed is still without an answer.
                if (order === lastSent.current) {
                    setHasFailed(false);
                }
            } catch {
                if (order === lastSent.current) {
                    setHasFailed(true);
                }
            }
        }

        const timer = window.setTimeout(
            () => void ask(key),
            lastSent.current === 0 ? 0 : PREVIEW_DELAY,
        );

        return () => window.clearTimeout(timer);
    }, [key, sheet]);

    const isCurrent = checked !== null && checked.key === key;

    return {
        /** The settings changed and nobody could check the new ones. */
        isUnavailable: hasFailed && !isCurrent,
        /** The last answer is about the settings as they are now. */
        isCurrent,
        /** Null before the first answer. */
        failures: checked?.failures ?? null,
        /** Calculated colours of the last answer, for the advanced part. */
        colors: checked?.colors ?? null,
    };
}

type Mode = 'light' | 'dark';

export type ThemeSampleProps = {
    slug: string;
    mode: Mode;
    onModeChange: (mode: Mode) => void;
    /** The look has not arrived yet. */
    isLoading: boolean;
};

/** A small page in the unsaved look, light or dark whatever the panel uses. */
export function ThemeSample({
    slug,
    mode,
    onModeChange,
    isLoading,
}: ThemeSampleProps) {
    const { t } = useTranslation();
    const text = (key: string) => t(`admin.themes.editor.${key}`);

    const sample = (shown: Mode) =>
        isLoading ? (
            <Stack gap="tight">
                <Skeleton shape="rect" size="lg" />
                <Skeleton shape="rect" size="lg" />
                <Skeleton shape="rect" size="sm" />
            </Stack>
        ) : (
            <AppearancePreview
                theme={slug}
                mode={shown}
                label={t('admin.themes.editor.sample', { mode: text(shown) })}
            >
                <Stack gap="default">
                    <Stack gap="tight" align="start">
                        <Heading level={3} variant="section">
                            {text('sampleHeading')}
                        </Heading>
                        <Text>{text('sampleText')}</Text>
                        <Button>{text('sampleButton')}</Button>
                    </Stack>
                    <TextField
                        name="sample-field"
                        label={text('sampleField')}
                        value={text('sampleFieldValue')}
                        error={text('sampleFieldError')}
                        onChange={() => {}}
                    />
                    <Card padding="compact">
                        <Stack gap="tight">
                            <CardTitle>{text('sampleCard')}</CardTitle>
                            <Text tone="muted">{text('sampleCardText')}</Text>
                        </Stack>
                    </Card>
                    <Surface tone="inverted" padding="compact">
                        <Stack gap="tight">
                            <Heading level={3} variant="group" tone="inverted">
                                {text('sampleBlock')}
                            </Heading>
                            <Text tone="inverted">
                                {text('sampleBlockText')}
                            </Text>
                        </Stack>
                    </Surface>
                </Stack>
            </AppearancePreview>
        );

    return (
        <Stack gap="tight">
            <Tabs
                ariaLabel={text('sampleMode')}
                value={mode}
                // Hides the other panel for good; an empty one keeps its gap.
                keepMounted
                onValueChange={(next) => onModeChange(next as Mode)}
                items={(['light', 'dark'] as const).map((value) => ({
                    value,
                    label: text(value),
                    content: sample(value),
                }))}
            />
            <Text variant="caption" tone="muted">
                {text('sampleNote')}
            </Text>
        </Stack>
    );
}
