import * as TabsPrimitive from '@radix-ui/react-tabs';
import { cn } from '@/lib/utils';
import { TextField } from './text-field';
import { TextareaField } from './textarea-field';

/** One language of a `LocalizedField`; the first entry is the default language. */
export type LocalizedFieldEntry = {
    code: string;
    /** Native language name shown on the tab, e.g. "English". */
    label: string;
    /** Request field name of this language's value. */
    name: string;
    /** Stable control id so an `ErrorSummary` can focus the control. */
    id: string;
    value: string;
    error?: string;
};

export type LocalizedFieldLabels = {
    /** Accessible name of the language tab list. */
    tabs: string;
    /** Suffix announced on a tab whose language has content. */
    filled: string;
    /** Suffix announced on a tab whose language is empty. */
    empty: string;
};

/** One tab of the shared language switcher of a form section. */
export type LocalizedTab = {
    code: string;
    label: string;
    /** Some localized field of the section has content in this language. */
    filled: boolean;
    /** Some localized field of the section is invalid in this language. */
    invalid: boolean;
};

export type LocalizedFieldProps = {
    /** Field label, e.g. "Name"; each control adds its language. */
    label: string;
    control: 'text' | 'textarea';
    entries: LocalizedFieldEntry[];
    labels: LocalizedFieldLabels;
    /** Language currently shown, shared by every localized field of the form. */
    selected: string;
    onSelect: (code: string) => void;
    /** Renders the language switcher; only the first localized field of a section does. */
    tabs?: LocalizedTab[];
    onChange: (code: string, value: string) => void;
    /** Marks the default language only; other languages stay optional. */
    required?: boolean;
    disabled?: boolean;
    description?: string;
    rows?: number;
    className?: never;
    style?: never;
};

/**
 * One field with a value per language. The language switcher is shared by
 * the localized fields of a section (`tabs` on the first one), so choosing a
 * language switches them all. Every control stays mounted (inactive ones
 * hidden) so the form submits all languages and an `ErrorSummary` link can
 * reach any of them.
 */
export function LocalizedField({
    label,
    control,
    entries,
    labels,
    selected,
    onSelect,
    tabs,
    onChange,
    required = false,
    disabled = false,
    description,
    rows,
}: LocalizedFieldProps) {
    return (
        <TabsPrimitive.Root
            value={selected}
            onValueChange={onSelect}
            className="flex flex-col gap-3"
        >
            {tabs && (
                <TabsPrimitive.List
                    aria-label={labels.tabs}
                    className="flex flex-wrap gap-1"
                >
                    {tabs.map((tab) => (
                        <TabsPrimitive.Trigger
                            key={tab.code}
                            value={tab.code}
                            className={cn(
                                'inline-flex min-h-11 items-center gap-2 rounded-md border border-border-subtle px-3 py-2 text-sm font-medium whitespace-nowrap text-muted-foreground',
                                'data-[state=active]:border-primary data-[state=active]:text-foreground',
                                'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                tab.invalid && 'border-destructive',
                            )}
                        >
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'size-2 rounded-full border',
                                    tab.invalid
                                        ? 'border-destructive bg-destructive'
                                        : tab.filled
                                          ? 'border-primary bg-primary'
                                          : 'border-muted-foreground',
                                )}
                            />
                            {tab.label}
                            <span className="sr-only">
                                {tab.filled ? labels.filled : labels.empty}
                            </span>
                        </TabsPrimitive.Trigger>
                    ))}
                </TabsPrimitive.List>
            )}
            {entries.map((entry, index) => {
                const common = {
                    id: entry.id,
                    name: entry.name,
                    label: `${label} (${entry.label})`,
                    value: entry.value,
                    error: entry.error,
                    description,
                    required: required && index === 0,
                    disabled,
                };

                return (
                    <TabsPrimitive.Content
                        key={entry.code}
                        value={entry.code}
                        forceMount
                        hidden={entry.code !== selected}
                    >
                        {control === 'textarea' ? (
                            <TextareaField
                                {...common}
                                rows={rows}
                                onChange={(value) =>
                                    onChange(entry.code, value)
                                }
                            />
                        ) : (
                            <TextField
                                {...common}
                                onChange={(value) =>
                                    onChange(entry.code, value)
                                }
                            />
                        )}
                    </TabsPrimitive.Content>
                );
            })}
        </TabsPrimitive.Root>
    );
}
