import { EditorContent, useEditor } from '@tiptap/react';
import { createRichTextExtensions } from '@/lib/tiptap/extensions';
import type { RichTextDocument } from './rich-text-document';
import { richTextTypography } from './rich-text-typography';

export type RichTextPreviewProps = {
    value: RichTextDocument;
    previewUrl?: (mediaId: number) => string;
};

/**
 * The whole unsaved body, read-only. The same closed schema as the editor
 * renders it, so nothing is turned into HTML by hand. Loaded lazily.
 */
export default function RichTextPreview({
    value,
    previewUrl,
}: RichTextPreviewProps) {
    const editor = useEditor({
        extensions: createRichTextExtensions(
            (mediaId) => previewUrl?.(mediaId) ?? '',
        ),
        content: value,
        editable: false,
        immediatelyRender: false,
        editorProps: { attributes: { class: richTextTypography } },
    });

    return <EditorContent editor={editor} />;
}
