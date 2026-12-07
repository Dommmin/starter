import { useId, type HTMLAttributes, type Ref } from 'react';
import { cn } from '@/lib/utils';

/**
 * Internal field anatomy shared by `NumberField` and `DateField`: label,
 * native input, description and error linked through `aria-describedby`,
 * with the same tokens as `TextField`. Not part of the public API.
 */
export type NativeInputFieldProps = {
    type: 'number' | 'date';
    name: string;
    label: string;
    value: string;
    onChange?: (value: string) => void;
    onBlur?: () => void;
    description?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    readOnly?: boolean;
    placeholder?: string;
    min?: number | string;
    max?: number | string;
    step?: number | 'any';
    inputMode?: HTMLAttributes<HTMLInputElement>['inputMode'];
    id?: string;
    ref?: Ref<HTMLInputElement>;
};

export function NativeInputField({
    type,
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
    min,
    max,
    step,
    inputMode,
    id,
    ref,
}: NativeInputFieldProps) {
    const reactId = useId();
    const isRequired = required && !readOnly;
    const inputId = id ?? `${reactId}-input`;
    const descriptionId = description ? `${reactId}-description` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [descriptionId, errorId].filter(Boolean).join(' ') || undefined;

    return (
        <div className="flex flex-col gap-1.5">
            <label
                htmlFor={inputId}
                className="text-sm leading-snug font-medium"
            >
                {label}
                {isRequired && (
                    <span
                        className="ml-0.5 text-status-danger"
                        aria-hidden="true"
                    >
                        *
                    </span>
                )}
            </label>
            <input
                ref={ref}
                id={inputId}
                name={name}
                type={type}
                value={value}
                onChange={(event) => onChange?.(event.target.value)}
                onBlur={onBlur}
                placeholder={placeholder}
                min={min}
                max={max}
                step={step}
                inputMode={inputMode}
                disabled={disabled}
                readOnly={readOnly}
                required={isRequired}
                aria-describedby={describedBy}
                aria-invalid={error ? true : undefined}
                className={cn(
                    'flex h-11 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'disabled:pointer-events-none disabled:opacity-50',
                    readOnly && 'cursor-default bg-surface-subtle',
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
