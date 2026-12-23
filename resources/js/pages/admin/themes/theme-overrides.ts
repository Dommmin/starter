import { parseHexColor } from '@/design-system/primitives';

export type Mode = 'light' | 'dark';

export const MODES: Mode[] = ['light', 'dark'];

type Colors = Record<string, string>;

/** Overrides as typed, by token; '' or no entry means "as calculated". */
export type Overrides = Record<Mode, Colors>;

/** The one token whose colour may be translucent. */
export const OVERLAY = '--overlay';

/** The same colours as `Color::parse()` and `StoredTheme` of the server. */
const NUMBER = String.raw`(-?(?:\d+(?:\.\d+)?|\.\d+))`;
const OPAQUE = new RegExp(
    String.raw`^oklch\(\s*${NUMBER}(%?)\s+${NUMBER}\s+${NUMBER}\s*\)$`,
);
const TRANSLUCENT =
    /^oklch\(\d+(?:\.\d+)?%? \d+(?:\.\d+)? \d+(?:\.\d+)? \/ \d+(?:\.\d+)?%?\)$/;

export function perMode<Value>(valueOf: (mode: Mode) => Value) {
    return Object.fromEntries(
        MODES.map((mode) => [mode, valueOf(mode)]),
    ) as Record<Mode, Value>;
}

/** The value to save for an entry; null when it is no colour for this token. */
export function parseOverride(token: string, entry: string): string | null {
    const value = entry.trim();

    if (OPAQUE.test(value) || (token === OVERLAY && TRANSLUCENT.test(value))) {
        return value;
    }

    return parseHexColor(value);
}

/** `#rrggbb` of an opaque entry, for a colour picker; null for any other. */
export function hexOf(entry: string): string | null {
    const parts = OPAQUE.exec(entry.trim());

    if (parts === null) {
        return parseHexColor(entry);
    }

    const lightness = Math.min(
        1,
        Math.max(0, Number(parts[1]) / (parts[2] === '%' ? 100 : 1)),
    );
    const chroma = Math.max(0, Number(parts[3]));
    const hue = (Number(parts[4]) * Math.PI) / 180;
    const a = chroma * Math.cos(hue);
    const b = chroma * Math.sin(hue);
    // OKLab to linear sRGB, as Color::linearChannels() of the server.
    const l = (lightness + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const m = (lightness - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const s = (lightness - 0.0894841775 * a - 1.291485548 * b) ** 3;

    return `#${[
        4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ]
        .map((channel) => {
            const linear = Math.min(1, Math.max(0, channel));
            const encoded =
                linear <= 0.0031308
                    ? 12.92 * linear
                    : 1.055 * linear ** (1 / 2.4) - 0.055;

            return Math.round(encoded * 255)
                .toString(16)
                .padStart(2, '0');
        })
        .join('')}`;
}

/** Entries that are no colour, in the order of the form. */
export function invalidOverrides(
    overrides: Overrides,
): { mode: Mode; token: string }[] {
    return MODES.flatMap((mode) =>
        Object.entries(overrides[mode])
            .filter(
                ([token, entry]) =>
                    entry.trim() !== '' && parseOverride(token, entry) === null,
            )
            .map(([token]) => ({ mode, token })),
    );
}

/** The overrides to send: only the colours that were chosen, by name. */
export function chosenOverrides(overrides: Overrides): Overrides {
    const chosen = (colors: Colors): Colors =>
        Object.fromEntries(
            Object.entries(colors)
                .map(
                    ([token, entry]) =>
                        [token, parseOverride(token, entry)] as const,
                )
                .filter((entry): entry is [string, string] => entry[1] !== null)
                .sort(([first], [second]) => (first < second ? -1 : 1)),
        );

    return perMode((mode) => chosen(overrides[mode]));
}

/** Translation key of a token: `--muted-foreground` is `mutedForeground`. */
export function tokenLabelKey(token: string): string {
    const name = token
        .slice(2)
        .replace(/-([a-z0-9])/g, (_, letter: string) => letter.toUpperCase());

    return `admin.themes.advanced.tokens.${name}`;
}
