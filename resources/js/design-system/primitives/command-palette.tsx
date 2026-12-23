import type { InertiaLinkProps } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import type { LucideIcon } from 'lucide-react';
import { Search } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { useTranslation } from '@/i18n';
import { foldText } from '@/lib/fold-text';
import { cn, toUrl } from '@/lib/utils';
import { useReturnFocus } from './return-focus';

export type CommandPaletteItem = {
    id: string;
    label: string;
    /** Visible group heading, e.g. "Navigation"; a query does not match it. */
    group: string;
    /** Null for a record the user may see but not open. */
    href: NonNullable<InertiaLinkProps['href']> | null;
    icon: LucideIcon;
    /**
     * Secondary line, e.g. the parent of a sub-entry or the e-mail of a found
     * record; matched by the query like the label.
     */
    description?: string | null;
    /**
     * Index-only entry (e.g. a sub-section of a screen): hidden until the user
     * types a query, then matched like any other item.
     */
    searchOnly?: boolean;
    /** Extra words the query is matched against, besides label and description. */
    keywords?: string[];
};

export type CommandPaletteSearch = {
    /**
     * Loads records for the trimmed query (at least `minLength` characters),
     * 200 ms after the last keystroke. The signal aborts outdated requests.
     */
    load: (query: string, signal: AbortSignal) => Promise<CommandPaletteItem[]>;
    /** Shortest query sent to `load`; default 2. */
    minLength?: number;
    labels: {
        /** Announced while records load. */
        loading: string;
        /** Shown when loading failed; local items stay usable. */
        error: string;
    };
};

export type CommandPaletteProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    items: CommandPaletteItem[];
    /** Optional record search shown after the matching local items. */
    search?: CommandPaletteSearch;
    className?: never;
    style?: never;
};

type RemoteState = {
    query: string;
    status: 'loading' | 'done' | 'error';
    items: CommandPaletteItem[];
};

const SEARCH_DELAY_MS = 200;

function Kbd({ children }: { children: string }) {
    return (
        <kbd className="inline-grid h-[18px] min-w-[18px] place-items-center rounded-[4px] border border-b-2 border-border bg-card px-1 font-mono text-[10.5px] text-muted-foreground">
            {children}
        </kbd>
    );
}

/** Label matches first: at its start, then anywhere in it, then the rest. */
function rankOf(label: string, query: string): number {
    if (label.startsWith(query)) {
        return 0;
    }

    return label.includes(query) ? 1 : 2;
}

/**
 * Local entries matching every word of the query, best first; equal ranks keep
 * the given order. Entries of one group stay together under one heading.
 */
function searchItems(
    items: CommandPaletteItem[],
    query: string,
): CommandPaletteItem[] {
    const words = foldText(query).split(/\s+/);
    const phrase = words.join(' ');

    const ranked = items
        .flatMap((item) => {
            const label = foldText(item.label);
            const text = foldText(
                [
                    item.label,
                    item.description ?? '',
                    ...(item.keywords ?? []),
                ].join(' '),
            );

            return words.every((word) => text.includes(word))
                ? [{ item, rank: rankOf(label, phrase) }]
                : [];
        })
        .sort((first, second) => first.rank - second.rank);

    const groups = new Map<string, CommandPaletteItem[]>();

    for (const { item } of ranked) {
        groups.set(item.group, [...(groups.get(item.group) ?? []), item]);
    }

    return [...groups.values()].flat();
}

/**
 * Keyboard-first jump list for the admin panel (⌘K / Ctrl+K). A modal Radix
 * dialog: focus is trapped, Escape closes it and focus returns to the opener.
 * The input is a combobox driving the listbox via aria-activedescendant.
 * With `search`, records found by the backend follow the local items.
 */
export function CommandPalette({
    open,
    onOpenChange,
    items,
    search,
}: CommandPaletteProps) {
    const returnFocus = useReturnFocus();
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const listId = useId();
    const optionId = (index: number) => `${listId}-option-${index}`;

    const trimmedQuery = query.trim();
    const [remote, setRemote] = useState<RemoteState | null>(null);
    const minLength = search?.minLength ?? 2;
    const searches = search !== undefined && trimmedQuery.length >= minLength;
    const load = search?.load;

    useEffect(() => {
        if (!searches || load === undefined) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setRemote({ query: trimmedQuery, status: 'loading', items: [] });
            load(trimmedQuery, controller.signal).then(
                (found) =>
                    setRemote({
                        query: trimmedQuery,
                        status: 'done',
                        items: found,
                    }),
                () => {
                    if (!controller.signal.aborted) {
                        setRemote({
                            query: trimmedQuery,
                            status: 'error',
                            items: [],
                        });
                    }
                },
            );
        }, SEARCH_DELAY_MS);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [searches, load, trimmedQuery]);

    const current = searches && remote?.query === trimmedQuery ? remote : null;
    const isLoading =
        searches && (current === null || current.status === 'loading');
    const visibleItems = useMemo(
        () => [
            ...(trimmedQuery === ''
                ? items.filter((item) => item.searchOnly !== true)
                : searchItems(items, trimmedQuery)),
            ...(current?.items ?? []),
        ],
        [items, trimmedQuery, current],
    );
    const safeActiveIndex = Math.min(
        activeIndex,
        Math.max(visibleItems.length - 1, 0),
    );

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            setQuery('');
            setActiveIndex(0);
        }

        onOpenChange(nextOpen);
    };

    const runItem = (item: CommandPaletteItem | undefined) => {
        if (!item || item.href === null) {
            return;
        }

        onOpenChange(false);
        router.visit(toUrl(item.href));
    };

    const moveActive = (index: number) => {
        setActiveIndex(index);
        document
            .getElementById(optionId(index))
            ?.scrollIntoView?.({ block: 'nearest' });
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        const lastIndex = visibleItems.length - 1;

        if (lastIndex < 0) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                moveActive(Math.min(safeActiveIndex + 1, lastIndex));
                break;
            case 'ArrowUp':
                event.preventDefault();
                moveActive(Math.max(safeActiveIndex - 1, 0));
                break;
            case 'Home':
                event.preventDefault();
                moveActive(0);
                break;
            case 'End':
                event.preventDefault();
                moveActive(lastIndex);
                break;
            case 'Enter':
                event.preventDefault();
                runItem(visibleItems[safeActiveIndex]);
                break;
        }
    };

    return (
        <DialogPrimitive.Root open={open} onOpenChange={handleOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-in data-[state=open]:fade-in-0 motion-reduce:animate-none" />
                <DialogPrimitive.Content
                    onOpenAutoFocus={returnFocus.onOpenAutoFocus}
                    onCloseAutoFocus={returnFocus.onCloseAutoFocus}
                    aria-describedby={undefined}
                    className="fixed top-3 left-1/2 z-50 w-[min(600px,calc(100%-24px))] -translate-x-1/2 overflow-hidden rounded-[calc(var(--radius)+4px)] border border-border bg-popover text-popover-foreground shadow-(--admin-shadow-overlay) data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 motion-reduce:animate-none md:top-[88px]"
                >
                    <DialogPrimitive.Title className="sr-only">
                        {t('admin.command.title')}
                    </DialogPrimitive.Title>
                    <div className="flex items-center gap-2.5 border-b border-border px-3.5">
                        <Search
                            className="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            type="text"
                            role="combobox"
                            aria-expanded="true"
                            aria-controls={listId}
                            aria-autocomplete="list"
                            aria-label={t('admin.command.title')}
                            aria-activedescendant={
                                visibleItems.length > 0
                                    ? optionId(safeActiveIndex)
                                    : undefined
                            }
                            autoComplete="off"
                            spellCheck={false}
                            placeholder={t('admin.command.placeholder')}
                            value={query}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setActiveIndex(0);
                            }}
                            onKeyDown={handleKeyDown}
                            className="h-12 min-w-0 flex-1 bg-transparent text-(length:--admin-text-md) text-foreground outline-none placeholder:text-text-subtle"
                        />
                        <span className="max-md:hidden">
                            <Kbd>Esc</Kbd>
                        </span>
                    </div>

                    <div
                        id={listId}
                        role="listbox"
                        aria-label={t('admin.command.results')}
                        className="max-h-[340px] overflow-y-auto p-1.5"
                    >
                        {visibleItems.length === 0 ? (
                            <p className="p-6 text-center text-muted-foreground">
                                {isLoading && search
                                    ? search.labels.loading
                                    : t('admin.command.empty', {
                                          query: trimmedQuery,
                                      })}
                            </p>
                        ) : (
                            visibleItems.map((item, index) => {
                                const isFirstInGroup =
                                    index === 0 ||
                                    visibleItems[index - 1].group !==
                                        item.group;
                                const isActive = index === safeActiveIndex;
                                const ItemIcon = item.icon;

                                return (
                                    <div key={item.id} role="presentation">
                                        {isFirstInGroup && (
                                            <div
                                                role="presentation"
                                                className="px-2 pt-2 pb-1 text-xs font-medium text-text-subtle"
                                            >
                                                {item.group}
                                            </div>
                                        )}
                                        <div
                                            id={optionId(index)}
                                            role="option"
                                            aria-selected={isActive}
                                            aria-disabled={
                                                item.href === null || undefined
                                            }
                                            onMouseMove={() => {
                                                if (!isActive) {
                                                    setActiveIndex(index);
                                                }
                                            }}
                                            onClick={() => runItem(item)}
                                            className={cn(
                                                'flex h-[38px] items-center gap-2.5 rounded-[5px] px-2 max-md:h-11 pointer-coarse:h-11',
                                                item.href === null
                                                    ? 'cursor-default'
                                                    : 'cursor-pointer',
                                                isActive &&
                                                    'bg-accent shadow-[inset_2px_0_0_var(--primary)]',
                                            )}
                                        >
                                            <ItemIcon
                                                className={cn(
                                                    'size-4 shrink-0',
                                                    isActive
                                                        ? 'text-brand-text'
                                                        : 'text-muted-foreground',
                                                )}
                                                aria-hidden="true"
                                            />
                                            <span className="truncate">
                                                {item.label}
                                            </span>
                                            {item.description && (
                                                <span className="ml-auto truncate text-xs text-muted-foreground">
                                                    {item.description}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>

                    {search && (
                        <p
                            role="status"
                            className={cn(
                                'px-3.5 pb-2 text-xs',
                                current?.status === 'error'
                                    ? 'text-status-danger'
                                    : 'sr-only',
                            )}
                        >
                            {current?.status === 'error'
                                ? search.labels.error
                                : isLoading && visibleItems.length > 0
                                  ? search.labels.loading
                                  : ''}
                        </p>
                    )}

                    <div className="flex items-center gap-3.5 border-t border-border bg-surface-subtle px-3.5 py-2 text-xs text-muted-foreground max-md:hidden">
                        <span className="inline-flex items-center gap-1">
                            <Kbd>↑</Kbd>
                            <Kbd>↓</Kbd>
                            {t('admin.command.hintSelect')}
                        </span>
                        <span className="inline-flex items-center gap-1">
                            <Kbd>↵</Kbd>
                            {t('admin.command.hintOpen')}
                        </span>
                        <span className="inline-flex items-center gap-1">
                            <Kbd>Esc</Kbd>
                            {t('admin.command.hintClose')}
                        </span>
                    </div>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
