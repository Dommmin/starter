import type { ReactNode } from 'react';

export type AppearancePreviewProps = {
    /** Slug of the public theme shown (`data-theme`). */
    theme: string;
    /** Light or dark tokens, whatever the page itself uses. */
    mode: 'light' | 'dark';
    /** Accessible description of the sample, e.g. the theme it shows. */
    label: string;
    children: ReactNode;
    className?: never;
    style?: never;
};

/**
 * A sample of the public site in one theme and mode, for comparing themes
 * side by side. The box re-declares the public tokens (app.css, then the
 * generated `admin/themes/preview.css` of the screen), so it shows the public
 * look even inside the admin surface. The sample is inert: its buttons and
 * links are pictures, not controls.
 */
export function AppearancePreview({
    theme,
    mode,
    label,
    children,
}: AppearancePreviewProps) {
    return (
        <div
            data-appearance-preview=""
            data-theme={theme}
            data-mode={mode}
            role="img"
            aria-label={label}
            inert
            className="rounded-lg border border-border-subtle bg-background p-4 font-sans text-foreground"
        >
            {children}
        </div>
    );
}
