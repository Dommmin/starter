import { Check } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { AppearancePreview } from './appearance-preview';
import { ThemeMiniature } from './theme-miniature';

type Mode = 'light' | 'dark';

export type ThemeChoiceOption = {
    /** Slug of the public theme (`data-theme`). */
    value: string;
    label: string;
    /** The theme's decoration drawn on its miniature: snow, bubbles, aurora. */
    effect: string | null;
    /** A short state next to the name, e.g. "Current". */
    note?: ReactNode;
};

export type ThemeChoiceGroupProps = {
    name: string;
    /** Accessible name of the group of themes. */
    legend: string;
    value: string;
    onChange: (value: string) => void;
    options: ThemeChoiceOption[];
    /** Names of the light / dark switch of the miniatures. */
    modeLegend: string;
    lightLabel: string;
    darkLabel: string;
    disabled?: boolean;
    className?: never;
    style?: never;
};

/**
 * Themes of the public site as clickable miniatures of a page, with one switch
 * showing all of them light or dark. The screen must load the sample colours
 * (`admin/themes/preview.css`).
 */
export function ThemeChoiceGroup({
    name,
    legend,
    value,
    onChange,
    options,
    modeLegend,
    lightLabel,
    darkLabel,
    disabled = false,
}: ThemeChoiceGroupProps) {
    const id = useId();
    const modes: [Mode, string][] = [
        ['light', lightLabel],
        ['dark', darkLabel],
    ];
    const [mode, setMode] = useState<Mode>(() =>
        typeof document !== 'undefined' &&
        document.documentElement.classList.contains('dark')
            ? 'dark'
            : 'light',
    );

    return (
        <div className="flex flex-col gap-3">
            <fieldset className="flex justify-end">
                <legend className="sr-only">{modeLegend}</legend>
                <div className="flex gap-1 rounded-lg border border-border-subtle p-1">
                    {modes.map(([option, text]) => (
                        <label
                            key={option}
                            className="flex min-h-9 cursor-pointer items-center rounded-md px-3 text-xs font-medium text-muted-foreground has-checked:bg-secondary has-checked:text-secondary-foreground has-focus-visible:ring-2 has-focus-visible:ring-ring"
                        >
                            <input
                                type="radio"
                                name={`${id}-mode`}
                                value={option}
                                checked={mode === option}
                                onChange={() => setMode(option)}
                                className="sr-only"
                            />
                            {text}
                        </label>
                    ))}
                </div>
            </fieldset>

            <fieldset disabled={disabled}>
                <legend className="sr-only">{legend}</legend>
                <div className="grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
                    {options.map((option) => {
                        const isChecked = option.value === value;

                        return (
                            <label
                                key={option.value}
                                className={cn(
                                    'flex cursor-pointer flex-col gap-2 rounded-xl border-2 p-1.5 transition-colors has-focus-visible:ring-2 has-focus-visible:ring-ring has-focus-visible:ring-offset-2',
                                    isChecked
                                        ? 'border-primary'
                                        : 'border-border-subtle hover:border-input',
                                )}
                            >
                                <input
                                    type="radio"
                                    name={name}
                                    value={option.value}
                                    checked={isChecked}
                                    onChange={() => onChange(option.value)}
                                    aria-label={option.label}
                                    className="sr-only"
                                />
                                <AppearancePreview
                                    theme={option.value}
                                    mode={mode}
                                    label={`${option.label}, ${mode === 'dark' ? darkLabel : lightLabel}`}
                                >
                                    <ThemeMiniature effect={option.effect} />
                                </AppearancePreview>
                                <span className="flex min-h-7 flex-wrap items-center gap-x-2 gap-y-1 px-1.5 pb-0.5">
                                    <span className="text-sm font-semibold text-foreground">
                                        {option.label}
                                    </span>
                                    {option.note}
                                    {isChecked && (
                                        <Check
                                            className="ml-auto size-4 text-primary"
                                            aria-hidden="true"
                                        />
                                    )}
                                </span>
                            </label>
                        );
                    })}
                </div>
            </fieldset>
        </div>
    );
}
