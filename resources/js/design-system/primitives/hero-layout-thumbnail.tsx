import { SlidersHorizontal } from 'lucide-react';
import { cn } from '@/lib/utils';

/** A decorative diagram of the content and media positions. */
export function HeroLayoutThumbnail({
    layout,
}: {
    layout?: App.Enums.HeroVariant;
}) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'relative isolate grid h-14 overflow-hidden rounded-sm border border-border-subtle bg-surface-subtle p-2 text-muted-foreground',
                layout === 'overlay'
                    ? 'items-end bg-surface-emphasis text-surface-emphasis-foreground'
                    : 'items-center',
                !layout || layout === 'text'
                    ? 'justify-items-center'
                    : 'grid-cols-2 gap-2',
            )}
        >
            {layout ? (
                <span
                    className={cn(
                        'grid w-full max-w-16 gap-1',
                        layout === 'image-left' && 'order-2',
                    )}
                >
                    <span className="h-1 w-3/4 rounded-full bg-current" />
                    <span className="h-0.5 rounded-full bg-current opacity-65" />
                    <span className="h-0.5 w-4/5 rounded-full bg-current opacity-45" />
                </span>
            ) : (
                <SlidersHorizontal className="size-4" />
            )}
            {layout && layout !== 'text' && (
                <span
                    className={cn(
                        'h-full bg-current opacity-25',
                        layout === 'overlay' && 'absolute inset-0 -z-10',
                        layout === 'portrait' &&
                            'mx-auto aspect-[4/5] rounded-t-full',
                    )}
                />
            )}
        </span>
    );
}
