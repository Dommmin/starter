import { Accessibility } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from '@/i18n';
import { aboveBottomBar, useBottomBarOverlap } from './bottom-bar';
import {
    lazyPopupTriggerProps,
    useLazyModule,
    type LazyPopupTriggerProps,
} from './lazy-popup';

export type AccessibilitySwitcherProps = {
    /**
     * `icon` (default): compact button with the accessibility symbol,
     * named by `aria-label`.
     * `floating`: round button fixed to the bottom left corner, above the
     * cookie banner; every public page has it (see `PublicChrome`).
     */
    variant?: 'icon' | 'floating';
    className?: never;
    style?: never;
};

const loadDialog = () => import('./accessibility-dialog');

const triggerClasses: Record<'icon' | 'floating', string> = {
    icon: 'focus-visible:ring-ring text-text-subtle hover:bg-surface-subtle hover:text-foreground inline-flex min-h-[44px] min-w-[44px] cursor-pointer items-center justify-center rounded-full p-2 transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none',
    floating:
        'focus-visible:ring-ring bg-popover text-popover-foreground border-border hover:bg-surface-subtle fixed bottom-[max(1rem,env(safe-area-inset-bottom))] left-4 z-40 inline-flex min-h-[44px] min-w-[44px] cursor-pointer items-center justify-center rounded-full border shadow-lg focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none sm:left-6',
};

/**
 * Opens the accessibility preferences of the public site (text size,
 * contrast, motion, link underlines). The dialog
 * (`accessibility-dialog.tsx`) loads on the first opening; until then the
 * trigger renders the same closed markup (see `lazy-popup.ts`).
 */
export function AccessibilitySwitcher({
    variant = 'icon',
}: AccessibilitySwitcherProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const { module, preload } = useLazyModule(loadDialog, open);
    const label = t('accessibility.open');
    const barOverlap = useBottomBarOverlap();

    const renderTrigger = (props?: LazyPopupTriggerProps) => (
        <button
            type="button"
            aria-label={label}
            title={label}
            style={
                variant === 'floating' ? aboveBottomBar(barOverlap) : undefined
            }
            aria-haspopup="dialog"
            aria-expanded={open}
            className={triggerClasses[variant]}
            {...props}
            onClick={() => setOpen(true)}
        >
            <Accessibility
                className={
                    variant === 'floating' ? 'size-5' : 'h-4 w-4 shrink-0'
                }
                aria-hidden="true"
            />
        </button>
    );

    if (!module) {
        return renderTrigger(
            lazyPopupTriggerProps('dialog', {
                open: () => setOpen(true),
                preload,
            }),
        );
    }

    const AccessibilityDialog = module.default;

    return (
        <>
            {renderTrigger()}
            <AccessibilityDialog open={open} onOpenChange={setOpen} />
        </>
    );
}
