import { HttpResponseError } from '@inertiajs/core';
import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { ThemeProposalDialog } from './theme-proposal-dialog';

const postMock = vi.fn();
const visitMock = vi.fn();
let serverErrors: Record<string, string> = {};

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        router: {
            visit: (...args: unknown[]) => visitMock(...args),
            on: () => () => {},
        },
        useHttp: (initial: { description: string }) => {
            const [data, setData] = React.useState(initial);
            const [processing, setProcessing] = React.useState(false);

            return {
                data,
                errors: serverErrors,
                processing,
                setData: (key: string, value: string) =>
                    setData((current) => ({ ...current, [key]: value })),
                reset: () => setData(initial),
                clearErrors: () => {},
                post: async (url: string) => {
                    setProcessing(true);
                    try {
                        return await postMock(url, data);
                    } finally {
                        setProcessing(false);
                    }
                },
            };
        },
    };
});

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'en',
            defaultLocale: 'en',
            messages: {},
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const EDITOR = '/admin/themes/create?source=studio';
const DESCRIPTION = 'warm, for a bakery';

let root: Root;

function Harness() {
    const [isOpen, setIsOpen] = useState(true);

    return <ThemeProposalDialog open={isOpen} onOpenChange={setIsOpen} />;
}

const field = () =>
    document.querySelector<HTMLTextAreaElement>(
        'textarea[name="description"]',
    )!;

const alertTexts = () =>
    Array.from(document.querySelectorAll('[role="alert"]')).map(
        (node) => node.textContent,
    );

async function describeSite(value: string) {
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            window.HTMLTextAreaElement.prototype,
            'value',
        )!.set!.call(field(), value);
        field().dispatchEvent(new Event('input', { bubbles: true }));
    });
}

async function submit() {
    await act(async () => {
        // The pending button is disabled, which takes the focus away.
        document
            .querySelector<HTMLElement>('[role="dialog"] [type="submit"]')!
            .focus();
        document
            .querySelector('[role="dialog"] form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
    });
}

beforeEach(async () => {
    vi.clearAllMocks();
    postMock.mockReset();
    serverErrors = {};
    const container = document.createElement('main');
    document.body.append(container);
    root = createRoot(container);
    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <Harness />
            </I18nProvider>,
        );
    });
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.replaceChildren();
});

describe('theme proposal dialog', () => {
    it('opens the editor with the proposal', async () => {
        postMock.mockResolvedValue({ url: EDITOR });

        await describeSite(DESCRIPTION);
        await submit();

        expect(postMock).toHaveBeenCalledWith('/admin/assistant/theme', {
            description: DESCRIPTION,
        });
        expect(visitMock).toHaveBeenCalledTimes(1);
        expect(visitMock.mock.calls[0][0]).toBe(EDITOR);

        // The editor is loading: a second click would pay for another one.
        await submit();
        expect(postMock).toHaveBeenCalledTimes(1);
    });

    it('asks for a description before sending', async () => {
        await describeSite('   ');
        await submit();

        expect(postMock).not.toHaveBeenCalled();
        expect(field().getAttribute('aria-invalid')).toBe('true');
        expect(document.activeElement).toBe(field());
        expect(document.body.textContent).toContain(
            'admin.themes.proposal.missingText',
        );
    });

    it.each([
        [503, '{}', 'admin.assistant.errors.unavailable'],
        [429, '{"reason":"budget"}', 'admin.assistant.errors.budget'],
    ])('keeps the description after a %i', async (status, data, message) => {
        postMock.mockRejectedValue(
            new HttpResponseError('Failed', { status, data, headers: {} }),
        );

        await describeSite(DESCRIPTION);
        await submit();

        expect(alertTexts()).toContain(message);
        expect(field().value).toBe(DESCRIPTION);
        expect(document.activeElement).toBe(field());
        expect(visitMock).not.toHaveBeenCalled();
    });

    it('shows a refused description at the field', async () => {
        // A 422 resolves without a response; the messages are in `errors`.
        postMock.mockImplementation(async () => {
            serverErrors = { description: 'Describe it differently.' };
        });

        await describeSite(DESCRIPTION);
        await submit();

        expect(field().getAttribute('aria-invalid')).toBe('true');
        expect(document.activeElement).toBe(field());
        expect(document.body.textContent).toContain('Describe it differently.');
        expect(visitMock).not.toHaveBeenCalled();
    });

    it('opens nothing once the list was left', async () => {
        let answer: (value: { url: string }) => void = () => {};
        postMock.mockReturnValue(
            new Promise((resolve) => {
                answer = resolve;
            }),
        );

        await describeSite(DESCRIPTION);
        await submit();
        await act(async () => root.unmount());
        await act(async () => answer({ url: EDITOR }));

        expect(visitMock).not.toHaveBeenCalled();
    });
});
