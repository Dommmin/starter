import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, useState, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { ResourceForm, type ResourceFormSection } from './resource-form';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    router: { on: () => () => {} },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

type Values = { name: string; 'translations.de.name': string };

const initialPage = {
    props: { i18n: { locale: 'en', fallback: 'en', dir: 'ltr', messages: {} } },
} as unknown as Page<PageProps & SharedPageProps>;

const sections: ResourceFormSection<Values>[] = [
    {
        id: 'content',
        title: 'Content',
        fields: [
            {
                type: 'localized',
                control: 'text',
                name: 'name',
                label: 'Name',
                required: true,
                labels: { tabs: 'Languages', filled: 'filled', empty: 'empty' },
                locales: [
                    { code: 'en', label: 'English', name: 'name' },
                    {
                        code: 'de',
                        label: 'Deutsch',
                        name: 'translations.de.name',
                    },
                ],
            },
        ],
    },
];

let root: Root | null = null;
let container: HTMLElement | null = null;

afterEach(() => {
    act(() => root?.unmount());
    container?.remove();
    root = null;
    container = null;
});

function Harness({ errors }: { errors?: Partial<Record<string, string>> }) {
    const [values, setValues] = useState<Values>({
        name: 'Hello',
        'translations.de.name': '',
    });

    return (
        <I18nProvider initialPage={initialPage}>
            <ResourceForm<Values>
                sections={sections}
                values={values}
                errors={errors}
                onChange={(name, value) =>
                    setValues((current) => ({ ...current, [name]: value }))
                }
                onSubmit={() => {}}
                labels={{ submit: 'Save', errorSummaryTitle: 'Fix errors' }}
            />
        </I18nProvider>
    );
}

function render(errors?: Partial<Record<string, string>>) {
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
    act(() => root?.render(<Harness errors={errors} />));

    return container;
}

describe('LocalizedField', () => {
    it('shows one language at a time and keeps every value in the form', () => {
        const view = render();
        const inputs = view.querySelectorAll('input');

        expect(inputs).toHaveLength(2);
        expect(inputs[0].closest('[hidden]')).toBeNull();
        expect(inputs[1].closest('[hidden]')).not.toBeNull();
        expect(view.textContent).toContain('Englishfilled');
        expect(view.textContent).toContain('Deutschempty');
    });

    it('switches language with the tab', () => {
        const view = render();
        const german = [...view.querySelectorAll('[role="tab"]')].find((tab) =>
            tab.textContent?.startsWith('Deutsch'),
        ) as HTMLElement;

        act(() => {
            german.dispatchEvent(
                new MouseEvent('mousedown', { bubbles: true, button: 0 }),
            );
        });

        const inputs = view.querySelectorAll('input');

        expect(inputs[1].closest('[hidden]')).toBeNull();
        expect(inputs[0].closest('[hidden]')).not.toBeNull();
    });

    it('brings the language with an error to the front', () => {
        const view = render({ 'translations.de.name': 'Too long' });
        const inputs = view.querySelectorAll('input');

        expect(inputs[1].closest('[hidden]')).toBeNull();
        expect(inputs[1].getAttribute('aria-invalid')).toBe('true');
    });
});
