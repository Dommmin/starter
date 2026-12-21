import { CheckboxField } from './checkbox-field';
import { DateField } from './date-field';
import type { ContactSectionExtraField } from './contact-section';
import { SelectField } from './select-field';
import { TextField } from './text-field';
import { TextareaField } from './textarea-field';

export type ContactExtraFieldsProps = {
    fields: ContactSectionExtraField[];
    /** Element id of a field, shared with the error summary. */
    fieldId: (name: string) => string;
    disabled: boolean;
};

/** Today in the visitor's time zone as `YYYY-MM-DD`. */
function today(): string {
    return new Date().toLocaleDateString('en-CA');
}

/**
 * Configured extra fields of `ContactSection`, loaded on demand (see there).
 */
export function ContactExtraFields({
    fields,
    fieldId,
    disabled,
}: ContactExtraFieldsProps) {
    return (
        <>
            {fields.map((field) => {
                const common = {
                    id: fieldId(field.name),
                    name: field.name,
                    label: field.label,
                    error: field.error,
                    required: field.required,
                    disabled,
                };

                if (field.type === 'checkbox') {
                    return (
                        <CheckboxField
                            key={field.name}
                            {...common}
                            checked={field.value}
                            onChange={field.onChange}
                        />
                    );
                }

                if (field.type === 'select') {
                    return (
                        <SelectField
                            key={field.name}
                            {...common}
                            value={field.value}
                            onChange={field.onChange}
                            options={field.options ?? []}
                            placeholder={field.placeholder}
                        />
                    );
                }

                if (field.type === 'date') {
                    return (
                        <DateField
                            key={field.name}
                            {...common}
                            value={field.value}
                            onChange={field.onChange}
                            min={today()}
                        />
                    );
                }

                return field.type === 'textarea' ? (
                    <TextareaField
                        key={field.name}
                        {...common}
                        value={field.value}
                        onChange={field.onChange}
                    />
                ) : (
                    <TextField
                        key={field.name}
                        {...common}
                        value={field.value}
                        onChange={field.onChange}
                    />
                );
            })}
        </>
    );
}
