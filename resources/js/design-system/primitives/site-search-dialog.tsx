import { router } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import {
    Briefcase,
    FileText,
    FolderOpen,
    Newspaper,
    Search,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { useTranslation } from '@/i18n';
import { cn } from '@/lib/utils';
import { useReturnFocus } from './return-focus';

export type SiteSearchDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Address of the results page; `?q=` is appended. */
    searchUrl: string;
    /** Address of the JSON suggestions; `?q=` is appended. */
    suggestionsUrl: string;
    className?: never;
    style?: never;
};

type Option = {
    id: string;
    url: string;
    title: string;
    group: string;
    excerpt: string | null;
    icon: LucideIcon;
};

type RemoteState = {
    query: string;
    status: 'loading' | 'done' | 'error';
    results: App.Data.Search.PublicSearchResultData[];
};

const MIN_LENGTH = 2;
const DELAY_MS = 200;

const typeIcons: Record<
    App.Data.Search.PublicSearchResultData['type'],
    LucideIcon
> = {
    page: FileText,
    article: Newspaper,
    project: FolderOpen,
    service: Briefcase,
};

function withQuery(url: string, query: string): string {
    return `${url}?q=${encodeURIComponent(query)}`;
}

/**
 * Dialog of the as-you-type site search (see `SiteSearch`): a modal dialog with a combobox
 * input. Suggestions arrive from the server 200 ms after the last keystroke
 * (outdated requests are aborted); the last option opens the full results
 * page, which is also where Enter leads when nothing is highlighted. Opened
 * opened from the header; the dialog traps focus, Escape closes it and focus
 * returns to the opener.
 */
export function SiteSearchDialog({
    open,
    onOpenChange,
    searchUrl,
    suggestionsUrl,
}: SiteSearchDialogProps) {
    const { t } = useTranslation();
    const returnFocus = useReturnFocus();
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const [remote, setRemote] = useState<RemoteState | null>(null);
    const listId = useId();
    const optionId = (index: number) => `${listId}-option-${index}`;

    const trimmed = query.trim();
    const searches = trimmed.length >= MIN_LENGTH;

    useEffect(() => {
        if (!searches) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setRemote({ query: trimmed, status: 'loading', results: [] });

            fetch(withQuery(suggestionsUrl, trimmed), {
                signal: controller.signal,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.json() as Promise<App.Data.Search.PublicSearchSuggestionsData>;
                })
                .then((data) =>
                    setRemote({
                        query: trimmed,
                        status: 'done',
                        results: data.results,
                    }),
                )
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setRemote({
                            query: trimmed,
                            status: 'error',
                            results: [],
                        });
                    }
                });
        }, DELAY_MS);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [searches, suggestionsUrl, trimmed]);

    const current = searches && remote?.query === trimmed ? remote : null;
    const isLoading =
        searches && (current === null || current.status === 'loading');

    const options = useMemo<Option[]>(() => {
        const found: Option[] = (current?.results ?? []).map(
            (result, index) => ({
                id: `${result.type}-${index}`,
                url: result.url,
                title: result.title,
                group: t(`search.groups.${result.type}`),
                excerpt: result.excerpt,
                icon: typeIcons[result.type],
            }),
        );

        if (searches) {
            found.push({
                id: 'all',
                url: withQuery(searchUrl, trimmed),
                title: t('search.showAll', { query: trimmed }),
                group: '',
                excerpt: null,
                icon: Search,
            });
        }

        return found;
    }, [current, searches, searchUrl, trimmed, t]);

    const safeActiveIndex = Math.min(
        activeIndex,
        Math.max(options.length - 1, 0),
    );

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            setQuery('');
            setActiveIndex(0);
            setRemote(null);
        }

        onOpenChange(nextOpen);
    };

    const go = (url: string) => {
        onOpenChange(false);
        router.visit(url);
    };

    const moveActive = (index: number) => {
        setActiveIndex(index);
        document
            .getElementById(optionId(index))
            ?.scrollIntoView?.({ block: 'nearest' });
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        const lastIndex = options.length - 1;

        switch (event.key) {
            case 'ArrowDown':
                if (lastIndex >= 0) {
                    event.preventDefault();
                    moveActive(Math.min(safeActiveIndex + 1, lastIndex));
                }
                break;
            case 'ArrowUp':
                if (lastIndex >= 0) {
                    event.preventDefault();
                    moveActive(Math.max(safeActiveIndex - 1, 0));
                }
                break;
            case 'Enter':
                event.preventDefault();

                if (lastIndex >= 0) {
                    go(options[safeActiveIndex].url);
                } else if (trimmed !== '') {
                    go(withQuery(searchUrl, trimmed));
                }
                break;
        }
    };

    const status = !searches
        ? ''
        : current?.status === 'error'
          ? t('search.error')
          : isLoading
            ? t('search.loading')
            : current !== null && current.results.length === 0
              ? t('search.empty', { query: trimmed })
              : t('search.count', { count: current?.results.length ?? 0 });

    return (
        <DialogPrimitive.Root open={open} onOpenChange={handleOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-in data-[state=open]:fade-in-0 motion-reduce:animate-none" />
                <DialogPrimitive.Content
                    onOpenAutoFocus={returnFocus.onOpenAutoFocus}
                    onCloseAutoFocus={returnFocus.onCloseAutoFocus}
                    aria-describedby={undefined}
                    className="fixed top-3 left-1/2 z-50 w-[min(640px,calc(100%-24px))] -translate-x-1/2 overflow-hidden rounded-lg border border-border bg-popover text-popover-foreground shadow-lg data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 motion-reduce:animate-none md:top-24"
                >
                    <DialogPrimitive.Title className="sr-only">
                        {t('search.title')}
                    </DialogPrimitive.Title>
                    <div className="flex items-center gap-3 border-b border-border px-4">
                        <Search
                            className="size-5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            type="text"
                            role="combobox"
                            aria-expanded={options.length > 0}
                            aria-controls={listId}
                            aria-autocomplete="list"
                            aria-label={t('search.title')}
                            aria-activedescendant={
                                options.length > 0
                                    ? optionId(safeActiveIndex)
                                    : undefined
                            }
                            autoComplete="off"
                            spellCheck={false}
                            placeholder={t('search.placeholder')}
                            value={query}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setActiveIndex(0);
                            }}
                            onKeyDown={handleKeyDown}
                            className="h-14 min-w-0 flex-1 bg-transparent text-base text-foreground outline-none placeholder:text-text-subtle"
                        />
                        <DialogPrimitive.Close
                            aria-label={t('search.close')}
                            className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-md text-sm text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            Esc
                        </DialogPrimitive.Close>
                    </div>

                    <div
                        id={listId}
                        role="listbox"
                        aria-label={t('search.results')}
                        className="max-h-[60vh] overflow-y-auto p-2"
                    >
                        {options.length === 0 ? (
                            <p className="p-6 text-center text-sm text-muted-foreground">
                                {trimmed === ''
                                    ? t('search.prompt')
                                    : trimmed.length < MIN_LENGTH
                                      ? t('search.tooShort')
                                      : ''}
                            </p>
                        ) : (
                            options.map((option, index) => {
                                const isActive = index === safeActiveIndex;
                                const OptionIcon = option.icon;
                                const showGroup =
                                    option.group !== '' &&
                                    (index === 0 ||
                                        options[index - 1].group !==
                                            option.group);

                                return (
                                    <div key={option.id} role="presentation">
                                        {showGroup && (
                                            <div
                                                role="presentation"
                                                className="px-2 pt-2 pb-1 text-xs font-medium text-text-subtle"
                                            >
                                                {option.group}
                                            </div>
                                        )}
                                        <div
                                            id={optionId(index)}
                                            role="option"
                                            aria-selected={isActive}
                                            onMouseMove={() => {
                                                if (!isActive) {
                                                    setActiveIndex(index);
                                                }
                                            }}
                                            onClick={() => go(option.url)}
                                            className={cn(
                                                'flex min-h-11 cursor-pointer items-start gap-3 rounded-md px-3 py-2',
                                                isActive &&
                                                    'bg-accent shadow-[inset_2px_0_0_var(--primary)]',
                                            )}
                                        >
                                            <OptionIcon
                                                className={cn(
                                                    'mt-0.5 size-4 shrink-0',
                                                    isActive
                                                        ? 'text-brand-text'
                                                        : 'text-muted-foreground',
                                                )}
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0">
                                                <span className="block truncate text-sm font-medium">
                                                    {option.title}
                                                </span>
                                                {option.excerpt && (
                                                    <span className="line-clamp-2 block text-xs text-muted-foreground">
                                                        {option.excerpt}
                                                    </span>
                                                )}
                                            </span>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>

                    <p
                        role="status"
                        className={cn(
                            'px-4 pb-3 text-xs',
                            current?.status === 'error'
                                ? 'text-status-danger'
                                : 'sr-only',
                        )}
                    >
                        {status}
                    </p>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
