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

type Listener = () => void;

const navigateListeners = new Set<Listener>();

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (type: string, listener: Listener) => {
            if (type !== 'navigate') {
                return () => {};
            }

            navigateListeners.add(listener);

            return () => navigateListeners.delete(listener);
        },
    },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

type Consent = App.Data.Consent.ConsentData;
type Category = App.Enums.ConsentCategory;

const mountedRoots: Root[] = [];

function consentData(
    granted: Category[] | null,
    integrations: Partial<App.Data.Consent.MarketingIntegrationsData>,
): Consent {
    return {
        version: 3,
        cookieName: 'cookie_consent',
        lifetimeDays: 365,
        categories: ['analytics', 'marketing'],
        granted,
        policyUrl: '/privacy-policy',
        title: null,
        description: null,
        plausible: null,
        integrations: {
            ga4Id: null,
            gtmId: null,
            metaPixelId: null,
            chatProvider: null,
            chatWidgetId: null,
            ...integrations,
        },
    };
}

/** A fresh module per test: the consent signal state lives in the module. */
async function mount(consent: Consent) {
    const { useCookieConsent } = await import('./cookie-consent');
    let save: (granted: Category[]) => void = () => {};

    function Harness() {
        save = useCookieConsent(consent).save;

        return null;
    }

    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(<Harness />);
    });

    return {
        save: async (granted: Category[]) => {
            await act(async () => save(granted));
        },
    };
}

function consentCommands(): unknown[][] {
    return (window.dataLayer ?? [])
        .map((entry) => Array.from(entry as ArrayLike<unknown>))
        .filter((entry) => entry[0] === 'consent');
}

beforeEach(() => {
    vi.resetModules();
});

afterEach(() => {
    act(() => mountedRoots.splice(0).forEach((root) => root.unmount()));
    document.head.innerHTML = '';
    document.body.innerHTML = '';
    delete window.dataLayer;
    delete window.gtag;
    delete window.fbq;
    navigateListeners.clear();
    window.history.replaceState(null, '', '/');
});

describe('Google Consent Mode v2', () => {
    it('sets the default before GA4 loads, with advertising denied for analytics only', async () => {
        await mount(consentData(['analytics'], { ga4Id: 'G-TEST' }));

        const first = Array.from(window.dataLayer?.[0] as ArrayLike<unknown>);

        expect(first).toEqual([
            'consent',
            'default',
            {
                analytics_storage: 'granted',
                ad_storage: 'denied',
                ad_user_data: 'denied',
                ad_personalization: 'denied',
            },
        ]);
        expect(document.getElementById('ga4-analytics')).not.toBeNull();
    });

    it('updates the signals when marketing is granted later', async () => {
        const { save } = await mount(
            consentData(['analytics'], { gtmId: 'GTM-TEST' }),
        );

        await save(['analytics', 'marketing']);

        expect(consentCommands()).toEqual([
            ['consent', 'default', expect.anything()],
            [
                'consent',
                'update',
                {
                    analytics_storage: 'granted',
                    ad_storage: 'granted',
                    ad_user_data: 'granted',
                    ad_personalization: 'granted',
                },
            ],
        ]);
    });

    it('loads no Google tag and sends nothing without the analytics consent', async () => {
        await mount(consentData([], { ga4Id: 'G-TEST', gtmId: 'GTM-TEST' }));

        expect(window.dataLayer).toBeUndefined();
        expect(document.getElementById('ga4-analytics')).toBeNull();
        expect(document.getElementById('gtm-analytics')).toBeNull();
    });
});

describe('Meta Pixel page views', () => {
    it('reports a visit to another page once and ignores the current one', async () => {
        await mount(consentData(['marketing'], { metaPixelId: '123' }));
        const fbq = vi.fn();
        window.fbq = fbq as unknown as Window['fbq'];

        navigateListeners.forEach((listener) => listener());
        expect(fbq).not.toHaveBeenCalled();

        window.history.pushState(null, '', '/articles');
        navigateListeners.forEach((listener) => listener());
        navigateListeners.forEach((listener) => listener());

        expect(fbq).toHaveBeenCalledTimes(1);
        expect(fbq).toHaveBeenCalledWith('track', 'PageView');
    });

    it('does not listen without the marketing consent', async () => {
        await mount(consentData(['analytics'], { metaPixelId: '123' }));

        expect(navigateListeners.size).toBe(0);
    });
});
