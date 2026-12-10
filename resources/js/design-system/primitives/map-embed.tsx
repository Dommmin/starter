import { MapPin } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from '@/i18n';
import { Link } from './link';

export type MapEmbedProps = {
    /** Latitude in degrees, -90 to 90. */
    latitude: number;
    /** Longitude in degrees, -180 to 180. */
    longitude: number;
    /** Name of the place; used as the title of the frame. */
    label: string;
    className?: never;
    style?: never;
};

/** Half the width and height of the visible area, in degrees (about 600 m). */
const SPAN = 0.006;

/**
 * An OpenStreetMap map loaded only after the visitor asks for it, so the
 * provider gets no request and sets no cookies before that. The frame
 * address is built from the coordinates, and a direct link to the map works
 * without loading the frame. Renders nothing for coordinates out of range.
 */
export function MapEmbed({ latitude, longitude, label }: MapEmbedProps) {
    const { t } = useTranslation();
    const [isLoaded, setIsLoaded] = useState(false);

    if (
        !Number.isFinite(latitude) ||
        !Number.isFinite(longitude) ||
        Math.abs(latitude) > 90 ||
        Math.abs(longitude) > 180
    ) {
        return null;
    }

    const bbox = [
        longitude - SPAN * 2,
        latitude - SPAN,
        longitude + SPAN * 2,
        latitude + SPAN,
    ]
        .map((value) => value.toFixed(6))
        .join(',');
    const frameUrl = `https://www.openstreetmap.org/export/embed.html?bbox=${bbox}&layer=mapnik&marker=${latitude},${longitude}`;
    const linkUrl = `https://www.openstreetmap.org/?mlat=${latitude}&mlon=${longitude}#map=17/${latitude}/${longitude}`;

    return (
        <figure className="flex flex-col gap-2">
            {isLoaded ? (
                <iframe
                    src={frameUrl}
                    title={label}
                    className="aspect-4/3 w-full rounded-lg border border-border-subtle bg-background"
                    referrerPolicy="strict-origin-when-cross-origin"
                />
            ) : (
                <button
                    type="button"
                    onClick={() => setIsLoaded(true)}
                    className="flex aspect-4/3 w-full flex-col items-center justify-center gap-2 rounded-lg border border-border-subtle bg-surface-subtle p-4 text-center transition-colors hover:bg-surface-raised focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <MapPin
                        aria-hidden="true"
                        className="size-8 text-primary"
                    />
                    <span className="text-sm font-medium text-foreground">
                        {t('map.load')}
                    </span>
                    <span className="max-w-prose text-xs text-muted-foreground">
                        {t('map.notice')}
                    </span>
                </button>
            )}
            <figcaption className="text-sm">
                <Link href={linkUrl} tone="muted" external>
                    {t('map.openDirectly')}
                </Link>
            </figcaption>
        </figure>
    );
}
