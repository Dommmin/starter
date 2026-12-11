import {
    Bold,
    Code,
    Heading2,
    Heading3,
    Heading4,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListChecks,
    ListOrdered,
    Maximize2,
    Minimize2,
    Minus,
    Quote,
    SquareCode,
    Strikethrough,
    Table,
    type LucideIcon,
} from 'lucide-react';
import {
    lazy,
    Suspense,
    useEffect,
    useId,
    useLayoutEffect,
    useRef,
    useState,
    type KeyboardEvent,
} from 'react';
import {
    applyCommand,
    continueList,
    indentLines,
    insertText,
    type MarkdownCommand,
    type MarkdownEdit,
    type MarkdownSelection,
} from '@/lib/markdown/editing';
import { cn } from '@/lib/utils';
import { MarkdownContent } from './markdown-content';
import type { MarkdownMedia } from './markdown-media-image';
import type {
    RichTextFieldLabels,
    RichTextImagePicker,
} from './rich-text-document';

const RichTextImageDialog = lazy(() =>
    import('./rich-text-image-dialog').then((module) => ({
        default: module.RichTextImageDialog,
    })),
);

type MarkdownView = 'write' | 'split' | 'preview';

/** Typing stays smooth; the preview waits. */
const PREVIEW_DELAY = 300;

export type MarkdownFieldLabels = RichTextFieldLabels & {
    /** Accessible name of the view switch. */
    mode: string;
    write: string;
    split: string;
    preview: string;
    /** Shown in the preview of an empty body. */
    previewEmpty: string;
    taskList: string;
    fullscreen: string;
    exitFullscreen: string;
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
    /** Translated toolbar, view and preview labels (i18n from the screen). */
    labels: MarkdownFieldLabels;
    /** Enables the image button (DAM picker). */
    imagePicker?: RichTextImagePicker;
    /** DAM images of the body for the preview, keyed by asset id. */
    media?: Record<string, MarkdownMedia>;
    className?: never;
    style?: never;
};

type Tool = {
    key: MarkdownCommand | 'image';
    icon: LucideIcon;
    shortcut?: string;
};

const TOOL_GROUPS: Tool[][] = [
    [
        { key: 'heading2', icon: Heading2 },
        { key: 'heading3', icon: Heading3 },
        { key: 'heading4', icon: Heading4 },
    ],
    [
        { key: 'bold', icon: Bold, shortcut: 'Control+B Meta+B' },
        { key: 'italic', icon: Italic, shortcut: 'Control+I Meta+I' },
        { key: 'strike', icon: Strikethrough },
        { key: 'code', icon: Code },
        { key: 'codeBlock', icon: SquareCode },
    ],
    [
        { key: 'bulletList', icon: List },
        { key: 'orderedList', icon: ListOrdered },
        { key: 'taskList', icon: ListChecks },
        { key: 'blockquote', icon: Quote },
    ],
    [
        { key: 'link', icon: Link2, shortcut: 'Control+K Meta+K' },
        { key: 'image', icon: ImagePlus },
        { key: 'table', icon: Table },
        { key: 'horizontalRule', icon: Minus },
    ],
];

const SHORTCUTS: Record<string, MarkdownCommand> = {
    b: 'bold',
    i: 'italic',
    k: 'link',
};

const toolButton = cn(
    'inline-flex size-11 items-center justify-center rounded-md text-foreground transition-colors',
    'hover:bg-accent hover:text-accent-foreground',
    'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
    'disabled:pointer-events-none disabled:opacity-50',
);

const viewButton = cn(
    'min-h-11 items-center rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
    'hover:bg-accent hover:text-accent-foreground',
    'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
    'aria-pressed:bg-accent aria-pressed:text-accent-foreground',
);

function useDebouncedValue(value: string, delay: number): string {
    const [debounced, setDebounced] = useState(value);

    useEffect(() => {
        const timeout = setTimeout(() => setDebounced(value), delay);

        return () => clearTimeout(timeout);
    }, [value, delay]);

    return debounced;
}

/**
 * Markdown body field: a toolbar over the source with the rendered result next
 * to it. The preview uses the public renderer, so it shows what a visitor
 * sees. Toolbar buttons, ⌘/Ctrl+B, I and K, list continuation on Enter and
 * Tab indentation edit the source through the browser, so undo keeps working.
 *
 * Wide screens start with source and preview side by side; narrow ones switch
 * between them.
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
    const hintId = hint ? `${reactId}-hint` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [hintId, errorId].filter(Boolean).join(' ') || undefined;
    const [view, setView] = useState<MarkdownView>('split');
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [focusKey, setFocusKey] = useState<Tool['key']>('heading2');
    const [imageDialogOpen, setImageDialogOpen] = useState(false);
    /** The picker chunk is fetched on first use and then stays mounted. */
    const [imageDialogLoaded, setImageDialogLoaded] = useState(false);
    const containerRef = useRef<HTMLDivElement>(null);
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const toolbarRef = useRef<HTMLDivElement>(null);
    const selectionRef = useRef<{ start: number; end: number } | null>(null);
    /** Escape lets the next Tab leave the textarea. */
    const releaseTabRef = useRef(false);
    const preview = useDebouncedValue(value, PREVIEW_DELAY);

    useEffect(() => {
        if (window.matchMedia?.('(max-width: 63.99rem)').matches) {
            setView('write');
        }
    }, []);

    // Selection of an edit that had to go through `onChange`.
    useLayoutEffect(() => {
        const selection = selectionRef.current;

        if (selection) {
            selectionRef.current = null;
            textareaRef.current?.setSelectionRange(
                selection.start,
                selection.end,
            );
        }
    }, [value]);

    function currentSelection(): MarkdownSelection {
        const textarea = textareaRef.current;

        return {
            value,
            start: textarea?.selectionStart ?? value.length,
            end: textarea?.selectionEnd ?? value.length,
        };
    }

    function applyEdit(edit: MarkdownEdit) {
        const textarea = textareaRef.current;

        if (!textarea) {
            return;
        }

        textarea.focus();
        textarea.setSelectionRange(edit.from, edit.to);

        // `execCommand` is the only edit the browser's undo stack records.
        const applied =
            typeof document.execCommand === 'function' &&
            document.execCommand(
                edit.insert === '' ? 'delete' : 'insertText',
                false,
                edit.insert,
            );

        if (applied) {
            textarea.setSelectionRange(edit.start, edit.end);
            return;
        }

        selectionRef.current = { start: edit.start, end: edit.end };
        onChange(
            value.slice(0, edit.from) + edit.insert + value.slice(edit.to),
        );
    }

    function runTool(key: Tool['key']) {
        if (key === 'image') {
            setImageDialogLoaded(true);
            setImageDialogOpen(true);
            return;
        }

        applyEdit(applyCommand(key, currentSelection()));
    }

    function handleSourceKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (disabled || event.nativeEvent.isComposing) {
            return;
        }

        const modifier = event.metaKey || event.ctrlKey;
        const command = SHORTCUTS[event.key.toLowerCase()];

        if (modifier && !event.altKey && !event.shiftKey && command) {
            event.preventDefault();
            // The panel opens its search on the same keys.
            event.stopPropagation();
            applyEdit(applyCommand(command, currentSelection()));
            return;
        }

        if (event.key === 'Escape') {
            releaseTabRef.current = true;
            return;
        }

        let edit: MarkdownEdit | null = null;

        if (event.key === 'Enter' && !modifier && !event.shiftKey) {
            edit = continueList(currentSelection());
        } else if (event.key === 'Tab' && !releaseTabRef.current) {
            edit = indentLines(currentSelection(), event.shiftKey);
        }

        if (event.key !== 'Shift') {
            releaseTabRef.current = false;
        }

        if (edit) {
            event.preventDefault();
            applyEdit(edit);
        }
    }

    function handleToolbarKeyDown(event: KeyboardEvent<HTMLDivElement>) {
        const buttons = Array.from(
            toolbarRef.current?.querySelectorAll<HTMLButtonElement>(
                'button:not(:disabled)',
            ) ?? [],
        );
        const current = buttons.indexOf(
            document.activeElement as HTMLButtonElement,
        );

        if (current === -1) {
            return;
        }

        const targets: Record<string, number> = {
            ArrowRight: (current + 1) % buttons.length,
            ArrowLeft: (current - 1 + buttons.length) % buttons.length,
            Home: 0,
            End: buttons.length - 1,
        };
        const target = targets[event.key];

        if (target !== undefined) {
            event.preventDefault();
            buttons[target]?.focus();
        }
    }

    /** Fullscreen covers the page, so the focus stays inside it. */
    function handleFullscreenKeyDown(event: KeyboardEvent<HTMLDivElement>) {
        if (!isFullscreen || event.defaultPrevented) {
            return;
        }

        if (event.key === 'Escape' && !imageDialogOpen) {
            setIsFullscreen(false);
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusable = Array.from(
            containerRef.current?.querySelectorAll<HTMLElement>(
                'button:not(:disabled):not([tabindex="-1"]), textarea, a[href], section[tabindex]',
            ) ?? [],
        ).filter((element) => element.offsetParent !== null);
        const edge = event.shiftKey ? focusable[0] : focusable.at(-1);

        if (edge && document.activeElement === edge) {
            event.preventDefault();
            (event.shiftKey ? focusable.at(-1) : focusable[0])?.focus();
        }
    }

    function labelOf(key: Tool['key']): string {
        return key === 'image'
            ? (imagePicker?.labels.image ?? '')
            : labels[key];
    }

    // An image inserted since the last save is not in the server's map yet.
    const previewMedia = { ...media };

    if (imagePicker) {
        for (const [, mediaId = ''] of preview.matchAll(/\(media:(\d+)\)/g)) {
            const src = imagePicker.previewUrl(Number(mediaId));

            previewMedia[mediaId] ??= {
                src,
                srcset: `${src} 1200w`,
                sources: [],
                width: 1200,
                height: 800,
            };
        }
    }

    const showSource = view !== 'preview';
    const showPreview = view !== 'write';
    const pane = isFullscreen ? 'h-full min-h-0' : 'h-[28rem]';

    return (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={id} className="text-sm leading-snug font-medium">
                {label}
                {required && (
                    <span
                        className="ml-0.5 text-status-danger"
                        aria-hidden="true"
                    >
                        *
                    </span>
                )}
            </label>
            <div
                ref={containerRef}
                onKeyDown={handleFullscreenKeyDown}
                className={cn(
                    'flex flex-col overflow-hidden border bg-background',
                    isFullscreen
                        ? 'fixed inset-0 z-50'
                        : 'rounded-md shadow-xs',
                    error ? 'border-destructive' : 'border-input',
                    disabled && 'opacity-50',
                )}
            >
                <div className="flex flex-wrap items-center justify-between gap-1 border-b border-input bg-surface-subtle p-1">
                    <div
                        ref={toolbarRef}
                        role="toolbar"
                        aria-label={labels.toolbar}
                        aria-controls={id}
                        onKeyDown={handleToolbarKeyDown}
                        // One scrolling row on a phone, wrapping from `sm`.
                        className="flex max-w-full items-center gap-1 overflow-x-auto sm:flex-wrap"
                    >
                        {TOOL_GROUPS.map((group, groupIndex) => (
                            <div key={groupIndex} className="flex shrink-0">
                                {groupIndex > 0 && (
                                    <span
                                        aria-hidden="true"
                                        className="mr-1 h-6 w-px self-center bg-border"
                                    />
                                )}
                                {group
                                    .filter(
                                        (tool) =>
                                            tool.key !== 'image' || imagePicker,
                                    )
                                    .map(({ key, icon: Icon, shortcut }) => (
                                        <button
                                            key={key}
                                            type="button"
                                            aria-label={labelOf(key)}
                                            title={labelOf(key)}
                                            aria-keyshortcuts={shortcut}
                                            aria-haspopup={
                                                key === 'image'
                                                    ? 'dialog'
                                                    : undefined
                                            }
                                            tabIndex={key === focusKey ? 0 : -1}
                                            disabled={disabled || !showSource}
                                            onFocus={() => setFocusKey(key)}
                                            onMouseDown={(event) =>
                                                event.preventDefault()
                                            }
                                            onClick={() => runTool(key)}
                                            className={toolButton}
                                        >
                                            <Icon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    ))}
                            </div>
                        ))}
                    </div>
                    <div
                        role="group"
                        aria-label={labels.mode}
                        className="ml-auto flex items-center gap-1"
                    >
                        {(['write', 'split', 'preview'] as const).map(
                            (option) => (
                                <button
                                    key={option}
                                    type="button"
                                    aria-pressed={view === option}
                                    onClick={() => setView(option)}
                                    className={cn(
                                        viewButton,
                                        option === 'split'
                                            ? 'hidden lg:inline-flex'
                                            : 'inline-flex',
                                    )}
                                >
                                    {labels[option]}
                                </button>
                            ),
                        )}
                        <button
                            type="button"
                            aria-label={
                                isFullscreen
                                    ? labels.exitFullscreen
                                    : labels.fullscreen
                            }
                            title={
                                isFullscreen
                                    ? labels.exitFullscreen
                                    : labels.fullscreen
                            }
                            onClick={() => setIsFullscreen(!isFullscreen)}
                            className={toolButton}
                        >
                            {isFullscreen ? (
                                <Minimize2
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Maximize2
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            )}
                        </button>
                    </div>
                </div>
                <div
                    className={cn(
                        'grid min-h-0 grid-cols-1',
                        isFullscreen && 'flex-1 grid-rows-1',
                        view === 'split' && 'lg:grid-cols-2',
                    )}
                >
                    <textarea
                        ref={textareaRef}
                        id={id}
                        name={name}
                        value={value}
                        onChange={(event) => onChange(event.target.value)}
                        onKeyDown={handleSourceKeyDown}
                        disabled={disabled}
                        required={required}
                        aria-describedby={describedBy}
                        aria-invalid={error ? true : undefined}
                        className={cn(
                            'w-full resize-none bg-transparent px-3 py-2 font-mono text-sm leading-relaxed outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                            pane,
                            !showSource && 'hidden',
                        )}
                    />
                    {showPreview && (
                        <section
                            aria-label={labels.preview}
                            // Focusable, so the keyboard can scroll it.
                            tabIndex={0}
                            className={cn(
                                'min-w-0 overflow-y-auto px-4 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset',
                                pane,
                                view === 'split' &&
                                    'hidden border-l border-input lg:block',
                            )}
                        >
                            {preview.trim() === '' ? (
                                <p className="text-sm text-muted-foreground">
                                    {labels.previewEmpty}
                                </p>
                            ) : (
                                <MarkdownContent
                                    markdown={preview}
                                    media={previewMedia}
                                    labels={{
                                        copy: labels.copy,
                                        copied: labels.copied,
                                    }}
                                />
                            )}
                        </section>
                    )}
                </div>
            </div>
            {hint && (
                <p id={hintId} className="text-xs text-muted-foreground">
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
            {imagePicker && imageDialogLoaded && (
                <Suspense fallback={null}>
                    <RichTextImageDialog
                        open={imageDialogOpen}
                        onOpenChange={setImageDialogOpen}
                        name={name}
                        picker={imagePicker}
                        onInsert={({ mediaId, alt }) => {
                            const text = alt.replace(/([\\[\]])/g, '\\$1');
                            // The dialog returns the focus when it closes.
                            setTimeout(() =>
                                applyEdit(
                                    insertText(
                                        currentSelection(),
                                        `![${text}](media:${mediaId})`,
                                    ),
                                ),
                            );
                        }}
                    />
                </Suspense>
            )}
        </div>
    );
}
