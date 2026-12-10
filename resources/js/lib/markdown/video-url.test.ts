import { describe, expect, it } from 'vite-plus/test';
import { parseVideoUrl } from './video-url';

describe('parseVideoUrl', () => {
    it.each([
        [
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtube',
            'dQw4w9WgXcQ',
        ],
        ['https://youtu.be/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
        ['https://youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
        ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
        ['https://vimeo.com/123456789', 'vimeo', '123456789'],
    ])('accepts %s', (href, provider, videoId) => {
        expect(parseVideoUrl(href)).toEqual({ provider, videoId });
    });

    it.each([
        'http://youtu.be/dQw4w9WgXcQ',
        'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ',
        'https://evil.example/https://youtu.be/dQw4w9WgXcQ',
        'https://user@youtu.be/dQw4w9WgXcQ',
        'https://youtu.be/short',
        'https://www.youtube.com/watch?v="><script>',
        'https://vimeo.com/channels/staffpicks',
        'javascript:alert(1)',
        'not a url',
    ])('rejects %s', (href) => {
        expect(parseVideoUrl(href)).toBeNull();
    });
});
