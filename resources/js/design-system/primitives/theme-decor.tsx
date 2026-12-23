import { router } from '@inertiajs/react';
import { lazy, Suspense, useEffect, useState } from 'react';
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

/**
 * Tells the administrator that only they see this theme. `editUrl` leads back
 * to the form of a draft, which keeps the unsaved changes.
 */
export function ThemePreviewNotice({ editUrl }: { editUrl?: string | null }) {
    const { t } = useTranslation();

    return (
        <div
            role="status"
            className="fixed top-20 right-4 left-4 z-40 ml-auto flex w-fit flex-wrap items-center justify-center gap-3 rounded-lg border border-border bg-popover p-3 text-sm text-popover-foreground shadow-lg"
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
        </div>
    );
}
