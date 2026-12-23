import { useId, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

export type ColorFieldProps = {
    /** Stable id of the hex input, e.g. for an `ErrorSummary` link. */
    id?: string;
    name: string;
    label: string;
    /** Added to the label to name the picker, e.g. "colour picker". */
    pickerLabel: string;
    /** The entry as typed; `''` means that no colour was chosen. */
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    /** `#rrggbb` shown while no colour is chosen. */
    fallback: string;
    /** Button that empties a chosen colour, i.e. goes back to `fallback`. */
    resetLabel?: string;
    hint?: string;
    /** Server or client validation message; presence marks the field invalid. */
    error?: string;
    disabled?: boolean;
    className?: never;
    style?: never;
};

/** `#rrggbb` from an entry such as `b4521e` or `#ABC`; null when it is no colour. */
export function parseHexColor(entry: string): string | null {
    const digits = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(entry.trim())?.[1];

    if (digits === undefined) {
        return null;
    }

    const full =
        digits.length === 3
            ? digits.replace(/./g, (digit) => digit.repeat(2))
            : digits;

    return `#${full.toLowerCase()}`;
}

/**
 * A colour as a native picker and a hex input under one label. The entry stays
 * as typed; leaving the field writes a valid one in full (`#aabbcc`) and a
 * blank one as `''`. Whether
 * an invalid one is an error is up to the form (`parseHexColor`, `error`).
 */
export function ColorField({
    id,
    name,
    label,
    pickerLabel,
    value,
    onChange,
    onBlur,
    fallback,
    resetLabel,
    hint,
    error,
    disabled = false,
}: ColorFieldProps) {
    const reactId = useId();
    const inputId = id ?? `${reactId}-input`;
    const labelId = `${reactId}-label`;
    const pickerLabelId = `${reactId}-picker-label`;
    const hintId = hint ? `${reactId}-hint` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [hintId, errorId].filter(Boolean).join(' ') || undefined;
    const inputRef = useRef<HTMLInputElement>(null);
    // Without this the fallback would come back while the entry is retyped.
    const [isEmptied, setIsEmptied] = useState(false);

    function handleBlur() {
        const color = value.trim() === '' ? '' : parseHexColor(value);
        setIsEmptied(false);

        if (color !== null && color !== value) {
            onChange(color);
        }

        onBlur?.();
    }

    return (
        <div
            role="group"
            aria-labelledby={labelId}
            className="flex flex-col gap-1.5"
        >
            <label
                id={labelId}
                htmlFor={inputId}
                className="text-sm leading-snug font-medium"
            >
                {label}
            </label>
            <span id={pickerLabelId} hidden>
                {pickerLabel}
            </span>
            <div className="flex gap-2">
                <input
                    type="color"
                    aria-labelledby={`${labelId} ${pickerLabelId}`}
                    aria-describedby={hintId}
                    value={parseHexColor(value) ?? fallback}
                    onChange={(event) => onChange(event.target.value)}
                    disabled={disabled}
                    className={cn(
                        'size-11 shrink-0 cursor-pointer rounded-md border border-input bg-transparent p-1 shadow-xs transition-[color,box-shadow] outline-none',
                        '[&::-moz-color-swatch]:rounded-sm [&::-moz-color-swatch]:border-0 [&::-webkit-color-swatch]:rounded-sm [&::-webkit-color-swatch]:border-0 [&::-webkit-color-swatch-wrapper]:p-0',
                        'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                        'disabled:pointer-events-none disabled:opacity-50',
                    )}
                />
                <input
                    ref={inputRef}
                    id={inputId}
                    name={name}
                    type="text"
                    value={value === '' && !isEmptied ? fallback : value}
                    onChange={(event) => {
                        setIsEmptied(event.target.value === '');
                        onChange(event.target.value);
                    }}
                    onBlur={handleBlur}
                    autoComplete="off"
                    autoCapitalize="none"
                    spellCheck={false}
                    disabled={disabled}
                    aria-describedby={describedBy}
                    aria-invalid={error ? true : undefined}
                    className={cn(
                        'flex h-11 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm shadow-xs transition-[color,box-shadow] outline-none',
                        'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                        'disabled:pointer-events-none disabled:opacity-50',
                        error &&
                            'border-destructive focus-visible:ring-destructive/20',
                    )}
                />
            </div>
            {(hint || resetLabel) && (
                <div className="flex min-h-6 flex-wrap items-center gap-x-3 text-xs text-muted-foreground">
                    {hint && <p id={hintId}>{hint}</p>}
                    {resetLabel && value !== '' && !disabled && (
                        <button
                            type="button"
                            aria-label={`${resetLabel}: ${label}`}
                            onClick={() => {
                                onChange('');
                                // The button is about to go away.
                                inputRef.current?.focus();
                            }}
                            className="min-h-6 rounded-sm font-medium text-primary underline underline-offset-4 hover:no-underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            {resetLabel}
                        </button>
                    )}
                </div>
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
        </div>
    );
}
