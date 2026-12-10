import { Link } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import type { LucideIcon } from 'lucide-react';
import { Bell, X } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { Button } from './button';
import { useReturnFocus } from './return-focus';
import { Skeleton } from './skeleton';

export type NotificationItem = {
    id: string;
    title: string;
    /** E.g. the article or form the event is about. */
    description?: string;
    /** Already formatted for the reader, e.g. "5 minutes ago". */
    time: string;
    dateTime: string;
    href: string;
    icon: LucideIcon;
    read: boolean;
};

export type NotificationCenterProps = {
    status: 'loading' | 'ready' | 'error';
    unread: number;
    items: NotificationItem[];
    labels: {
        title: string;
        /** Accessible name of the bell, including the unread count. */
        open: string;
        close: string;
        unread: string;
        empty: string;
        error: string;
        retry: string;
        markAllRead: string;
        deleteRead: string;
    };
    onOpen: () => void;
    onSelect: (id: string) => void;
    onMarkAllRead: () => void;
    onDeleteRead: () => void;
    className?: never;
    style?: never;
};

const focusRing =
    'focus-visible:ring-ring focus-visible:ring-2 focus-visible:outline-none';

/**
 * Bell of the admin topbar with the unread count; opens a side panel with
 * the latest events. Selecting one follows its link.
 */
export function NotificationCenter({
    status,
    unread,
    items,
    labels,
    onOpen,
    onSelect,
    onMarkAllRead,
    onDeleteRead,
}: NotificationCenterProps) {
    const [open, setOpen] = useState(false);
    const returnFocus = useReturnFocus();

    return (
        <DialogPrimitive.Root
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    onOpen();
                }
            }}
        >
            <DialogPrimitive.Trigger
                aria-label={labels.open}
                className={cn(
                    'relative grid size-(--admin-control-height) place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground max-md:size-11 pointer-coarse:size-11',
                    focusRing,
                )}
            >
                <Bell className="size-4" aria-hidden="true" />
                {unread > 0 && (
                    <span
                        aria-hidden="true"
                        className="absolute -top-0.5 -right-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-primary px-1 text-xs leading-none font-medium text-primary-foreground tabular-nums"
                    >
                        {unread > 9 ? '9+' : unread}
                    </span>
                )}
            </DialogPrimitive.Trigger>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-in data-[state=open]:fade-in-0 motion-reduce:animate-none" />
                <DialogPrimitive.Content
                    onOpenAutoFocus={returnFocus.onOpenAutoFocus}
                    onCloseAutoFocus={returnFocus.onCloseAutoFocus}
                    aria-describedby={undefined}
                    className="fixed inset-y-0 right-0 z-50 flex w-96 max-w-full flex-col border-l border-border bg-card text-card-foreground shadow-(--admin-shadow-overlay) data-[state=open]:animate-in data-[state=open]:slide-in-from-right motion-reduce:animate-none"
                >
                    <div className="flex items-center gap-2 border-b border-border py-2 pr-2 pl-4">
                        <DialogPrimitive.Title className="text-base font-semibold">
                            {labels.title}
                        </DialogPrimitive.Title>
                        <DialogPrimitive.Close
                            aria-label={labels.close}
                            className={cn(
                                'ml-auto grid size-11 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground',
                                focusRing,
                            )}
                        >
                            <X className="size-4" aria-hidden="true" />
                        </DialogPrimitive.Close>
                    </div>

                    {items.length > 0 && (
                        <div className="flex flex-wrap gap-2 border-b border-border px-4 py-2">
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={unread === 0}
                                onClick={onMarkAllRead}
                            >
                                {labels.markAllRead}
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={items.every((item) => !item.read)}
                                onClick={onDeleteRead}
                            >
                                {labels.deleteRead}
                            </Button>
                        </div>
                    )}

                    <div className="min-h-0 flex-1 overflow-y-auto">
                        {status === 'loading' && items.length === 0 ? (
                            <div className="flex flex-col gap-3 p-4">
                                <Skeleton />
                                <Skeleton />
                                <Skeleton />
                            </div>
                        ) : status === 'error' && items.length === 0 ? (
                            <div
                                role="status"
                                className="flex flex-col items-start gap-3 p-4 text-sm"
                            >
                                <p>{labels.error}</p>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={onOpen}
                                >
                                    {labels.retry}
                                </Button>
                            </div>
                        ) : items.length === 0 ? (
                            <p className="p-4 text-sm text-muted-foreground">
                                {labels.empty}
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {items.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={item.href}
                                            onClick={() => {
                                                onSelect(item.id);
                                                setOpen(false);
                                            }}
                                            className={cn(
                                                'flex gap-3 px-4 py-3 text-sm hover:bg-accent focus-visible:ring-inset',
                                                !item.read && 'bg-muted',
                                                focusRing,
                                            )}
                                        >
                                            <item.icon
                                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span
                                                    className={cn(
                                                        'block',
                                                        !item.read &&
                                                            'font-medium',
                                                    )}
                                                >
                                                    {item.title}
                                                </span>
                                                {item.description && (
                                                    <span className="block truncate text-muted-foreground">
                                                        {item.description}
                                                    </span>
                                                )}
                                                <time
                                                    dateTime={item.dateTime}
                                                    className="block text-xs text-muted-foreground"
                                                >
                                                    {item.time}
                                                </time>
                                            </span>
                                            {!item.read && (
                                                <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary">
                                                    <span className="sr-only">
                                                        {labels.unread}
                                                    </span>
                                                </span>
                                            )}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
