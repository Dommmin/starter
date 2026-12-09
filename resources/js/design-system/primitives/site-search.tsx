import { Search } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from '@/i18n';
import { useLazyModule } from './lazy-popup';

export type SiteSearchProps = {
    /** Address of the results page; `?q=` is appended. */
    searchUrl: string;
    /** Address of the JSON suggestions; `?q=` is appended. */
    suggestionsUrl: string;
    className?: never;
    style?: never;
};

const loadDialog = () => import('./site-search-dialog');

/**
 * Search button of the public header. The dialog with the as-you-type
 * suggestions (`site-search-dialog.tsx`) loads on the first hover, focus or
 * click, so public pages do not download it with their first render.
 */
export function SiteSearch({ searchUrl, suggestionsUrl }: SiteSearchProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [requested, setRequested] = useState(false);
    const { module, preload } = useLazyModule(loadDialog, requested);

    return (
        <>
            <button
                type="button"
                aria-label={t('a11y.openSearch')}
                aria-haspopup="dialog"
                aria-expanded={open}
                onPointerEnter={preload}
                onFocus={preload}
                onClick={() => {
                    setRequested(true);
                    setOpen(true);
                }}
                className="flex min-h-[44px] min-w-[44px] cursor-pointer items-center justify-center rounded-full text-text-subtle transition-colors hover:bg-surface-subtle hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                <Search className="h-4 w-4" aria-hidden="true" />
            </button>
            {module !== null && (
                <module.SiteSearchDialog
                    open={open}
                    onOpenChange={setOpen}
                    searchUrl={searchUrl}
                    suggestionsUrl={suggestionsUrl}
                />
            )}
        </>
    );
}
