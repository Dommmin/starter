import * as RadioGroupPrimitive from '@radix-ui/react-radio-group';
import { useId, type ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type RadioGroupOption = {
    value: string;
    label: string;
    description?: string;
    illustration?: ReactNode;
    disabled?: boolean;
};

export type RadioGroupFieldProps = {
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: RadioGroupOption[];
    description?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    /**
     * Stable id prefix for the group's options, e.g. so a parent can link an
     * `ErrorSummary` item to this field's first option. Falls back to an
     * internally generated id.
     */
    id?: string;
    className?: never;
    style?: never;
};

export function RadioGroupField({
    name,
    label,
    value,
    onChange,
    options,
    description,
    error,
    required = false,
    disabled = false,
    id,
}: RadioGroupFieldProps) {
    const generatedId = useId();
    const reactId = id ?? generatedId;
    const groupLabelId = `${reactId}-label`;
    const descriptionId = description ? `${reactId}-description` : undefined;
    const errorId = error ? `${reactId}-error` : undefined;
    const describedBy =
        [descriptionId, errorId].filter(Boolean).join(' ') || undefined;
    const illustrated = options.some((option) => option.illustration);

    return (
        <div className="flex flex-col gap-1.5">
            <span
                id={groupLabelId}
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
            <RadioGroupPrimitive.Root
                value={value}
                onValueChange={onChange}
                name={name}
                disabled={disabled}
                required={required}
                aria-labelledby={groupLabelId}
                aria-describedby={describedBy}
                aria-invalid={error ? true : undefined}
                className={cn(
                    '[&_input[type=radio]]:hidden',
                    illustrated
                        ? 'grid grid-cols-1 gap-2.5 sm:grid-cols-2 2xl:grid-cols-3'
                        : 'flex flex-col gap-2.5',
                )}
            >
                {options.map((option, index) => {
                    const optionId =
                        index === 0 ? reactId : `${reactId}-${option.value}`;
                    const optionLabelId = `${optionId}-option-label`;
                    const optionDescriptionId = `${optionId}-option-description`;

                    return (
                        <div
                            key={option.value}
                            className={cn(
                                'flex items-start gap-2.5',
                                illustrated &&
                                    'rounded-lg border border-border-subtle p-3 has-data-[state=checked]:border-primary',
                            )}
                        >
                            <RadioGroupPrimitive.Item
                                id={optionId}
                                value={option.value}
                                disabled={option.disabled}
                                aria-labelledby={optionLabelId}
                                aria-describedby={
                                    option.description
                                        ? optionDescriptionId
                                        : undefined
                                }
                                className={cn(
                                    'mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full border border-input shadow-xs outline-none data-[state=checked]:border-primary',
                                    'focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                    'disabled:cursor-not-allowed disabled:opacity-50',
                                    error && 'border-destructive',
                                )}
                            >
                                <RadioGroupPrimitive.Indicator className="size-2.5 rounded-full bg-primary" />
                            </RadioGroupPrimitive.Item>
                            <label
                                htmlFor={optionId}
                                className={cn(
                                    'flex flex-col gap-0.5',
                                    illustrated &&
                                        'w-full cursor-pointer gap-1.5',
                                )}
                            >
                                {option.illustration}
                                <span
                                    id={optionLabelId}
                                    className="text-sm leading-tight font-medium"
                                >
                                    {option.label}
                                </span>
                                {option.description && (
                                    <span
                                        id={optionDescriptionId}
                                        className="text-xs text-muted-foreground"
                                    >
                                        {option.description}
                                    </span>
                                )}
                            </label>
                        </div>
                    );
                })}
            </RadioGroupPrimitive.Root>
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
