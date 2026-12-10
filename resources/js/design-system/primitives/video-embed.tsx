import { Play } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from '@/i18n';
import type { VideoProvider } from '@/lib/markdown/video-url';
import { Link } from './link';

export type VideoEmbedProps = {
    provider: VideoProvider;
    /** Video id already validated by `parseVideoUrl`. */
    videoId: string;
    /** Accessible title of the frame; defaults to the generic translated one. */
    title?: string;
    className?: never;
    style?: never;
};

const providers: Record<
    VideoProvider,
    {
        name: string;
        watch: (id: string) => string;
        embed: (id: string) => string;
    }
> = {
    youtube: {
        name: 'YouTube',
        watch: (id) => `https://www.youtube.com/watch?v=${id}`,
        embed: (id) =>
            `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0`,
    },
    vimeo: {
        name: 'Vimeo',
        watch: (id) => `https://vimeo.com/${id}`,
        embed: (id) => `https://player.vimeo.com/video/${id}?autoplay=1&dnt=1`,
    },
};

/**
 * A YouTube or Vimeo video loaded only after the visitor asks for it, so the
 * provider gets no request and sets no cookies before that. The frame
 * address is built from the id (privacy-enhanced hosts), and a direct link
 * works without loading the frame.
 */
export function VideoEmbed({
    provider,
    videoId,
    title: givenTitle,
}: VideoEmbedProps) {
    const { t } = useTranslation();
    const title = givenTitle ?? t('video.title');
    const [isLoaded, setIsLoaded] = useState(false);
    const config = providers[provider];

    return (
        <figure className="flex flex-col gap-2">
            {isLoaded ? (
                <iframe
                    src={config.embed(videoId)}
                    title={title}
                    className="aspect-video w-full rounded-lg border border-border-subtle bg-background"
                    allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                    allowFullScreen
                    referrerPolicy="strict-origin-when-cross-origin"
                />
            ) : (
                <button
                    type="button"
                    onClick={() => setIsLoaded(true)}
                    aria-label={t('video.load', { provider: config.name })}
                    className="flex aspect-video w-full flex-col items-center justify-center gap-3 rounded-lg border border-border-subtle bg-surface-subtle p-6 text-center transition-colors hover:bg-surface-raised focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <Play aria-hidden="true" className="size-10 text-primary" />
                    <span className="text-sm font-medium text-foreground">
                        {title}
                    </span>
                    <span className="max-w-prose text-xs text-muted-foreground">
                        {t('video.notice', { provider: config.name })}
                    </span>
                </button>
            )}
            <figcaption className="text-sm">
                <Link href={config.watch(videoId)} tone="muted" external>
                    {t('video.openDirectly', { provider: config.name })}
                </Link>
            </figcaption>
        </figure>
    );
}
