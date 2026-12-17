import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from '@/i18n';
import { Image } from './image';
import type { MarkdownMedia } from './markdown-media-image';

export type GalleryItem = {
    image: MarkdownMedia;
    alt: string;
};

export type GalleryProps = {
    items: readonly GalleryItem[];
    cover?: boolean;
    columns?: 2 | 3 | 4;
    className?: never;
    style?: never;
};

const columnMap = {
    2: 'grid-cols-2',
    3: 'grid-cols-2 sm:grid-cols-3',
    4: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4',
} as const;

const iconButton =
    'inline-flex size-11 items-center justify-center rounded-full bg-background/90 text-foreground transition-colors hover:bg-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-40';

/**
 * Grid of square thumbnails that open in a lightbox: a modal with focus
 * trap, Escape, arrow keys and previous/next controls, returning focus to
 * the thumbnail.
 */
export function Gallery({ items, columns = 3, cover = false }: GalleryProps) {
    const { t } = useTranslation();
    const opener = useRef<HTMLButtonElement | null>(null);
    const [index, setIndex] = useState<number | null>(null);
    const current = index === null ? undefined : items[index];

    const move = (step: number) =>
        setIndex((value) =>
            value === null
                ? value
                : Math.min(items.length - 1, Math.max(0, value + step)),
        );

    return (
        <>
            <ul
                className={
                    cover ? undefined : `grid gap-2 ${columnMap[columns]}`
                }
            >
                {items.map((item, position) => (
                    <li key={`${item.image.src}-${position}`}>
                        <button
                            type="button"
                            onClick={(event) => {
                                opener.current = event.currentTarget;
                                setIndex(position);
                            }}
                            aria-label={t('gallery.open', {
                                number: position + 1,
                                total: items.length,
                            })}
                            className="block w-full overflow-hidden rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            <Image
                                src={item.image.src}
                                srcset={item.image.srcset}
                                sources={item.image.sources}
                                width={item.image.width}
                                height={item.image.height}
                                alt={item.alt}
                                sizes={
                                    cover
                                        ? '(min-width: 80rem) 72rem, 100vw'
                                        : '(min-width: 48rem) 16rem, 50vw'
                                }
                                frame={cover ? 'wide' : 'square'}
                                priority={cover}
                            />
                        </button>
                    </li>
                ))}
            </ul>
            <DialogPrimitive.Root
                open={current !== undefined}
                onOpenChange={(open) => {
                    if (!open) {
                        setIndex(null);
                    }
                }}
            >
                <DialogPrimitive.Portal>
                    <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-overlay" />
                    <DialogPrimitive.Content
                        aria-describedby={undefined}
                        onCloseAutoFocus={(event) => {
                            event.preventDefault();
                            opener.current?.focus();
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'ArrowLeft') {
                                move(-1);
                            } else if (event.key === 'ArrowRight') {
                                move(1);
                            }
                        }}
                        className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-3 p-4 focus:outline-none"
                    >
                        <DialogPrimitive.Title className="sr-only">
                            {t('gallery.title', {
                                number: (index ?? 0) + 1,
                                total: items.length,
                            })}
                        </DialogPrimitive.Title>
                        {current && (
                            <div className="flex max-h-full max-w-full items-center justify-center overflow-hidden rounded-md">
                                <Image
                                    src={current.image.src}
                                    srcset={current.image.srcset}
                                    sources={current.image.sources}
                                    width={current.image.width}
                                    height={current.image.height}
                                    alt={current.alt}
                                    sizes="100vw"
                                />
                            </div>
                        )}
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                onClick={() => move(-1)}
                                disabled={index === 0}
                                aria-label={t('gallery.previous')}
                                className={iconButton}
                            >
                                <ChevronLeft
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </button>
                            <button
                                type="button"
                                onClick={() => move(1)}
                                disabled={index === items.length - 1}
                                aria-label={t('gallery.next')}
                                className={iconButton}
                            >
                                <ChevronRight
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </button>
                            <DialogPrimitive.Close
                                aria-label={t('gallery.close')}
                                className={iconButton}
                            >
                                <X aria-hidden="true" className="size-5" />
                            </DialogPrimitive.Close>
                        </div>
                    </DialogPrimitive.Content>
                </DialogPrimitive.Portal>
            </DialogPrimitive.Root>
        </>
    );
}
