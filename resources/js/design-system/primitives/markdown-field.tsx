import { Maximize2 } from 'lucide-react';
import { lazy, Suspense, useEffect, useId, useRef, useState } from 'react';
import type {
    MarkdownGuardReason,
    MarkdownGuardResult,
} from '@/lib/markdown/markdown-guard';
import { cn } from '@/lib/utils';
import { Dialog } from './dialog';
import { MarkdownContent } from './markdown-content';
import type { MarkdownMedia } from './markdown-media-image';
import type {
    RichTextFieldLabels,
    RichTextImagePicker,
} from './rich-text-document';
import { richTextFrame } from './rich-text-typography';
import { Skeleton } from './skeleton';
import { TextareaField } from './textarea-field';

const MarkdownEditor = lazy(() =>
    import('./markdown-editor').then((module) => ({
        default: module.MarkdownEditor,
    })),
);

type MarkdownMode = 'source' | 'visual';

/** Typing in the source mode stays smooth; the guard and the preview wait. */
const PREVIEW_DELAY = 300;

export type MarkdownFieldLabels = RichTextFieldLabels & {
    /** Accessible name of the mode switch. */
    mode: string;
    visual: string;
    source: string;
    /** Accessible name of the preview of the source. */
    preview: string;
    /** Why the visual mode is unavailable, by guard reason. */
    blocked: Record<MarkdownGuardReason, string>;
    /** Labels of the code block toolbar in the preview. */
    copy: string;
    copied: string;
};

export type MarkdownFieldProps = {
    /** Stable id of the editable surface, e.g. for `ErrorSummary` focus. */
    id: string;
    name: string;
    label: string;
    hint?: string;
    /** Server or client validation message; presence marks the field invalid. */
    error?: string;
    required?: boolean;
    disabled?: boolean;
    /** Markdown source; the value the form stores. */
    value: string;
    onChange: (value: string) => void;
    /** Translated toolbar, mode and preview labels (i18n from the screen). */
    labels: MarkdownFieldLabels;
    /** Enables the image button (DAM picker) in the visual mode. */
    imagePicker?: RichTextImagePicker;
    /** DAM images of the body for the preview, keyed by asset id. */
    media?: Record<string, MarkdownMedia>;
    className?: never;
    style?: never;
};

function useDebouncedValue(value: string, delay: number): string {
    const [debounced, setDebounced] = useState(value);

    useEffect(() => {
        const timeout = setTimeout(() => setDebounced(value), delay);

        return () => clearTimeout(timeout);
    }, [value, delay]);

    return debounced;
}

const modeButton = cn(
    'inline-flex min-h-11 items-center rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
    'hover:bg-accent hover:text-accent-foreground',
    'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
    'disabled:pointer-events-none disabled:opacity-50',
    'aria-pressed:bg-accent aria-pressed:text-accent-foreground',
);

/**
 * Markdown body field with two modes over one string. The source mode is a
 * textarea with a debounced preview; the visual mode is Tiptap over the same
 * markdown. Switching modes changes nothing in the database: the visual mode
 * is offered only for a body the round-trip guard accepts, and a blocked body
 * stays in the source mode with the reason shown.
 *
 * SSR and the first client render show the source mode; the guard and the
 * editor are loaded after mount, so Tiptap never enters the initial bundle.
 */
export function MarkdownField({
    id,
    name,
    label,
    hint,
    error,
    required = false,
    disabled = false,
    value,
    onChange,
    labels,
    imagePicker,
    media = {},
}: MarkdownFieldProps) {
    const reactId = useId();
    const labelId = `${reactId}-label`;
    const hintId = hint ? `${reactId}-hint` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const blockedId = `${reactId}-blocked`;
    const describedBy =
        [hintId, errorId].filter(Boolean).join(' ') || undefined;
    const [isMounted, setIsMounted] = useState(false);
    const [mode, setMode] = useState<MarkdownMode>('source');
    const [guard, setGuard] = useState<MarkdownGuardResult | null>(null);
    const [check, setCheck] = useState<
        ((markdown: string) => MarkdownGuardResult) | null
    >(null);
    const decidedRef = useRef(false);
    const lastEmittedRef = useRef<string | null>(null);
    const preview = useDebouncedValue(value, PREVIEW_DELAY);
    const [isPreviewOpen, setIsPreviewOpen] = useState(false);

    useEffect(() => {
        setIsMounted(true);
    }, []);

    useEffect(() => {
        let active = true;

        void import('@/lib/markdown/markdown-guard').then((module) => {
            if (active) {
                setCheck(() => module.canEditVisually);
            }
        });

        return () => {
            active = false;
        };
    }, []);

    // Default mode: visual when the body passes the guard.
    useEffect(() => {
        if (!check || decidedRef.current) {
            return;
        }

        decidedRef.current = true;

        const result = check(value);
        setGuard(result);

        if (result.ok) {
            setMode('visual');
        }
    }, [check, value]);

    // Source mode: keep the availability of the visual mode in step with
    // the edited source, on the debounced value.
    useEffect(() => {
        if (!check || mode !== 'source') {
            return;
        }

        setGuard(check(preview));
    }, [check, mode, preview]);

    // Visual mode: a value that did not come from the editor (form reset,
    // translation draft) may hold a construct the schema would drop.
    useEffect(() => {
        if (!check || mode !== 'visual' || value === lastEmittedRef.current) {
            return;
        }

        const result = check(value);
        setGuard(result);

        if (!result.ok) {
            setMode('source');
        }
    }, [check, mode, value]);

    function showVisual() {
        if (!check) {
            return;
        }

        const result = check(value);
        setGuard(result);

        if (result.ok) {
            setMode('visual');
        }
    }

    const isBlocked = guard !== null && !guard.ok;
    const visualDisabled = disabled || guard === null || !guard.ok;

    const fallback = (
        <div className={richTextFrame({ invalid: Boolean(error), disabled })}>
            <div className="h-13 border-b border-input bg-surface-subtle" />
            <div className="min-h-40 px-3 py-2">
                <Skeleton shape="text" lines={3} />
            </div>
        </div>
    );

    return (
        <div className="flex flex-col gap-1.5">
            <div
                role="group"
                aria-label={labels.mode}
                className="flex flex-wrap items-center gap-1"
            >
                <button
                    type="button"
                    aria-pressed={mode === 'visual'}
                    aria-describedby={isBlocked ? blockedId : undefined}
                    disabled={visualDisabled}
                    onClick={showVisual}
                    className={modeButton}
                >
                    {labels.visual}
                </button>
                <button
                    type="button"
                    aria-pressed={mode === 'source'}
                    disabled={disabled}
                    onClick={() => setMode('source')}
                    className={modeButton}
                >
                    {labels.source}
                </button>
                {labels.fullPreview && (
                    <button
                        type="button"
                        aria-haspopup="dialog"
                        disabled={value.trim() === ''}
                        onClick={() => setIsPreviewOpen(true)}
                        className={cn(modeButton, 'ml-auto gap-2')}
                    >
                        <Maximize2 className="size-4" aria-hidden="true" />
                        {labels.fullPreview.open}
                    </button>
                )}
            </div>
            {mode === 'source' ? (
                <>
                    <TextareaField
                        id={id}
                        name={name}
                        label={label}
                        description={hint}
                        error={error}
                        required={required}
                        disabled={disabled}
                        value={value}
                        onChange={onChange}
                        rows={12}
                    />
                    {preview.trim() !== '' && (
                        <section
                            aria-label={labels.preview}
                            // Focusable, so the keyboard can scroll it.
                            tabIndex={0}
                            className="max-h-[min(32rem,60vh)] overflow-y-auto rounded-md border border-input bg-surface-subtle px-3 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <MarkdownContent
                                markdown={preview}
                                media={media}
                                labels={{
                                    copy: labels.copy,
                                    copied: labels.copied,
                                }}
                            />
                        </section>
                    )}
                </>
            ) : (
                <>
                    <span
                        id={labelId}
                        className="text-sm leading-snug font-medium"
                    >
                        {label}
                        {required && (
                            <span
                                className="ml-0.5 text-status-danger"
                                aria-hidden="true"
                            >
                                *
                            </span>
                        )}
                    </span>
                    {isMounted ? (
                        <Suspense fallback={fallback}>
                            <MarkdownEditor
                                id={id}
                                name={name}
                                labelId={labelId}
                                describedBy={describedBy}
                                invalid={Boolean(error)}
                                required={required}
                                disabled={disabled}
                                value={value}
                                onChange={(next) => {
                                    lastEmittedRef.current = next;
                                    onChange(next);
                                }}
                                labels={labels}
                                imagePicker={imagePicker}
                            />
                        </Suspense>
                    ) : (
                        fallback
                    )}
                    <input type="hidden" name={name} value={value} />
                    {hint && (
                        <p
                            id={hintId}
                            className="text-xs text-muted-foreground"
                        >
                            {hint}
                        </p>
                    )}
                    {error && (
                        <p
                            id={errorId}
                            role="alert"
                            className="text-xs text-status-danger"
                        >
                            {error}
                        </p>
                    )}
                </>
            )}
            {labels.fullPreview && (
                <Dialog
                    open={isPreviewOpen}
                    onOpenChange={setIsPreviewOpen}
                    title={labels.fullPreview.title}
                    closeLabel={labels.fullPreview.close}
                    size="wide"
                >
                    <MarkdownContent
                        markdown={value}
                        media={media}
                        labels={{ copy: labels.copy, copied: labels.copied }}
                    />
                </Dialog>
            )}
            {isBlocked && (
                <p id={blockedId} className="text-xs text-muted-foreground">
                    {labels.blocked[guard.reason]}
                </p>
            )}
        </div>
    );
}
