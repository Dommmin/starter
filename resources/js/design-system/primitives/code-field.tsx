import { useId } from 'react';
import { cn } from '@/lib/utils';

export type CodeFieldProps = {
    /** Stable id of the control, e.g. for an `ErrorSummary` link. */
    id?: string;
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    description?: string;
    /** Server or client validation message; presence marks the field invalid. */
    error?: string;
    disabled?: boolean;
    rows?: number;
    className?: never;
    style?: never;
};

/**
 * Plain code such as CSS: a monospaced textarea without corrections of the
 * browser. Lines do not wrap; a long one scrolls inside the field. Tab moves
 * on to the next control, so the keyboard is never trapped here.
 */
export function CodeField({
    id,
    name,
    label,
    value,
    onChange,
    onBlur,
    description,
    error,
    disabled = false,
    rows = 12,
}: CodeFieldProps) {
    const reactId = useId();
    const inputId = id ?? `${reactId}-input`;
    const descriptionId = description ? `${reactId}-description` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [descriptionId, errorId].filter(Boolean).join(' ') || undefined;

    return (
        <div className="flex min-w-0 flex-col gap-1.5">
            <label
                htmlFor={inputId}
                className="text-sm leading-snug font-medium"
            >
                {label}
            </label>
            <textarea
                id={inputId}
                name={name}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onBlur={onBlur}
                rows={rows}
                wrap="off"
                dir="ltr"
                autoComplete="off"
                autoCapitalize="none"
                autoCorrect="off"
                spellCheck={false}
                disabled={disabled}
                aria-describedby={describedBy}
                aria-invalid={error ? true : undefined}
                className={cn(
                    'w-full min-w-0 resize-y overflow-auto rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm shadow-xs transition-[color,box-shadow] outline-none',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'disabled:pointer-events-none disabled:opacity-50',
                    error &&
                        'border-destructive focus-visible:ring-destructive/20',
                )}
            />
            {description && (
                <p id={descriptionId} className="text-xs text-muted-foreground">
                    {description}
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
        </div>
    );
}
