import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { useCookieConsent } from './cookie-consent';

type FlashListener = (event: Event) => void;

const flashListeners = new Set<FlashListener>();

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (type: string, listener: FlashListener) => {
            if (type !== 'flash') {
                return () => {};
            }

            flashListeners.add(listener);

            return () => flashListeners.delete(listener);
        },
    },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

function consentData(
    overrides: Partial<App.Data.Consent.ConsentData> = {},
): App.Data.Consent.ConsentData {
    return {
        version: 3,
        cookieName: 'cookie_consent',
        lifetimeDays: 365,
        categories: ['analytics'],
        granted: ['analytics'],
        policyUrl: '/privacy-policy',
        title: null,
        description: null,
        plausible: {
            domain: 'example.com',
            scriptUrl: 'https://plausible.io/js/script.js',
        },
        integrations: null,
        ...overrides,
    };
}

function Harness({ consent }: { consent: App.Data.Consent.ConsentData }) {
    useCookieConsent(consent);

    return (
        <>
            <a href="tel:+48123456789">Call</a>
            <a href="mailto:office@example.test">Write</a>
            <a href="/contact">Contact page</a>
        </>
    );
}

async function render(consent: App.Data.Consent.ConsentData) {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(<Harness consent={consent} />);
    });

    return container;
}

function flash(conversion: Record<string, string> | undefined) {
    const event = new CustomEvent('inertia:flash', {
        detail: { flash: conversion ? { conversion } : { toast: {} } },
    });
    flashListeners.forEach((listener) => listener(event));
}

const conversion = {
    event: 'contact_form_submitted',
    id: '0b6f6c1e-2f43-4c1f-9a49-7f7a4f2a9d10',
    form: 'contact',
    locale: 'pl',
};

let plausible: ReturnType<typeof vi.fn>;

beforeEach(() => {
    plausible = vi.fn();
    window.plausible = plausible as unknown as Window['plausible'];
    window.sessionStorage.clear();
    // The consent effect would append the real script; jsdom never runs it.
    document.getElementById('plausible-analytics')?.remove();
});

afterEach(() => {
    act(() => mountedRoots.splice(0).forEach((root) => root.unmount()));
    document.body.innerHTML = '';
    delete window.plausible;
    flashListeners.clear();
});

describe('conversion tracking', () => {
    it('sends one event with technical props for a flashed conversion', async () => {
        await render(consentData());

        flash(conversion);

        expect(plausible).toHaveBeenCalledTimes(1);
        expect(plausible).toHaveBeenCalledWith('contact_form_submitted', {
            props: { form: 'contact', locale: 'pl' },
        });
    });

    it('does not count the same conversion twice', async () => {
        await render(consentData());

        flash(conversion);
        flash(conversion);

        expect(plausible).toHaveBeenCalledTimes(1);
    });

    it('ignores flashes without a conversion', async () => {
        await render(consentData());

        flash(undefined);

        expect(plausible).not.toHaveBeenCalled();
    });

    it('sends nothing without the analytics consent', async () => {
        const container = await render(consentData({ granted: [] }));

        flash(conversion);
        container.querySelector<HTMLAnchorElement>('a[href^="tel:"]')?.click();

        expect(plausible).not.toHaveBeenCalled();
        expect(flashListeners.size).toBe(0);
    });

    it('sends nothing when the visitor has not decided yet', async () => {
        await render(consentData({ granted: null }));

        flash(conversion);

        expect(plausible).not.toHaveBeenCalled();
    });

    it('sends nothing when Plausible is not configured', async () => {
        await render(consentData({ plausible: null }));

        flash(conversion);

        expect(plausible).not.toHaveBeenCalled();
    });

    it('counts tel and mail clicks without the number or address', async () => {
        const container = await render(consentData());

        container.querySelector<HTMLAnchorElement>('a[href^="tel:"]')?.click();
        container
            .querySelector<HTMLAnchorElement>('a[href^="mailto:"]')
            ?.click();
        container
            .querySelector<HTMLAnchorElement>('a[href="/contact"]')
            ?.click();

        expect(plausible.mock.calls).toEqual([
            ['phone_clicked', undefined],
            ['email_clicked', undefined],
        ]);
    });

    it('keeps working when the adapter throws', async () => {
        plausible.mockImplementation(() => {
            throw new Error('blocked by an extension');
        });
        await render(consentData());

        expect(() => flash(conversion)).not.toThrow();
    });

    it('queues events until the Plausible script loads', async () => {
        delete window.plausible;
        await render(consentData());

        flash(conversion);

        expect((window as Window).plausible?.q).toEqual([
            [
                'contact_form_submitted',
                { props: { form: 'contact', locale: 'pl' } },
            ],
        ]);
    });
});
