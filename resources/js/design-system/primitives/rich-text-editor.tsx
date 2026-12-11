import { EditorContent, useEditor } from '@tiptap/react';
import { useEffect, useMemo, useRef } from 'react';
import '../../../css/rich-text-blocks.css';
import { compactDocument } from '@/lib/tiptap/compact-document';
import { createRichTextExtensions } from '@/lib/tiptap/extensions';
import type {
    RichTextDocument,
    RichTextFieldLabels,
    RichTextImagePicker,
    RichTextLinkPicker,
} from './rich-text-document';
import { richTextFrame } from './rich-text-typography';
import { Skeleton } from './skeleton';
import { useEditorAttributes } from './tiptap-editor-attributes';
import { TiptapToolbar } from './tiptap-toolbar';

const EMPTY_DOCUMENT: RichTextDocument = {
    type: 'doc',
    content: [{ type: 'paragraph' }],
};

function normalizeDocument(value: RichTextDocument): RichTextDocument {
    return value.content && value.content.length > 0 ? value : EMPTY_DOCUMENT;
}

export type RichTextEditorProps = {
    id: string;
    name: string;
    labelId: string;
    describedBy?: string;
    invalid: boolean;
    required: boolean;
    disabled: boolean;
    value: RichTextDocument;
    onChange: (value: RichTextDocument) => void;
    labels: RichTextFieldLabels;
    imagePicker?: RichTextImagePicker;
    linkPicker?: RichTextLinkPicker;
};

/**
 * Tiptap v3 editor behind `RichTextField`: closed schema (including tables,
 * code blocks, underline and alignment), labelled toolbar (roving tab stop,
 * `aria-pressed` toggles, Tiptap keyboard shortcuts) and a link dialog
 * accepting http(s), mailto and site paths. Loaded lazily on the client, so
 * Tiptap never lands in the initial or SSR-critical bundle of other screens.
 */
export function RichTextEditor({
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
    linkPicker,
}: RichTextEditorProps) {
    const onChangeRef = useRef(onChange);
    const lastEmittedRef = useRef<RichTextDocument | null>(null);
    const previewUrlRef = useRef(imagePicker?.previewUrl);

    useEffect(() => {
        onChangeRef.current = onChange;
        previewUrlRef.current = imagePicker?.previewUrl;
    });

    const extensions = useMemo(
        () =>
            createRichTextExtensions(
                (mediaId) => previewUrlRef.current?.(mediaId) ?? '',
            ),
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
        content: normalizeDocument(value),
        editable: !disabled,
        immediatelyRender: false,
        editorProps,
        onUpdate: ({ editor: current }) => {
            const next = compactDocument(current.getJSON() as RichTextDocument);
            lastEmittedRef.current = next;
            onChangeRef.current(next);
        },
    });

    // Controlled value: apply external changes (e.g. form reset) without
    // echoing them back through `onChange`.
    useEffect(() => {
        if (!editor || editor.isDestroyed || value === lastEmittedRef.current) {
            return;
        }

        const next = normalizeDocument(value);

        if (
            JSON.stringify(next) !==
            JSON.stringify(compactDocument(editor.getJSON()))
        ) {
            editor.commands.setContent(next, { emitUpdate: false });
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
                linkPicker={linkPicker}
                disabled={disabled}
                extended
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
