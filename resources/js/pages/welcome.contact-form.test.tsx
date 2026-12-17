import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { ContactForm } from '@/components/contact-form';
import { I18nProvider } from '@/i18n';

type Fields = {
    name: string;
    email: string;
    message: string;
    website: string;
    form_token: string;
    form: string | null;
    fields: Record<string, string | boolean>;
    source?: { page: string };
};

type SubmitOptions = {
    onSuccess?: () => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    onNetworkError?: () => boolean | void;
};

const submitMock =
    vi.fn<
        (route: { url: string }, options: SubmitOptions, data: Fields) => void
    >();
let formErrors: Partial<Record<keyof Fields, string>> = {};

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        router: { on: () => () => {} },
        usePage: () => ({ props: {} }),
        useForm: (initial: Fields) => {
            const [data, setDataState] = useState(initial);
            let transform = (current: Fields) => current;

            return {
                data,
                errors: formErrors,
                processing: false,
                setData: (
                    keyOrUpdater: keyof Fields | ((data: Fields) => Fields),
                    value?: string,
                ) =>
                    setDataState((current) =>
                        typeof keyOrUpdater === 'function'
                            ? keyOrUpdater(current)
                            : { ...current, [keyOrUpdater]: value },
                    ),
                reset: () => setDataState(initial),
                transform: (callback: (current: Fields) => Fields) => {
                    transform = callback;
                },
                submit: (route: { url: string }, options: SubmitOptions) =>
                    submitMock(route, options, transform(data)),
            };
        },
    };
});

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

function initialPage(locale: string): Page<PageProps & SharedPageProps> {
    return {
        component: 'welcome',
        url: '/',
        version: null,
        props: {
            i18n: {
                area: 'public',
                locale,
                defaultLocale: 'en',
                fallback: 'en',
                dir: 'ltr',
                availableLocales: [],
                messages: {
                    contact: {
                        title: 'Contact us',
                        submit: 'Send message',
                        tooManyAttempts: 'Too many messages.',
                        genericError: 'Could not send.',
                        successTitle: 'Message received',
                        errorSummaryTitle: 'Fix these',
                        fields: {
                            name: 'Name',
                            email: 'Email',
                            message: 'Message',
                        },
                    },
                },
            },
        },
    } as unknown as Page<PageProps & SharedPageProps>;
}

async function render(node: ReactNode, locale = 'en'): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage(locale)}>
                {node}
            </I18nProvider>,
        );
    });

    return container;
}

async function submitForm(container: HTMLElement) {
    await act(async () => {
        container
            .querySelector('form')
            ?.dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
    });
}

function lastOptions(): SubmitOptions {
    return submitMock.mock.calls.at(-1)?.[1] ?? {};
}

beforeEach(() => {
    formErrors = {};
    submitMock.mockReset();
});

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

// The extra fields are a lazy chunk; load it once up front so a slow
// transform under load never races the polling below.
beforeAll(async () => {
    await import('@/design-system/primitives/contact-extra-fields');
});

describe('ContactForm', () => {
    it('posts to the contact route of the current locale with the form token', async () => {
        const container = await render(
            <ContactForm contactForm={{ token: 'signed-token', form: null }} />,
            'de',
        );

        await submitForm(container);

        expect(submitMock).toHaveBeenCalledTimes(1);
        expect(submitMock.mock.calls[0][0].url).toBe('/de/contact-messages');
        expect(
            container
                .querySelector('input[name="website"]')
                ?.closest('[aria-hidden="true"]'),
        ).not.toBeNull();
    });

    it('uses the unprefixed route in the default locale', async () => {
        const container = await render(
            <ContactForm contactForm={{ token: 'signed-token', form: null }} />,
        );

        await submitForm(container);

        expect(submitMock.mock.calls[0][0].url).toBe('/contact-messages');
    });

    it('shows a rate limit alert instead of the error modal on 429', async () => {
        const container = await render(
            <ContactForm contactForm={{ token: 'signed-token', form: null }} />,
        );
        await submitForm(container);

        let handled: boolean | void = undefined;
        await act(async () => {
            handled = lastOptions().onHttpException?.({ status: 429 });
        });

        expect(handled).toBe(false);
        expect(
            container.querySelector('[role="alert"]')?.textContent,
        ).toContain('Too many messages.');
    });

    it('replaces the form with a success message after submission', async () => {
        const container = await render(
            <ContactForm contactForm={{ token: 'signed-token', form: null }} />,
        );
        await submitForm(container);

        await act(async () => {
            lastOptions().onSuccess?.();
        });

        expect(container.querySelector('form')).toBeNull();
        expect(container.textContent).toContain('Message received');
    });

    it('maps backend validation errors to fields and the error summary', async () => {
        formErrors = { email: 'The email must be valid.' };
        const container = await render(
            <ContactForm contactForm={{ token: 'signed-token', form: null }} />,
        );

        const summary = container.querySelector('[role="alert"]');
        expect(summary?.textContent).toContain('The email must be valid.');
        expect(document.activeElement).toBe(
            container.querySelector('input[name="email"]'),
        );
    });

    it('shows an expired form token as a form-level error', async () => {
        formErrors = { form_token: 'This form has expired.' };
        const container = await render(
            <ContactForm contactForm={{ token: 'signed-token', form: null }} />,
        );

        expect(container.textContent).toContain('This form has expired.');
    });

    it('applies a configured rule to the service selected in the link', async () => {
        window.history.replaceState({}, '', '/#service=group');
        try {
            const container = await render(
                <ContactForm
                    contactForm={{
                        token: 'signed-token',
                        form: {
                            key: 'event',
                            title: 'Book an event',
                            configuration: {
                                order: [
                                    'questions',
                                    'name',
                                    'email',
                                    'message',
                                ],
                                rules: [
                                    {
                                        source: 'service',
                                        value: 'group',
                                        target: 'room',
                                        selection: 'large',
                                    },
                                ],
                            },
                            fields: [
                                {
                                    key: 'service',
                                    type: 'select',
                                    label: 'Service',
                                    required: true,
                                    options: [
                                        { value: 'group', label: 'Group' },
                                    ],
                                },
                                {
                                    key: 'room',
                                    type: 'select',
                                    label: 'Room',
                                    required: true,
                                    options: [
                                        { value: 'small', label: 'Small' },
                                        { value: 'large', label: 'Large' },
                                    ],
                                },
                            ],
                        },
                    }}
                />,
            );

            await submitForm(container);
            expect(submitMock.mock.lastCall?.[2].fields).toEqual({
                service: 'group',
                room: 'large',
            });
        } finally {
            window.history.replaceState({}, '', '/');
        }
    });

    it('sends the form key and the extra values of a configured form', async () => {
        const container = await render(
            <ContactForm
                contactForm={{
                    token: 'signed-token',
                    form: {
                        key: 'quote',
                        configuration: null,
                        title: 'Request a quote',
                        fields: [
                            {
                                key: 'deadline',
                                type: 'text',
                                label: 'Deadline',
                                required: false,
                                options: [],
                            },
                        ],
                    },
                }}
            />,
        );

        let input: HTMLInputElement | null = null;
        for (let attempt = 0; attempt < 50 && input === null; attempt++) {
            await act(async () => {
                await new Promise((resolve) => setTimeout(resolve, 10));
            });
            input = container.querySelector<HTMLInputElement>(
                'input[name="fields[deadline]"]',
            );
        }

        await act(async () => {
            Object.getOwnPropertyDescriptor(
                window.HTMLInputElement.prototype,
                'value',
            )!.set!.call(input, 'March');
            input?.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await submitForm(container);

        const data = submitMock.mock.calls[0][2];
        expect(data.form).toBe('quote');
        expect(data.source?.page).toBe(window.location.pathname);
        expect(data.fields).toEqual({ deadline: 'March' });
    });
});
