import {
    useEffect,
    useId,
    useImperativeHandle,
    useLayoutEffect,
    useRef,
} from 'react';
import type { FormEvent, KeyboardEvent, Ref } from 'react';
import { cn } from '@/lib/utils';
import { Button } from './button';

/** The field grows with the text up to this many lines, then it scrolls. */
const MAX_LINES = 6;

/** What a screen may do with the composer through its `ref`. */
export type ChatComposerHandle = {
    /** Move the caret into the field. */
    focus(): void;
};

export type ChatComposerProps = {
    /** Gives the screen {@link ChatComposerHandle}, e.g. to focus the field after a suggestion. */
    ref?: Ref<ChatComposerHandle>;
    /** Visible label of the field. */
    label: string;
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    submitLabel: string;
    isPending?: boolean;
    disabled?: boolean;
    /** Shown under the field, e.g. why sending is not possible right now. */
    hint?: string;
    /** Validation or server message; presence marks the field invalid. */
    error?: string;
    /** Pins the composer to the bottom of its scrolling container. */
    sticky?: boolean;
    className?: never;
    style?: never;
};

/**
 * The field a person writes a message in: Enter sends, Shift+Enter adds a
 * line, and a key press that is still composing (an input method editor)
 * never sends. The field grows with the text up to {@see MAX_LINES} lines.
 */
export function ChatComposer({
    label,
    value,
    onChange,
    onSubmit,
    submitLabel,
    isPending = false,
    disabled = false,
    hint,
    error,
    sticky = false,
    ref,
}: ChatComposerProps) {
    const reactId = useId();
    const inputId = `${reactId}-input`;
    const hintId = hint ? `${reactId}-hint` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [hintId, errorId].filter(Boolean).join(' ') || undefined;
    const textareaRef = useRef<HTMLTextAreaElement | null>(null);
    const formRef = useRef<HTMLFormElement | null>(null);
    const hadFocusOnSubmit = useRef(false);
    const wasDisabled = useRef(disabled);

    useImperativeHandle(
        ref,
        () => ({
            focus: () => textareaRef.current?.focus(),
        }),
        [],
    );

    // A disabled field drops the caret. Whoever was writing here when the
    // message was sent gets it back as soon as the field is usable again.
    useEffect(() => {
        const becameEnabled = wasDisabled.current && !disabled;

        wasDisabled.current = disabled;

        if (becameEnabled && hadFocusOnSubmit.current) {
            hadFocusOnSubmit.current = false;
            textareaRef.current?.focus();
        }
    }, [disabled]);

    useLayoutEffect(() => {
        const field = textareaRef.current;

        if (field === null) {
            return;
        }

        const styles = window.getComputedStyle(field);
        const lineHeight = Number.parseFloat(styles.lineHeight) || 20;
        const padding =
            (Number.parseFloat(styles.paddingTop) || 0) +
            (Number.parseFloat(styles.paddingBottom) || 0);
        const max = lineHeight * MAX_LINES + padding;

        field.style.height = 'auto';
        field.style.height = `${Math.min(field.scrollHeight, max)}px`;
    }, [value]);

    function submit() {
        if (disabled || isPending || value.trim() === '') {
            return;
        }

        hadFocusOnSubmit.current =
            formRef.current?.contains(document.activeElement) ?? false;
        onSubmit();
        // The person keeps writing: the caret stays in the field.
        textareaRef.current?.focus();
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key !== 'Enter' || event.shiftKey) {
            return;
        }

        if (event.nativeEvent.isComposing) {
            return;
        }

        event.preventDefault();
        submit();
    }

    function onFormSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submit();
    }

    return (
        <form
            ref={formRef}
            onSubmit={onFormSubmit}
            className={cn(
                // The composer sits inside the thread's Surface: it takes the
                // same card background, and a line marks it off when pinned.
                'flex flex-col gap-2 bg-card',
                sticky && 'sticky bottom-0 z-10 border-t border-border pt-3',
            )}
        >
            <label
                htmlFor={inputId}
                className="text-sm leading-snug font-medium"
            >
                {label}
            </label>
            <textarea
                ref={textareaRef}
                id={inputId}
                name="prompt"
                value={value}
                rows={1}
                disabled={disabled}
                aria-describedby={describedBy}
                aria-invalid={error ? true : undefined}
                onChange={(event) => onChange(event.target.value)}
                onKeyDown={onKeyDown}
                className={cn(
                    'w-full resize-none overflow-y-auto rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-5 shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'disabled:pointer-events-none disabled:opacity-50',
                    error &&
                        'border-destructive focus-visible:ring-destructive/20',
                )}
            />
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
            <div className="flex justify-end">
                <Button
                    type="submit"
                    isPending={isPending}
                    disabled={disabled || value.trim() === ''}
                >
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}
