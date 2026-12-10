import type { Editor } from '@tiptap/react';
import { useState } from 'react';
import { parseVideoUrl } from '@/lib/markdown/video-url';
import { FormDialog } from './form-dialog';
import {
    isAllowedButtonHref,
    type RichTextBlockLabels,
    type RichTextFieldLabels,
} from './rich-text-document';
import { TextField } from './text-field';

export type RichTextBlockDialog = 'ctaButton' | 'video';

export type RichTextBlockDialogsProps = {
    editor: Editor | null;
    name: string;
    open: RichTextBlockDialog | null;
    onClose: () => void;
    labels: RichTextFieldLabels;
    blocks: RichTextBlockLabels;
};

/**
 * Internal dialogs that insert a button or a video (not public DS API). The
 * video field takes a page address and stores only the provider and id.
 */
export function RichTextBlockDialogs({
    editor,
    name,
    open,
    onClose,
    labels,
    blocks,
}: RichTextBlockDialogsProps) {
    const [text, setText] = useState('');
    const [url, setUrl] = useState('');
    const [error, setError] = useState<string | undefined>();

    function close() {
        setText('');
        setUrl('');
        setError(undefined);
        onClose();
    }

    function insert(node: { type: string; attrs: Record<string, string> }) {
        editor?.chain().focus().insertContent(node).run();
        close();
    }

    function submitButton() {
        const label = text.trim();
        const href = url.trim();

        if (label === '' || !isAllowedButtonHref(href)) {
            setError(blocks.buttonInvalid);
            return;
        }

        insert({ type: 'ctaButton', attrs: { href, label } });
    }

    function submitVideo() {
        const video = parseVideoUrl(url.trim());

        if (!video) {
            setError(blocks.videoInvalid);
            return;
        }

        insert({ type: 'video', attrs: video });
    }

    const dialog = {
        onOpenChange: (next: boolean) => {
            if (!next) {
                close();
            }
        },
        submitLabel: blocks.submit,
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
