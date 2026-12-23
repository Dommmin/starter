import { router } from '@inertiajs/react';
import { lazy, Suspense, useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from '@/i18n';
import { destroy as previewDestroy } from '@/routes/admin/themes/preview';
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
 * The custom CSS of the theme may hide or cover the page, but not the way out
 * of its preview: the notice is outside the page, in the top layer, and its
 * important utilities win over important rules without a cascade layer.
 * app.blade.php keeps <html> and <body> visible in the same way.
 */
export function ThemePreviewNotice({ editUrl }: { editUrl?: string | null }) {
    const { t } = useTranslation();
    const [isMounted, setMounted] = useState(false);

    useEffect(() => setMounted(true), []);

    if (!isMounted) {
        return null;
    }

    return createPortal(
        <div
            ref={showInTopLayer}
            popover="manual"
            role="status"
            className="pointer-events-auto! visible! fixed! top-20! right-4! bottom-auto! left-4! z-40 ml-auto! flex! h-fit! w-fit! flex-wrap items-center justify-center gap-3 rounded-lg border border-border bg-popover p-3 text-sm text-popover-foreground opacity-100! shadow-lg *:inline-flex! **:pointer-events-auto! **:visible! **:opacity-100!"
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
