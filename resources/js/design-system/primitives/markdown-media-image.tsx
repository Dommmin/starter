import { Image } from './image';

/**
 * One DAM image as the server sends it (`App\Data\Media\MediaImageData`):
 * the current variants, so a swapped file needs no content change.
 */
export type MarkdownMedia = {
    src: string;
    srcset: string;
    sources: { type: string; srcset: string }[];
    width: number;
    height: number;
};

export type MarkdownMediaImageProps = {
    /** Id from `![alt](media:<id>)`, as text. */
    mediaId?: string;
    alt?: string;
    /** Images of the rendered body, keyed by asset id. */
    media: Record<string, MarkdownMedia>;
    className?: never;
    style?: never;
};

/**
 * Renders `![alt](media:<id>)` as a responsive `<picture>` built from the
 * map the server sent. An id that is missing from the map (asset deleted or
 * no longer a clean image) renders nothing, never an empty tag.
 */
export function MarkdownMediaImage({
    mediaId,
    alt = '',
    media,
}: MarkdownMediaImageProps) {
    const image = mediaId === undefined ? undefined : media[mediaId];

    if (!image) {
        return null;
    }

    return (
        <Image
            src={image.src}
            srcset={image.srcset}
            sources={image.sources}
            width={image.width}
            height={image.height}
            alt={alt}
            sizes="(min-width: 48rem) 48rem, 100vw"
        />
    );
}
