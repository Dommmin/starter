import { Markdown } from '@tiptap/markdown';
import { EditorContent, useEditor } from '@tiptap/react';
import { useEffect, useMemo, useRef } from 'react';
import { createMarkdownExtensions } from '@/lib/tiptap/extensions';
import type {
    RichTextFieldLabels,
    RichTextImagePicker,
} from './rich-text-document';
import { richTextFrame } from './rich-text-typography';
import { Skeleton } from './skeleton';
import { useEditorAttributes } from './tiptap-editor-attributes';
import { TiptapToolbar } from './tiptap-toolbar';

export type MarkdownEditorProps = {
    id: string;
    name: string;
    labelId: string;
    describedBy?: string;
    invalid: boolean;
    required: boolean;
    disabled: boolean;
    /** Markdown source, the value the form stores. */
    value: string;
    /** Receives the markdown of the edited document. */
    onChange: (value: string) => void;
    labels: RichTextFieldLabels;
    imagePicker?: RichTextImagePicker;
};

/**
 * Visual mode of the markdown field: Tiptap over the markdown string, with
 * the `Markdown` extension as the only bridge. The editor reads the source
 * and writes it back through `getMarkdown()`, so the stored value stays
 * markdown in both modes; nothing is converted in the database.
 *
 * The schema is wider than the rich text one: code blocks and headings 1-6,
 * because markdown carries both. Images stay DAM references
 * (`![alt](media:<id>)`); the guard refuses this mode for a body the
 * schema cannot hold.
 */
export function MarkdownEditor({
    id,
    name,
    labelId,
    describedBy,
    invalid,
    required,
    disabled,
    value,
    onChange,
    labels,
    imagePicker,
}: MarkdownEditorProps) {
    const onChangeRef = useRef(onChange);
    const lastEmittedRef = useRef<string | null>(null);
    const previewUrlRef = useRef(imagePicker?.previewUrl);

    useEffect(() => {
        onChangeRef.current = onChange;
        previewUrlRef.current = imagePicker?.previewUrl;
    });

    const extensions = useMemo(
        () => [
            ...createMarkdownExtensions(
                (mediaId) => previewUrlRef.current?.(mediaId) ?? '',
            ),
            Markdown,
        ],
        [],
    );

    const editorProps = useEditorAttributes({
        id,
        labelId,
        describedBy,
        invalid,
        required,
        disabled,
    });

    const editor = useEditor({
        extensions,
        content: value,
        contentType: 'markdown',
        editable: !disabled,
        immediatelyRender: false,
        editorProps,
        onUpdate: ({ editor: current }) => {
            const next = current.getMarkdown();
            lastEmittedRef.current = next;
            onChangeRef.current(next);
        },
    });

    // Controlled value: apply external changes (e.g. form reset, source mode
    // edits) without echoing them back through `onChange`.
    useEffect(() => {
        if (!editor || editor.isDestroyed || value === lastEmittedRef.current) {
            return;
        }

        if (value !== editor.getMarkdown()) {
            editor.commands.setContent(value, {
                contentType: 'markdown',
                emitUpdate: false,
            });
        }
    }, [editor, value]);

    useEffect(() => {
        if (editor && !editor.isDestroyed && editor.isEditable === disabled) {
            editor.setEditable(!disabled, false);
        }
    }, [editor, disabled]);

    return (
        <div className={richTextFrame({ invalid, disabled })}>
            <TiptapToolbar
                editor={editor}
                targetId={id}
                name={name}
                labels={labels}
                imagePicker={imagePicker}
                disabled={disabled}
            />
            {editor ? (
                <EditorContent editor={editor} />
            ) : (
                <div className="px-3 py-2">
                    <Skeleton shape="text" lines={3} />
                </div>
            )}
        </div>
    );
}
