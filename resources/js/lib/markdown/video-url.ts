export type VideoProvider = 'youtube' | 'vimeo';

export type VideoReference = { provider: VideoProvider; videoId: string };

const YOUTUBE_ID = /^[A-Za-z0-9_-]{11}$/;
const VIMEO_ID = /^\d{6,12}$/;

/**
 * Recognises a YouTube or Vimeo page address and returns the provider with
 * the validated video id; anything else (other hosts, other schemes, a
 * malformed id) is `null`. The embed address is always rebuilt from the id,
 * never taken from the written URL.
 */
export function parseVideoUrl(href: string): VideoReference | null {
    let url: URL;

    try {
        url = new URL(href);
    } catch {
        return null;
    }

    if (url.protocol !== 'https:' || url.username !== '' || url.port !== '') {
        return null;
    }

    const host = url.hostname.toLowerCase().replace(/^www\./, '');
    const segments = url.pathname.split('/').filter(Boolean);

    if (host === 'youtu.be' && segments.length === 1) {
        return youtube(segments[0]);
    }

    if (host === 'youtube.com' || host === 'm.youtube.com') {
        if (url.pathname === '/watch') {
            return youtube(url.searchParams.get('v'));
        }

        if (
            segments.length === 2 &&
            (segments[0] === 'embed' || segments[0] === 'shorts')
        ) {
            return youtube(segments[1]);
        }
    }

    if (host === 'vimeo.com' && segments.length === 1) {
        return VIMEO_ID.test(segments[0])
            ? { provider: 'vimeo', videoId: segments[0] }
            : null;
    }

    return null;
}

function youtube(id: string | null | undefined): VideoReference | null {
    return id && YOUTUBE_ID.test(id)
        ? { provider: 'youtube', videoId: id }
        : null;
}
