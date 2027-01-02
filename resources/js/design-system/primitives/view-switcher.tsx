import { useId, type ReactNode } from 'react';

export type ViewSwitcherItem = {
    value: string;
    label: string;
    content: ReactNode;
};

export type ViewSwitcherProps = {
    /** Translated accessible name of the group of options. */
    label: string;
    items: ViewSwitcherItem[];
    className?: never;
    style?: never;
};

/**
 * One view of several, chosen in place. Native radios drive the visibility
 * with CSS alone, so it works from the server HTML, before and without
 * hydration, with arrow keys built in. Unlike `Tabs` it needs no script,
 * which is what a public page section wants; there is no motion.
 */
export function ViewSwitcher({ label, items }: ViewSwitcherProps) {
    const name = useId();

    return (
        <fieldset className="relative flex min-w-0 flex-wrap gap-x-1">
            <legend className="sr-only">{label}</legend>
            {items.map((item, index) => {
                const id = `${name}-${item.value}`;

                return (
                    <div key={item.value} className="contents">
                        <input
                            type="radio"
                            id={id}
                            name={name}
                            value={item.value}
                            defaultChecked={index === 0}
                            className="peer sr-only"
                        />
                        <label
                            htmlFor={id}
                            className="flex min-h-11 max-w-full cursor-pointer items-center rounded-t-sm border-b-2 border-border-subtle px-3 py-2 text-sm font-medium wrap-anywhere text-muted-foreground peer-checked:border-primary peer-checked:text-foreground peer-focus-visible:ring-2 peer-focus-visible:ring-ring hover:text-foreground"
                        >
                            {item.label}
                        </label>
                        <div
                            data-slot="view"
                            className="order-last hidden basis-full pt-6 peer-checked:block"
                        >
                            {item.content}
                        </div>
                    </div>
                );
            })}
        </fieldset>
    );
}
