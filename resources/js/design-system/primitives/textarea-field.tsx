import { useId, useRef, type Ref } from 'react';
import { cn } from '@/lib/utils';
import { useFieldAssist, type FieldAssistProp } from './field-assist';
import type { FieldValueProps } from './field-value';

export type TextareaFieldProps = FieldValueProps & {
    name: string;
    label: string;
    value: string;
    onBlur?: () => void;
    description?: string;
    /** Server or client validation message; presence marks the field invalid. */
    error?: string;
    required?: boolean;
    disabled?: boolean;
    placeholder?: string;
    rows?: number;
    /**
     * Stable id for the control, e.g. so a parent can link an `ErrorSummary`
     * item to this exact field. Falls back to an internally generated id.
     */
    id?: string;
    ref?: Ref<HTMLTextAreaElement>;
    /** Optional "suggest" helper(s); a suggestion is applied only on "use". */
    assist?: FieldAssistProp;
    className?: never;
    style?: never;
};

export function TextareaField({
    name,
    label,
    value,
    onChange,
    onBlur,
    description,
    error,
    required = false,
    disabled = false,
    readOnly = false,
    placeholder,
    rows = 4,
    id,
    ref,
    assist,
}: TextareaFieldProps) {
    const reactId = useId();
    const isRequired = required && !readOnly;
    const inputId = id ?? `${reactId}-input`;
    const descriptionId = description ? `${reactId}-description` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [descriptionId, errorId].filter(Boolean).join(' ') || undefined;
    const controlRef = useRef<HTMLTextAreaElement | null>(null);
    const assistControls = useFieldAssist({
        assist: readOnly ? undefined : assist,
        disabled,
        onApply: (suggestion) => onChange?.(suggestion),
        focusControl: () => controlRef.current?.focus(),
        panelId: `${reactId}-assist`,
    });

    function setRefs(node: HTMLTextAreaElement | null) {
        controlRef.current = node;

        if (typeof ref === 'function') {
            ref(node);
        } else if (ref) {
            ref.current = node;
        }
    }

    const labelElement = (
        <label htmlFor={inputId} className="text-sm leading-snug font-medium">
            {label}
            {isRequired && (
                <span className="ml-0.5 text-status-danger" aria-hidden="true">
                    *
                </span>
            )}
        </label>
    );

    return (
        <div className="flex flex-col gap-1.5">
            {assistControls.trigger ? (
                <div className="flex flex-wrap items-center justify-between gap-x-2">
                    {labelElement}
                    {assistControls.trigger}
                </div>
            ) : (
                labelElement
            )}
            <textarea
                ref={setRefs}
                id={inputId}
                name={name}
                value={value}
                onChange={(event) => onChange?.(event.target.value)}
                onBlur={onBlur}
                placeholder={placeholder}
                disabled={disabled}
                readOnly={readOnly}
                required={isRequired}
                rows={rows}
                aria-describedby={describedBy}
                aria-invalid={error ? true : undefined}
                className={cn(
                    'w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'disabled:pointer-events-none disabled:opacity-50',
                    readOnly && 'cursor-default bg-surface-subtle',
                    error &&
                        'border-destructive focus-visible:ring-destructive/20',
                )}
            />
            {assistControls.panel}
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
