import { act, useState, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { CodeField, type CodeFieldProps } from './code-field';

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];
const onChange = vi.fn<(value: string) => void>();

async function render(node: ReactNode): Promise<HTMLTextAreaElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);
    await act(async () => root.render(node));

    return container.querySelector('textarea')!;
}

function Controlled(props: Partial<CodeFieldProps>) {
    const [value, setValue] = useState('main { }');

    return (
        <CodeField
            name="custom_css"
            label="Custom CSS"
            {...props}
            value={value}
            onChange={(next) => {
                onChange(next);
                setValue(next);
            }}
        />
    );
}

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
    onChange.mockReset();
});

describe('CodeField', () => {
    it('names the control and leaves the code as it is typed', async () => {
        const field = await render(<Controlled id="css" />);

        expect(field.labels?.[0].textContent).toBe('Custom CSS');
        expect(field.id).toBe('css');
        expect(field.getAttribute('spellcheck')).toBe('false');
        expect(field.getAttribute('autocapitalize')).toBe('none');
        expect(field.getAttribute('wrap')).toBe('off');
        expect(field.hasAttribute('aria-invalid')).toBe(false);
        expect(field.hasAttribute('aria-describedby')).toBe(false);

        const code = 'main {\n\tcolor: red;\n}  ';
        await act(async () => {
            Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            )!.set!.call(field, code);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
        expect(onChange).toHaveBeenLastCalledWith(code);
        expect(field.value).toBe(code);
    });

    it('ties the description and the error to the control', async () => {
        const field = await render(
            <Controlled
                description="Public site only."
                error="Remove url()."
            />,
        );
        const described = field
            .getAttribute('aria-describedby')!
            .split(' ')
            .map((id) => document.getElementById(id)?.textContent);

        expect(described).toEqual(['Public site only.', 'Remove url().']);
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(document.querySelector('[role="alert"]')?.textContent).toBe(
            'Remove url().',
        );
    });

    it('does not trap the Tab key', async () => {
        const field = await render(<Controlled />);
        const event = new KeyboardEvent('keydown', {
            key: 'Tab',
            bubbles: true,
            cancelable: true,
        });
        field.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(false);
    });

    it('can be disabled', async () => {
        expect((await render(<Controlled disabled />)).disabled).toBe(true);
    });
});
