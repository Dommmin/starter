import type { Editor } from '@tiptap/react';
import { useEffect, useRef, useState } from 'react';
import { parseVideoUrl } from '@/lib/markdown/video-url';
import { FormDialog } from './form-dialog';
import {
    isAllowedSiteHref,
    type RichTextBlockLabels,
    type RichTextFieldLabels,
    type RichTextLinkPicker,
} from './rich-text-document';
import { RichTextLinkSearch } from './rich-text-link-search';
import { TextField } from './text-field';

export type RichTextBlockDialog = 'ctaButton' | 'video';

export type RichTextBlockDialogsProps = {
    editor: Editor | null;
    name: string;
    open: RichTextBlockDialog | null;
    onClose: () => void;
    labels: RichTextFieldLabels;
    blocks: RichTextBlockLabels;
    linkPicker?: RichTextLinkPicker;
    /** Values of the selected block; the dialog then changes it. */
    initial?: { text: string; url: string };
};

/**
 * Internal dialogs that insert or change a button or a video (not public DS
 * API). The video field takes a page address and stores only the provider and
 * id.
 */
export function RichTextBlockDialogs({
    editor,
    name,
    open,
    onClose,
    labels,
    blocks,
    linkPicker,
    initial,
}: RichTextBlockDialogsProps) {
    const [text, setText] = useState('');
    const [url, setUrl] = useState('');
    const [error, setError] = useState<string | undefined>();
    const initialRef = useRef(initial);

    useEffect(() => {
        initialRef.current = initial;
    });

    useEffect(() => {
        if (open) {
            setText(initialRef.current?.text ?? '');
            setUrl(initialRef.current?.url ?? '');
            setError(undefined);
        }
    }, [open]);

    function close() {
        setText('');
        setUrl('');
        setError(undefined);
        onClose();
    }

    function apply(node: { type: string; attrs: Record<string, string> }) {
        const chain = editor?.chain().focus();

        (initial
            ? chain?.updateAttributes(node.type, node.attrs)
            : chain?.insertBlock(node)
        )?.run();
        close();
    }

    function submitButton() {
        const label = text.trim();
        const href = url.trim();

        if (label === '' || !isAllowedSiteHref(href)) {
            setError(blocks.buttonInvalid);
            return;
        }

        apply({ type: 'ctaButton', attrs: { href, label } });
    }

    function submitVideo() {
        const video = parseVideoUrl(url.trim());

        if (!video) {
            setError(blocks.videoInvalid);
            return;
        }

        apply({ type: 'video', attrs: video });
    }

    const dialog = {
        onOpenChange: (next: boolean) => {
            if (!next) {
                close();
            }
        },
        submitLabel: initial ? blocks.save : blocks.submit,
        cancelLabel: labels.linkCancel,
        closeLabel: labels.linkClose,
        error,
    };

    return (
        <>
            <FormDialog
                {...dialog}
                open={open === 'ctaButton'}
                title={blocks.buttonDialogTitle}
                onSubmit={submitButton}
            >
                <TextField
                    name={`${name}-button-label`}
                    label={blocks.buttonLabel}
                    value={text}
                    onChange={(next) => {
                        setText(next.slice(0, 80));
                        setError(undefined);
                    }}
                />
                {linkPicker && open === 'ctaButton' && (
                    <RichTextLinkSearch
                        name={`${name}-button`}
                        picker={linkPicker}
                        selected={url}
                        onPick={(option) => {
                            setUrl(option.url);
                            setError(undefined);
                        }}
                    />
                )}
                <TextField
                    name={`${name}-button-url`}
                    label={blocks.buttonUrl}
                    description={blocks.buttonUrlHint}
                    value={url}
                    onChange={(next) => {
                        setUrl(next);
                        setError(undefined);
                    }}
                />
            </FormDialog>
            <FormDialog
                {...dialog}
                open={open === 'video'}
                title={blocks.videoDialogTitle}
                onSubmit={submitVideo}
            >
                <TextField
                    name={`${name}-video-url`}
                    type="url"
                    label={blocks.videoUrl}
                    description={blocks.videoUrlHint}
                    value={url}
                    onChange={(next) => {
                        setUrl(next);
                        setError(undefined);
                    }}
                />
            </FormDialog>
        </>
    );
}
