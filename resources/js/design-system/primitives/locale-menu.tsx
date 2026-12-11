import type { ReactElement } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useFocusFirstMenuItemOnce } from './lazy-popup';

export type LocaleMenuOption = {
    code: string;
    native: string;
    href: string;
    isCurrent: boolean;
};

export type LocaleMenuProps = {
    trigger: ReactElement;
    align: 'start' | 'end';
    options: LocaleMenuOption[];
    open: boolean;
    openedWithKeyboard: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * Radix dropdown of LocaleSwitcher, loaded on the first opening (see
 * `lazy-popup.ts`), so public pages do not ship the menu with their first
 * render.
 */
export default function LocaleMenu({
    trigger,
    align,
    options,
    open,
    openedWithKeyboard,
    onOpenChange,
}: LocaleMenuProps) {
    const focusFirstItemOnce = useFocusFirstMenuItemOnce(openedWithKeyboard);

    return (
        <DropdownMenu open={open} onOpenChange={onOpenChange}>
            <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>
            <DropdownMenuContent align={align} onFocus={focusFirstItemOnce}>
                {options.map((option) => (
                    <DropdownMenuItem key={option.code} asChild>
                        <a
                            href={option.href}
                            // A new document brings the other language's `lang` and messages.
                            data-full-reload
                            className="flex w-full items-center justify-between px-2.5 py-1.5 text-sm"
                        >
                            <span>
                                <span className="mr-2 font-medium text-muted-foreground">
                                    {option.code.toUpperCase()}
                                </span>
                                {option.native}
                            </span>
                            {option.isCurrent && (
                                <span className="ml-2 font-semibold text-primary">
                                    ✓
                                </span>
                            )}
                        </a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
