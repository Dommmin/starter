import { Editor, type JSONContent } from '@tiptap/core';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { isAllowedButtonHref } from '@/design-system/primitives/rich-text-document';
import { compactDocument } from './compact-document';
import { createRichTextExtensions } from './extensions';

let editor: Editor | null = null;

function createEditor(content: object = { type: 'doc', content: [] }) {
    editor = new Editor({
        extensions: createRichTextExtensions(() => ''),
        content,
    });

    return editor;
}

const paragraph = (text: string) => ({
    type: 'paragraph',
    content: [{ type: 'text', text }],
});

afterEach(() => editor?.destroy());

describe('rich text blocks', () => {
    it('keeps a stored document with every block unchanged', () => {
        const document = {
            type: 'doc',
            content: [
                {
                    type: 'callout',
                    attrs: { tone: 'warning' },
                    content: [paragraph('Careful')],
                },
                {
                    type: 'gallery',
                    content: [
                        { type: 'image', attrs: { mediaId: 1, alt: 'a' } },
                        { type: 'image', attrs: { mediaId: 2, alt: 'b' } },
                    ],
                },
                {
                    type: 'image',
                    attrs: { mediaId: 3, alt: 'c', caption: 'Office' },
                },
                {
                    type: 'ctaButton',
                    attrs: { href: '/contact', label: 'Write' },
                },
                {
                    type: 'video',
                    attrs: { provider: 'youtube', videoId: 'dQw4w9WgXcQ' },
                },
                paragraph('End'),
            ],
        };

        expect(compactDocument(createEditor(document).getJSON())).toEqual(
            document,
        );
    });

    it('wraps text in a callout, changes its tone and unwraps it', () => {
        const current = createEditor({
            type: 'doc',
            content: [paragraph('Note')],
        });
        current.commands.setTextSelection(2);

        current.commands.toggleCallout('info');
        expect(current.getJSON().content?.[0]).toMatchObject({
            type: 'callout',
            attrs: { tone: 'info' },
        });

        current.commands.toggleCallout('warning');
        expect(current.getJSON().content?.[0]?.attrs).toEqual({
            tone: 'warning',
        });

        current.commands.toggleCallout('warning');
        expect(current.getJSON().content?.[0]?.type).toBe('paragraph');
    });

    it('starts a gallery and appends the next image to it', () => {
        const current = createEditor();

        current.commands.addGalleryImage({ mediaId: 1, alt: 'a' });
        current.commands.addGalleryImage({ mediaId: 2, alt: 'b' });

        const galleries = (
            (current.getJSON() as JSONContent).content ?? []
        ).filter((node) => node.type === 'gallery');
        expect(galleries).toHaveLength(1);
        expect(
            galleries[0].content?.map((node) => node.attrs?.mediaId),
        ).toEqual([1, 2]);
    });

    it('keeps the previous block when the next one is inserted', () => {
        const current = createEditor();

        current.commands.insertBlock({
            type: 'ctaButton',
            attrs: { href: '/contact', label: 'Write' },
        });
        current.commands.insertBlock({
            type: 'video',
            attrs: { provider: 'youtube', videoId: 'dQw4w9WgXcQ' },
        });
        current.commands.insertBlock({
            type: 'image',
            attrs: { mediaId: 1, alt: 'a' },
        });
        current.commands.insertBlock({
            type: 'image',
            attrs: { mediaId: 2, alt: 'b' },
        });

        expect(
            ((current.getJSON() as JSONContent).content ?? [])
                .map((node) => node.type)
                .filter((type) => type !== 'paragraph'),
        ).toEqual(['ctaButton', 'video', 'image', 'image']);
    });

    it('accepts site paths and web addresses for a button only', () => {
        expect(isAllowedButtonHref('/contact')).toBe(true);
        expect(isAllowedButtonHref('https://example.test/a')).toBe(true);
        expect(isAllowedButtonHref('//evil.example')).toBe(false);
        expect(isAllowedButtonHref('/\\evil.example')).toBe(false);
        expect(isAllowedButtonHref('javascript:alert(1)')).toBe(false);
    });
});
