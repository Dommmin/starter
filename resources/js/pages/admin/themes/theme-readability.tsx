import { Alert, Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type Failure = App.Data.Admin.Themes.ContrastFailureData;

/** Why something is hard to see, in terms of what the form can change. */
export type ReadabilityCause =
    | 'text'
    | 'messages'
    | 'highlight'
    | 'elements'
    | 'dark';

const CAUSES: ReadabilityCause[] = [
    'text',
    'messages',
    'highlight',
    'elements',
    'dark',
];

/** Cards and menus repeat the text and the background of the page. */
const TEXT_TOKENS = [
    '--foreground',
    '--card-foreground',
    '--popover-foreground',
];

function causeOf({ mode, front }: Failure): ReadabilityCause {
    if (mode === 'dark') {
        return 'dark';
    }

    if (TEXT_TOKENS.includes(front)) {
        return 'text';
    }

    if (front.startsWith('--status-')) {
        return 'messages';
    }

    return front === '--surface-emphasis-foreground' ? 'highlight' : 'elements';
}

/** The causes behind the pairs, each once, the most important first. */
export function readabilityCauses(failures: Failure[]): ReadabilityCause[] {
    const found = new Set(failures.map(causeOf));

    // The block is the same two colours the other way round.
    if (found.has('text')) {
        found.delete('highlight');
    }

    return CAUSES.filter((cause) => found.has(cause));
}

/** The field to correct first. */
export function fieldToCorrect(
    causes: ReadabilityCause[],
): 'primary' | 'background' | 'text' {
    switch (causes[0]) {
        case 'text':
        case 'highlight':
            return 'text';
        case 'messages':
            return 'background';
        default:
            return 'primary';
    }
}

export type ThemeReadabilityProps = {
    /** `checking` only before the first answer. */
    status: 'checking' | 'checked' | 'unavailable';
    causes: ReadabilityCause[];
    baseName: string;
};

/** Whether the chosen colours can be read, with advice instead of numbers. */
export function ThemeReadability({
    status,
    causes,
    baseName,
}: ThemeReadabilityProps) {
    const { t } = useTranslation();

    if (causes.length > 0) {
        return (
            <Stack gap="tight">
                {causes.map((cause) => (
                    <Alert
                        key={cause}
                        tone="danger"
                        title={t(`admin.themes.editor.unreadable.${cause}`, {
                            name: baseName,
                        })}
                    />
                ))}
            </Stack>
        );
    }

    if (status === 'checked') {
        return (
            <Alert tone="success" title={t('admin.themes.editor.readable')} />
        );
    }

    return (
        <Alert
            title={t(
                status === 'checking'
                    ? 'admin.themes.editor.checking'
                    : 'admin.themes.editor.notChecked',
            )}
        />
    );
}
