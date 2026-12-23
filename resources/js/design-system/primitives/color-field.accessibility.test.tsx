import { act, useState, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { ColorField, parseHexColor, type ColorFieldProps } from './color-field';
// Colours are what a person types here, not styling, so they are data.
import colors from './color-field.fixture.json';

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(node);
    });

    return container;
}

async function typeInto(input: HTMLInputElement, value: string): Promise<void> {
    await act(async () => {
        input.focus();
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

async function leave(input: HTMLInputElement): Promise<void> {
    await act(async () => input.blur());
}

/** Accessible name and description from the referenced elements. */
function referenced(element: Element, attribute: string): string {
    return (element.getAttribute(attribute) ?? '')
        .split(' ')
        .map((id) => document.getElementById(id)?.textContent ?? '')
        .join(' ')
        .trim();
}

const onChange = vi.fn<(value: string) => void>();

function Controlled({
    initial = '',
    ...props
}: { initial?: string } & Partial<ColorFieldProps>) {
    const [value, setValue] = useState(initial);

    return (
        <ColorField
            id="primary"
            name="primary"
            label="Main colour"
            pickerLabel="colour picker"
            fallback={colors.fallback}
            resetLabel="Restore the colour of Studio"
            {...props}
            value={value}
            onChange={(next) => {
                onChange(next);
                setValue(next);
            }}
        />
    );
}

const hex = (container: HTMLElement) =>
    container.querySelector<HTMLInputElement>('input[type="text"]')!;
const picker = (container: HTMLElement) =>
    container.querySelector<HTMLInputElement>('input[type="color"]')!;

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
    onChange.mockReset();
});

describe('parseHexColor', () => {
    it.each(colors.entries)('reads %j as %j', (entry, expected) => {
        expect(parseHexColor(entry!)).toBe(expected);
    });
});

describe('ColorField', () => {
    it('joins the picker and the hex input under one label', async () => {
        const container = await render(
            <Controlled
                initial={colors.chosen}
                hint="Your own"
                error="Too pale"
            />,
        );

        expect(
            referenced(
                container.querySelector('[role="group"]')!,
                'aria-labelledby',
            ),
        ).toBe('Main colour');
        expect(hex(container).id).toBe('primary');
        expect(hex(container).labels?.[0].textContent).toBe('Main colour');
        expect(referenced(picker(container), 'aria-labelledby')).toBe(
            'Main colour colour picker',
        );
        expect(referenced(hex(container), 'aria-describedby')).toBe(
            'Your own Too pale',
        );
        expect(hex(container).getAttribute('aria-invalid')).toBe('true');
        expect(container.querySelector('[role="alert"]')?.textContent).toBe(
            'Too pale',
        );
        // Only the hex goes with a native submit.
        expect(picker(container).name).toBe('');
    });

    it('shows the fallback until a colour is chosen, without choosing it', async () => {
        const container = await render(<Controlled />);

        expect(hex(container).value).toBe(colors.fallback);
        expect(picker(container).value).toBe(colors.fallback);
        expect(container.querySelector('button')).toBeNull();

        await act(async () => hex(container).focus());
        await leave(hex(container));

        expect(onChange).not.toHaveBeenCalled();
    });

    it('writes a typed colour in full when the field is left', async () => {
        const container = await render(<Controlled />);

        await typeInto(hex(container), colors.short.typed);
        expect(hex(container).value).toBe(colors.short.typed);
        expect(picker(container).value).toBe(colors.short.written);

        await leave(hex(container));
        expect(hex(container).value).toBe(colors.short.written);
        expect(onChange).toHaveBeenLastCalledWith(colors.short.written);
    });

    it('keeps an entry that is not a colour', async () => {
        const container = await render(<Controlled />);

        await typeInto(hex(container), colors.invalid);
        await leave(hex(container));

        expect(hex(container).value).toBe(colors.invalid);
        expect(picker(container).value).toBe(colors.fallback);
    });

    it('can be emptied while typing and then shows the fallback again', async () => {
        const container = await render(<Controlled initial={colors.chosen} />);

        await typeInto(hex(container), '');
        expect(hex(container).value).toBe('');
        expect(onChange).toHaveBeenLastCalledWith('');

        await leave(hex(container));
        expect(hex(container).value).toBe(colors.fallback);
    });

    it('takes an entry of spaces for an empty one', async () => {
        const container = await render(<Controlled initial={colors.chosen} />);

        await typeInto(hex(container), '  ');
        await leave(hex(container));

        expect(onChange).toHaveBeenLastCalledWith('');
        expect(hex(container).value).toBe(colors.fallback);
        expect(container.querySelector('button')).toBeNull();
    });

    it('takes a colour from the picker', async () => {
        const container = await render(<Controlled />);

        await typeInto(picker(container), colors.picked);

        expect(hex(container).value).toBe(colors.picked);
    });

    it('restores the fallback with one button and keeps the focus in the field', async () => {
        const container = await render(<Controlled initial={colors.chosen} />);
        const reset = container.querySelector('button')!;

        expect(reset.type).toBe('button');
        expect(reset.getAttribute('aria-label')).toBe(
            'Restore the colour of Studio: Main colour',
        );

        await act(async () => {
            reset.focus();
            reset.click();
        });

        expect(onChange).toHaveBeenLastCalledWith('');
        expect(container.querySelector('button')).toBeNull();
        expect(document.activeElement).toBe(hex(container));
    });

    it('can only be looked at while disabled', async () => {
        const container = await render(
            <Controlled initial={colors.chosen} disabled />,
        );

        expect(hex(container).disabled).toBe(true);
        expect(picker(container).disabled).toBe(true);
        expect(container.querySelector('button')).toBeNull();
    });
});
