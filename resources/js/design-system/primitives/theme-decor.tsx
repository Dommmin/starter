import { router } from '@inertiajs/react';
import { lazy, Suspense, useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from '@/i18n';
import { destroy as previewDestroy } from '@/routes/admin/themes/preview';
import { aboveBottomBar, useBottomBarOverlap } from './bottom-bar';
import { Button } from './button';
import type { ThemeEffectsProps } from './theme-effects';

const ThemeEffects = lazy(() => import('./theme-effects'));

/** The effect of the active theme, fetched and rendered in the browser. */
export function ThemeDecor({
    effect,
    place,
}: {
    effect: string | null | undefined;
    place: ThemeEffectsProps['place'];
}) {
    const [isMounted, setMounted] = useState(false);

    useEffect(() => setMounted(true), []);

    if (!effect || !isMounted) {
        return null;
    }

    return (
        <Suspense fallback={null}>
            <ThemeEffects effect={effect} place={place} />
        </Suspense>
    );
}

/** Above anything of the page, whatever its z-index. */
function showInTopLayer(notice: HTMLDivElement | null) {
    notice?.showPopover?.();
}

/**
 * Tells the administrator that only they see this theme. `editUrl` leads back
 * to the form of a draft, which keeps the unsaved changes.
 *
 * Custom CSS that hides or covers the page in an ordinary way does not take
 * the notice with it: it is outside the page, in the top layer, and
 * theme-preview-guard.blade.php protects it. The same styles keep
 * dialogs and the phone menu clear of it. Whatever the CSS does, the panel
 * can end the preview.
 */
export function ThemePreviewNotice({ editUrl }: { editUrl?: string | null }) {
    const { t } = useTranslation();
    const [isMounted, setMounted] = useState(false);
    const barOverlap = useBottomBarOverlap('[data-bottom-bar]:not([popover])');

    useEffect(() => setMounted(true), []);

    // The floating buttons rise above the notice (`watchViewport`), so they
    // measure again whenever it has appeared or moved.
    useEffect(() => {
        window.dispatchEvent(new Event('resize'));
    }, [isMounted, barOverlap]);

    if (!isMounted) {
        return null;
    }

    return createPortal(
        <div
            ref={showInTopLayer}
            popover="manual"
            role="status"
            data-slot="theme-preview-notice"
            data-bottom-bar
            style={aboveBottomBar(
                barOverlap,
                'var(--theme-preview-clearance, 9rem)',
            )}
            className="inset-x-4 top-auto bottom-[max(1rem,env(safe-area-inset-bottom))] mx-auto flex w-fit flex-wrap items-center justify-center gap-3 rounded-lg border border-border bg-popover p-3 text-sm text-popover-foreground shadow-lg"
        >
            <span>{t('themePreview.message')}</span>
            {editUrl && (
                <Button variant="primary" size="sm" href={editUrl}>
                    {t('themePreview.edit')}
                </Button>
            )}
            <Button
                variant="outline"
                size="sm"
                onClick={() => router.delete(previewDestroy.url())}
            >
                {t('themePreview.end')}
            </Button>
        </div>,
        document.body,
    );
}
