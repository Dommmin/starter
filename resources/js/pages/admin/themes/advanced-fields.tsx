import { useState } from 'react';
import {
    Alert,
    Button,
    CodeField,
    ColorField,
    ConfirmDialog,
    Dialog,
    DisclosureCard,
    Grid,
    Heading,
    ItemList,
    RadioGroupField,
    Stack,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import {
    CSS_EXAMPLE,
    CSS_SLOTS,
    CSS_SLOTS_MISSING_ON_PHOTO,
    slotLabelKey,
} from './css-slots';
import {
    hexOf,
    MODES,
    OVERLAY,
    perMode,
    tokenLabelKey,
    type Mode,
    type Overrides,
} from './theme-overrides';

type Failure = App.Data.Admin.Themes.ContrastFailureData;
type Options = App.Data.Admin.Themes.ThemeAdvancedOptionsData;

/** Id of a field here: a token in one mode, or `css`. */
export const overrideField = (mode: Mode, token: string) => `${mode}${token}`;
export const CSS_FIELD = 'css';

export type AdvancedFieldsProps = {
    /** Prefix of the field ids. */
    id: string;
    groups: Options['groups'];
    /** What each token has without an override of its own. */
    colors: Options['colors'];
    overrides: Overrides;
    onOverride: (mode: Mode, token: string, entry: string) => void;
    onOverrideBlur: (mode: Mode, token: string) => void;
    customCss: string;
    onCustomCss: (css: string) => void;
    /** Clears the overrides and the CSS; left out when there are none. */
    onRestore?: () => void;
    /** Shared with the sample, so both show the same colours. */
    mode: Mode;
    onModeChange: (mode: Mode) => void;
    errorOf: (mode: Mode, token: string) => string | undefined;
    cssError?: string;
    /** Open from the start: the theme already has such values. */
    defaultOpen: boolean;
    /** Field about to take the focus: whatever hides it opens. */
    revealed: string | null;
    disabled: boolean;
};

/**
 * Every colour of the theme and its custom CSS, for whoever builds the site.
 * The server gives these values only to accounts with `themes.advanced`.
 */
export function AdvancedFields({
    id,
    groups,
    colors,
    overrides,
    onOverride,
    onOverrideBlur,
    customCss,
    onCustomCss,
    onRestore,
    mode,
    onModeChange,
    errorOf,
    cssError,
    defaultOpen,
    revealed,
    disabled,
}: AdvancedFieldsProps) {
    const { t } = useTranslation();
    const text = (key: string, values?: Record<string, string>) =>
        t(`admin.themes.advanced.${key}`, values);
    const [isRestoreOpen, setIsRestoreOpen] = useState(false);

    const modeName = (value: Mode) => t(`admin.themes.editor.${value}`);

    const colorField = (token: string) => {
        const entry = overrides[mode][token] ?? '';
        const calculated = colors[mode][token] ?? '';
        const field = {
            id: `${id}-${overrideField(mode, token)}`,
            name: `overrides.${mode}.${token}`,
            label: t(tokenLabelKey(token)),
            value: entry,
            onChange: (value: string) => onOverride(mode, token, value),
            onBlur: () => onOverrideBlur(mode, token),
            error: errorOf(mode, token),
            disabled,
        };
        const key = overrideField(mode, token);
        // The switch may be out of sight, and both modes have the same fields.
        const origin = `${token} · ${modeName(mode)}`;

        // A picker cannot show a translucent colour.
        return token === OVERLAY ? (
            <TextField
                key={key}
                {...field}
                autoComplete="off"
                description={`${origin} · ${text('overlayHint', { value: calculated })}`}
            />
        ) : (
            <ColorField
                key={key}
                {...field}
                pickerLabel={t('admin.themes.editor.picker')}
                fallback={
                    entry === '' ? calculated : (hexOf(entry) ?? calculated)
                }
                hint={`${origin} · ${
                    entry === ''
                        ? text('asCalculated')
                        : t('admin.themes.editor.ownColor')
                }`}
                resetLabel={text('reset')}
            />
        );
    };

    /** The same cards for both modes, so that an open one stays open. */
    const groupCard = ({ id: group, tokens }: Options['groups'][number]) => {
        const own = perMode((counted) =>
            String(
                tokens.filter(
                    (token) => (overrides[counted][token] ?? '') !== '',
                ).length,
            ),
        );

        return (
            <DisclosureCard
                key={group}
                level={3}
                title={text(`groups.${group}`)}
                description={
                    MODES.some((counted) => own[counted] !== '0')
                        ? text('ownCount', own)
                        : undefined
                }
                forceOpen={tokens.some(
                    (token) => overrideField(mode, token) === revealed,
                )}
            >
                <Grid layout="split" gap="tight">
                    {tokens.map(colorField)}
                </Grid>
            </DisclosureCard>
        );
    };

    return (
        <DisclosureCard
            title={text('title')}
            description={text('description')}
            defaultOpen={defaultOpen}
            forceOpen={revealed !== null}
        >
            <Stack gap="tight">
                <Heading level={3} variant="group">
                    {text('colors')}
                </Heading>
                <Text variant="caption" tone="muted">
                    {text('colorsHint')}
                </Text>
            </Stack>
            <RadioGroupField
                name="override-mode"
                label={text('mode')}
                value={mode}
                onChange={(next) => onModeChange(next as Mode)}
                options={MODES.map((value) => ({
                    value,
                    label: modeName(value),
                }))}
            />
            <Stack gap="tight">{groups.map(groupCard)}</Stack>
            <CodeField
                id={`${id}-${CSS_FIELD}`}
                name="custom_css"
                label={text('css')}
                description={text('cssHint')}
                value={customCss}
                onChange={onCustomCss}
                error={cssError}
                disabled={disabled}
            />
            <Stack gap="tight">
                <Heading level={3} variant="group">
                    {text('slotsTitle')}
                </Heading>
                <Text variant="caption" tone="muted">
                    {text('slotsHint', {
                        names: CSS_SLOTS_MISSING_ON_PHOTO.join(', '),
                    })}
                </Text>
                <Text variant="code">{CSS_EXAMPLE}</Text>
                <ItemList
                    items={CSS_SLOTS.map((slot) => ({
                        id: slot,
                        content: (
                            <>
                                <Text as="span" variant="code">
                                    {slot}
                                </Text>
                                <Text as="span" variant="caption" tone="muted">
                                    {t(slotLabelKey(slot))}
                                </Text>
                            </>
                        ),
                    }))}
                />
            </Stack>
            {onRestore && (
                <Stack gap="tight" align="start">
                    <Button
                        variant="outline"
                        disabled={disabled}
                        onClick={() => setIsRestoreOpen(true)}
                    >
                        {text('restore')}
                    </Button>
                </Stack>
            )}
            <ConfirmDialog
                open={isRestoreOpen}
                onOpenChange={setIsRestoreOpen}
                title={text('restoreTitle')}
                description={text('restoreDescription')}
                confirmLabel={text('restoreConfirm')}
                cancelLabel={text('restoreBack')}
                closeLabel={t('actions.close')}
                tone="destructive"
                onConfirm={() => {
                    setIsRestoreOpen(false);
                    onRestore?.();
                }}
            />
        </DisclosureCard>
    );
}

/** One line per pair, e.g. "Text on Page background: 1.61, needs 4.5 (Dark)". */
export function useContrastPairs(): (failures: Failure[]) => string[] {
    const { t, formatNumber } = useTranslation();

    return (failures) =>
        failures.map(({ front, back, ratio, minimum, mode }) =>
            t('admin.themes.advanced.pair', {
                front: t(tokenLabelKey(front)),
                back: t(tokenLabelKey(back)),
                ratio: formatNumber(ratio),
                minimum: formatNumber(minimum),
                mode: t(`admin.themes.editor.${mode}`),
            }),
        );
}

/** The pairs behind weak contrast, for somebody who may save them anyway. */
export function WeakPairs({ pairs }: { pairs: string[] }) {
    const { t } = useTranslation();

    return (
        <Stack gap="tight">
            <Alert
                tone="danger"
                title={t('admin.themes.advanced.weakTitle')}
                description={t('admin.themes.advanced.weakDescription')}
            />
            <PairList pairs={pairs} />
        </Stack>
    );
}

export type AcceptWeakDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    pairs: string[];
    onAccept: () => void;
};

/** Asks before weak contrast is saved, with every pair on a line of its own. */
export function AcceptWeakDialog({
    open,
    onOpenChange,
    pairs,
    onAccept,
}: AcceptWeakDialogProps) {
    const { t } = useTranslation();

    return (
        <Dialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('admin.themes.advanced.acceptTitle')}
            description={t('admin.themes.advanced.acceptDescription')}
            closeLabel={t('actions.close')}
            actions={
                <>
                    <Button
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        {t('admin.themes.advanced.acceptBack')}
                    </Button>
                    <Button onClick={onAccept}>
                        {t('admin.themes.advanced.accept')}
                    </Button>
                </>
            }
        >
            <PairList pairs={pairs} />
        </Dialog>
    );
}

function PairList({ pairs }: { pairs: string[] }) {
    return (
        <ItemList items={pairs.map((pair) => ({ id: pair, content: pair }))} />
    );
}
