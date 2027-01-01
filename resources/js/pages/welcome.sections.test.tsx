import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { HomeSections } from '@/components/home/home-sections';
import { hasOverlayOpening } from '@/design-system/compositions';
import { PublicChrome } from '@/design-system/primitives';
import { I18nProvider } from '@/i18n';
import {
    CSS_EXAMPLE,
    CSS_SLOTS,
    CSS_SLOTS_MISSING_ON_PHOTO,
} from './admin/themes/css-slots';

const visual = vi.hoisted(() => ({
    direction: 'default' as
        | 'default'
        | 'editorial'
        | 'industrial'
        | 'professional',
}));

vi.mock('@/hooks/use-visual-direction', () => ({
    useVisualDirection: () => visual.direction,
}));

const shared = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => shared,
    Link: ({
        children,
        href,
        prefetch: _prefetch,
        ...props
    }: {
        children: ReactNode;
        href: string;
        prefetch?: boolean;
        [key: string]: unknown;
    }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { on: () => () => {} },
    useForm: (initial: Record<string, string>) => ({
        data: initial,
        errors: {},
        processing: false,
        setData: () => {},
        reset: () => {},
        submit: () => {},
    }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

type Section = App.Data.Home.HomeSectionData;

const initialPage = {
    props: {
        i18n: {
            area: 'public',
            locale: 'en',
            defaultLocale: 'en',
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
            messages: {
                home: {
                    latestArticlesTitle: 'Latest articles',
                    latestArticlesEmpty: 'No articles yet.',
                    allArticles: 'All articles',
                    allServices: 'All services',
                    readMore: 'Read article: :title',
                    faqEmpty: 'No questions yet.',
                    viewProject: 'View project: :title',
                    priceFrom: 'from :price',
                    priceOnRequest: 'Quote on request',
                    recommended: 'Recommended',
                },
                contact: {
                    title: 'Default contact title',
                    submit: 'Send message',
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

const sections: Section[] = [
    {
        id: 1,
        type: 'hero',
        anchor: 'hero',
        content: {
            eyebrow: 'Eyebrow',
            title: 'Hero title',
            description: 'Hero description',
            primaryAction: { label: 'Write to us', url: '#contact' },
            secondaryAction: null,
            image: null,
            imageAlt: '',
            stats: [],
            variant: null,
        },
    },
    {
        id: 2,
        type: 'features',
        anchor: 'features',
        content: {
            title: 'Features title',
            description: null,
            items: [
                { icon: 'rocket', title: 'Fast', description: 'Very fast' },
            ],
        },
    },
    {
        id: 3,
        type: 'faq',
        anchor: 'faq',
        content: {
            title: 'Questions',
            description: null,
            items: [{ id: 7, question: 'Why?', answer: 'Because.' }],
        },
    },
    {
        id: 4,
        type: 'testimonials',
        anchor: 'testimonials',
        content: {
            title: 'People say',
            items: [{ author: 'Ada', role: 'Engineer', quote: 'Great kit.' }],
            stats: [{ value: '4.9/5', label: 'Average rating' }],
        },
    },
    {
        id: 5,
        type: 'latest_articles',
        anchor: 'latest-articles',
        content: {
            title: 'News',
            items: [
                {
                    title: 'Launch',
                    url: '/articles/launch',
                    excerpt: 'We launched.',
                    publishedAt: null,
                    cover: null,
                    coverAlt: '',
                    tags: [],
                    readingMinutes: null,
                },
            ],
            listUrl: '/articles',
        },
    },
    {
        id: 6,
        type: 'contact',
        anchor: 'contact',
        content: {
            title: 'Talk to us',
            description: null,
            formKey: null,
            showSteps: true,
            steps: [],
            showDetails: false,
        },
    },
    {
        id: 7,
        type: 'cta',
        anchor: 'cta',
        content: {
            title: 'Ready?',
            description: 'Start today.',
            primaryAction: { label: 'Log in', url: '/login' },
            secondaryAction: { label: 'Articles', url: '/articles' },
        },
    },
];

const mountedRoots: Root[] = [];

function render(list: Section[]): Promise<HTMLElement> {
    return renderNode(
        <HomeSections
            sections={list}
            contactForm={{ token: 'token', form: null }}
            fallbackTitle="Starter site"
        />,
    );
}

async function renderNode(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });

    return container;
}

afterEach(async () => {
    visual.direction = 'default';
    shared.props = {};
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('names for the custom css of a theme', () => {
    it('are all on the public pages, and the example styles something', async () => {
        shared.props = { auth: { user: null }, i18n: { alternateUrls: {} } };
        const services: Section = {
            id: 8,
            type: 'services',
            anchor: 'services',
            content: {
                title: 'Services',
                description: null,
                listUrl: '/services',
                items: [
                    {
                        title: 'Audit',
                        url: '/services/audit',
                        summary: 'We look.',
                        cover: null,
                        coverAlt: '',
                        updatedAt: null,
                    },
                ],
            },
        };
        const page = await renderNode(
            <PublicChrome>
                <HomeSections
                    sections={[...sections, services]}
                    contactForm={{ token: 'token', form: null }}
                    fallbackTitle="Starter site"
                />
            </PublicChrome>,
        );

        expect(
            CSS_SLOTS.filter(
                (slot) => page.querySelector(`[data-slot='${slot}']`) === null,
            ),
        ).toEqual([]);
        expect(page.querySelector(CSS_EXAMPLE.split('{')[0])).not.toBeNull();
    });

    it('lose two on a home page that opens with a photo behind the text', async () => {
        shared.props = { auth: { user: null }, i18n: { alternateUrls: {} } };
        const hero = sections[0];
        if (hero.type !== 'hero') {
            throw new Error('Expected the opening fixture to be a hero');
        }
        const image = {
            src: '/cover.jpg',
            srcset: '',
            sources: [],
            width: 900,
            height: 600,
        };
        const opening: Section = {
            ...hero,
            content: { ...hero.content, image, variant: 'overlay' },
        };
        const page = await renderNode(
            <PublicChrome headerOverlay={hasOverlayOpening(opening, 'split')}>
                <HomeSections
                    sections={[opening]}
                    contactForm={{ token: 'token', form: null }}
                    fallbackTitle="Starter site"
                />
            </PublicChrome>,
        );

        expect(page.querySelector('h1')).not.toBeNull();
        expect(
            ['site-header', 'site-logo', 'page-hero', 'site-footer'].filter(
                (slot) => page.querySelector(`[data-slot='${slot}']`) === null,
            ),
        ).toEqual(CSS_SLOTS_MISSING_ON_PHOTO);
    });
});

describe('HomeSections', () => {
    it('overlays the header only on an opening hero with a visible background', () => {
        const first = sections[0];
        if (first.type !== 'hero') {
            throw new Error('Expected the opening fixture to be a hero');
        }
        expect(hasOverlayOpening(undefined, 'overlay')).toBe(false);
        expect(hasOverlayOpening(sections[1], 'overlay')).toBe(false);
        expect(hasOverlayOpening(first, 'overlay')).toBe(false);
        const image = {
            src: '/cover.jpg',
            srcset: '',
            sources: [],
            width: 900,
            height: 600,
        };
        const content = { ...first.content, image };
        expect(hasOverlayOpening({ ...first, content }, 'overlay')).toBe(true);
        expect(
            hasOverlayOpening(
                { ...first, content: { ...content, variant: 'text' } },
                'overlay',
            ),
        ).toBe(false);
        expect(
            hasOverlayOpening(
                { ...first, content: { ...content, variant: 'overlay' } },
                'split',
            ),
        ).toBe(true);
    });

    it('can replace or hide the contact instructions while keeping the form', async () => {
        const content = {
            title: 'Visit',
            description: null,
            formKey: null,
            steps: ['Choose a day', 'Check your email'],
            showSteps: true,
            showDetails: false,
        };
        const visible = await render([
            { id: 1, type: 'contact', anchor: 'contact', content },
        ]);
        expect(visible.textContent).toContain('Check your email');
        const hidden = await render([
            {
                id: 1,
                type: 'contact',
                anchor: 'contact',
                content: { ...content, showSteps: false },
            },
        ]);
        expect(hidden.textContent).not.toContain('Check your email');
        expect(hidden.querySelector('form')).not.toBeNull();
    });

    it('shows the opening hours and the email of the site beside the form', async () => {
        shared.props = {
            site: {
                contact: {
                    email: 'desk@example.com',
                    phone: null,
                    openingHours: [
                        { day: 'monday', opens: '08:00', closes: '18:00' },
                        { day: 'tuesday', opens: '08:00', closes: '18:00' },
                    ],
                },
            },
        };
        const container = await render([
            {
                id: 1,
                type: 'contact',
                anchor: 'contact',
                content: {
                    title: 'Visit',
                    description: null,
                    formKey: null,
                    steps: [],
                    showSteps: false,
                    showDetails: true,
                },
            },
        ]);

        expect(container.textContent).toContain('08:00–18:00');
        expect(
            container.querySelector('a[href="mailto:desk@example.com"]'),
        ).not.toBeNull();
        expect(container.querySelector('form')).not.toBeNull();
    });

    it('renders a price list whose items link to their services', async () => {
        const container = await render([
            {
                id: 1,
                type: 'pricing',
                anchor: 'pricing',
                content: {
                    title: 'Prices',
                    description: null,
                    note: null,
                    layout: 'list',
                    items: [
                        {
                            name: 'Filling',
                            priceMinor: 28000,
                            currency: 'PLN',
                            priceFrom: true,
                            period: '45 min',
                            description: null,
                            features: ['Anaesthetic included'],
                            highlighted: false,
                            action: { label: 'Book a visit', url: '/visit' },
                            serviceUrl: '/services/fillings',
                        },
                        {
                            name: 'X-ray',
                            priceMinor: null,
                            currency: 'PLN',
                            priceFrom: false,
                            period: null,
                            description: null,
                            features: [],
                            highlighted: false,
                            action: null,
                            serviceUrl: null,
                        },
                    ],
                },
            },
        ]);

        const rows = container.querySelectorAll('#pricing ul > li');
        expect(rows).toHaveLength(2);
        const first = (rows[0].textContent ?? '').replace(/\u00a0/g, ' ');
        expect(first).toContain('from PLN 280');
        expect(first).toContain('45 min');
        expect(first).toContain('Anaesthetic included');
        expect(rows[0].querySelector('a')?.getAttribute('href')).toBe(
            '/services/fillings',
        );
        expect(rows[0].querySelector('a[href="/visit"]')?.textContent).toBe(
            'Book a visit',
        );
        expect(
            rows[0]
                .querySelector('a[href="/visit"]')
                ?.getAttribute('aria-label'),
        ).toBe('Book a visit — Filling');
        expect(rows[1].querySelector('a')).toBeNull();
        expect(rows[1].textContent).toContain('Quote on request');
    });

    it('offers the prices from the features only when they come further down', async () => {
        const features = sections.find(({ type }) => type === 'features');
        const pricing = {
            id: 90,
            type: 'pricing',
            anchor: 'pricing',
            content: {
                title: 'Prices',
                description: null,
                note: null,
                layout: 'list',
                items: [],
            },
        } satisfies Section;
        if (!features) {
            throw new Error('Expected a features fixture');
        }

        const before = await render([features, pricing]);
        expect(before.querySelector('a[href="#pricing"]')).not.toBeNull();
        const after = await render([pricing, features]);
        expect(after.querySelector('a[href="#pricing"]')).toBeNull();
    });

    it('renders every section type in the given order under its fixed anchor', async () => {
        const container = await render(sections);

        expect(
            Array.from(container.children).map((element) => element.id),
        ).toEqual([
            'hero',
            'features',
            'faq',
            'testimonials',
            'latest-articles',
            'contact',
            'cta',
        ]);

        const text = container.textContent ?? '';
        for (const expected of [
            'Hero title',
            'Features title',
            'Very fast',
            'Why?',
            'Great kit.',
            'Engineer',
            '4.9/5',
            'Average rating',
            'Launch',
            'Talk to us',
            'Ready?',
        ]) {
            expect(text).toContain(expected);
        }
        expect(container.querySelectorAll('h1')).toHaveLength(1);
        expect(container.querySelector('h1')?.textContent).toBe('Hero title');
        expect(text).not.toContain('Starter site');
        expect(text).not.toContain('Default contact title');
    });

    it('links actions and articles to the URLs resolved by the server', async () => {
        const container = await render(sections);
        const hrefs = Array.from(container.querySelectorAll('a')).map((link) =>
            link.getAttribute('href'),
        );

        expect(hrefs).toEqual(
            expect.arrayContaining([
                '#contact',
                '/articles/launch',
                '/articles',
                '/login',
            ]),
        );
        expect(
            container.querySelector('a[href="/articles/launch"]')?.textContent,
        ).toBe('Launch');
    });

    it('shows empty states for sections without data and nothing without sections', async () => {
        const container = await render([
            {
                id: 3,
                type: 'faq',
                anchor: 'faq',
                content: { title: null, description: null, items: [] },
            },
            {
                id: 5,
                type: 'latest_articles',
                anchor: 'latest-articles',
                content: { title: null, items: [], listUrl: '/articles' },
            },
        ]);

        expect(container.textContent).toContain('No questions yet.');
        expect(container.textContent).toContain('No articles yet.');
        expect(
            Array.from(container.querySelectorAll('h2')).map(
                (heading) => heading.textContent,
            ),
        ).toContain('Latest articles');

        const empty = await render([]);
        expect(empty.textContent).toBe('Starter site');
        expect(empty.querySelectorAll('[id]')).toHaveLength(0);
    });

    it('renders exactly one h1 with the site name when there is no hero', async () => {
        for (const list of [[], sections.filter((s) => s.type !== 'hero')]) {
            const container = await render(list);
            const headings = container.querySelectorAll('h1');

            expect(headings).toHaveLength(1);
            expect(headings[0].textContent).toBe('Starter site');
        }
    });

    it('promotes a lone secondary action to the main action of the section', async () => {
        const container = await render([
            {
                id: 8,
                type: 'cta',
                anchor: 'cta',
                content: {
                    title: 'Ready?',
                    description: null,
                    primaryAction: null,
                    secondaryAction: {
                        label: 'Open admin panel',
                        url: '/admin',
                    },
                },
            },
        ]);

        const actions = container.querySelectorAll('#cta a');
        expect(actions).toHaveLength(1);
        expect(actions[0].textContent).toBe('Open admin panel');
        expect(actions[0].className).toContain('bg-primary');
    });

    it('keeps both actions with the secondary one styled apart', async () => {
        const container = await render([sections[6]]);

        const [main, extra] = Array.from(container.querySelectorAll('#cta a'));
        expect(main.textContent).toBe('Log in');
        expect(main.className).toContain('bg-primary');
        expect(extra.textContent).toBe('Articles');
        expect(extra.className).not.toContain('bg-primary');
    });

    it('renders the hero image eagerly beside the copy and its figures below', async () => {
        const container = await render([
            {
                ...sections[0],
                type: 'hero',
                content: {
                    eyebrow: null,
                    title: 'Hero title',
                    description: null,
                    primaryAction: null,
                    secondaryAction: null,
                    image: {
                        sources: [],
                        src: '/media/hero.jpg',
                        srcset: '/media/hero.jpg 1200w',
                        width: 1200,
                        height: 800,
                    },
                    imageAlt: 'Our studio',
                    stats: [{ value: '300+', label: 'Projects' }],
                    variant: null,
                },
            },
        ]);

        const image = container.querySelector('#hero img');
        expect(image?.getAttribute('alt')).toBe('Our studio');
        expect(image?.getAttribute('loading')).toBe('eager');
        expect(container.querySelector('#hero dl dt')?.textContent).toBe(
            'Projects',
        );
        // The counting figure keeps its final value readable to assistive technology.
        expect(container.querySelector('#hero dl dd')?.textContent).toContain(
            '300+',
        );
    });

    it('lays the hero photo full-bleed under the copy in the editorial direction', async () => {
        visual.direction = 'editorial';
        const container = await render([
            {
                ...sections[0],
                type: 'hero',
                content: {
                    eyebrow: null,
                    title: 'Hero title',
                    description: null,
                    primaryAction: null,
                    secondaryAction: null,
                    image: {
                        sources: [],
                        src: '/media/hero.jpg',
                        srcset: '/media/hero.jpg 1200w',
                        width: 1200,
                        height: 800,
                    },
                    imageAlt: 'Our studio',
                    stats: [],
                    variant: null,
                },
            },
        ]);

        const hero = container.querySelector('#hero section');
        expect(hero?.getAttribute('data-tone')).toBe('inverted');
        expect(hero?.querySelector('h1')?.textContent).toBe('Hero title');
        expect(hero?.querySelector('img')?.getAttribute('loading')).toBe(
            'eager',
        );
    });

    it.each([
        {
            variant: 'portrait',
            image: true,
            displayedLayout: 'portrait',
            hasImage: true,
        },
        {
            variant: 'overlay',
            image: false,
            displayedLayout: 'split',
            hasImage: false,
        },
        {
            variant: 'text',
            image: true,
            displayedLayout: 'text',
            hasImage: false,
        },
    ] as const)(
        'applies $variant over the editorial default and renders $displayedLayout',
        async ({ variant, image, displayedLayout, hasImage }) => {
            visual.direction = 'editorial';
            const container = await render([
                {
                    id: 1,
                    type: 'hero',
                    anchor: 'hero',
                    content: {
                        eyebrow: null,
                        title: 'Hero title',
                        description: null,
                        primaryAction: { label: 'Contact', url: '#contact' },
                        secondaryAction: null,
                        image: image
                            ? {
                                  sources: [],
                                  src: '/media/hero.jpg',
                                  srcset: '',
                                  width: 1200,
                                  height: 800,
                              }
                            : null,
                        variant,
                        imageAlt: 'Our studio',
                        stats: [],
                    },
                },
            ]);

            const hero = container.querySelector(
                `#hero > [data-hero-variant="${displayedLayout}"]`,
            );
            expect(hero?.querySelector('h1')?.textContent).toBe('Hero title');
            expect(hero?.querySelector('a')?.getAttribute('href')).toBe(
                '#contact',
            );
            expect(Boolean(hero?.querySelector('img'))).toBe(hasImage);
            expect(hero?.querySelector('[data-tone="inverted"]')).toBeNull();
        },
    );

    it('renders portfolio projects with category, thumbnail and an external link', async () => {
        const container = await render([
            {
                id: 9,
                type: 'portfolio',
                anchor: 'portfolio',
                content: {
                    title: 'Our work',
                    description: null,
                    items: [
                        {
                            title: 'Shop',
                            category: 'E-commerce',
                            description: 'Online store',
                            image: {
                                sources: [],
                                src: '/media/shop.jpg',
                                srcset: '/media/shop.jpg 800w',
                                width: 800,
                                height: 450,
                            },
                            imageAlt: 'Shop home page',
                            url: 'https://shop.example.com',
                            external: true,
                        },
                        {
                            title: 'Logo',
                            category: null,
                            description: null,
                            image: null,
                            imageAlt: '',
                            url: null,
                            external: true,
                        },
                    ],
                },
            },
        ]);

        const section = container.querySelector('#portfolio');
        expect(section?.querySelector('h2')?.textContent).toBe('Our work');
        expect(
            Array.from(section?.querySelectorAll('h3') ?? []).map(
                (heading) => heading.textContent,
            ),
        ).toEqual(['Shop', 'Logo']);
        const link = section?.querySelector('a');
        expect(link?.getAttribute('href')).toBe('https://shop.example.com');
        expect(link?.getAttribute('target')).toBe('_blank');
        expect(link?.getAttribute('rel')).toBe('noopener noreferrer');
        expect(section?.querySelectorAll('img')).toHaveLength(1);
        expect(section?.querySelector('img')?.getAttribute('alt')).toBe(
            'Shop home page',
        );
        expect(section?.textContent).toContain('E-commerce');
    });

    it('renders switcher views with the first one chosen', async () => {
        const view = { image: null, imageAlt: '', action: null };
        const container = await render([
            {
                id: 20,
                type: 'switcher',
                anchor: 'switcher',
                content: {
                    title: 'Rooms',
                    description: null,
                    items: [
                        {
                            ...view,
                            label: 'Living',
                            title: 'Living room',
                            text: 'South facing.',
                            action: { label: 'Ask us', url: '#contact' },
                        },
                        {
                            ...view,
                            label: 'Bath',
                            title: 'Bathroom',
                            text: 'Stone and oak.',
                        },
                    ],
                },
            },
        ]);

        const section = container.querySelector('#switcher');
        expect(section?.querySelector('legend')?.textContent).toBe('Rooms');
        expect(
            [...(section?.querySelectorAll('h3') ?? [])].map(
                (heading) => heading.textContent,
            ),
        ).toEqual(['Living room', 'Bathroom']);
        expect(section?.querySelector('a')?.getAttribute('href')).toBe(
            '#contact',
        );

        const radios = [
            ...(section?.querySelectorAll<HTMLInputElement>(
                'input[type="radio"]',
            ) ?? []),
        ];
        await act(async () => radios[1].click());
        expect(radios.map((radio) => radio.checked)).toEqual([false, true]);
    });

    it('renders team members with a square photo, role and skills', async () => {
        const container = await render([
            {
                id: 10,
                type: 'team',
                anchor: 'team',
                content: {
                    title: 'Team',
                    description: null,
                    items: [
                        {
                            name: 'Ada Example',
                            role: 'Developer',
                            bio: 'Builds things.',
                            photo: {
                                sources: [],
                                src: '/media/ada.jpg',
                                srcset: '/media/ada.jpg 600w',
                                width: 600,
                                height: 600,
                            },
                            photoAlt: 'Ada smiling',
                            skills: ['Laravel', 'React'],
                        },
                    ],
                },
            },
        ]);

        const section = container.querySelector('#team');
        expect(section?.querySelector('h3')?.textContent).toBe('Ada Example');
        expect(section?.querySelector('img')?.getAttribute('alt')).toBe(
            'Ada smiling',
        );
        expect(section?.querySelector('.aspect-square img')).not.toBeNull();
        expect(section?.textContent).toContain('Developer');
        expect(section?.textContent).toContain('Laravel');
        expect(section?.textContent).toContain('React');
    });

    it('renders pricing plans with formatted prices, scope and actions', async () => {
        const plan = {
            period: null,
            description: null,
            features: [],
            highlighted: false,
            action: null,
            currency: 'PLN',
            priceFrom: false,
            serviceUrl: null,
        };
        const container = await render([
            {
                id: 11,
                type: 'pricing',
                anchor: 'pricing',
                content: {
                    title: 'Pricing',
                    description: null,
                    note: 'Prices are net.',
                    layout: 'cards',
                    items: [
                        {
                            ...plan,
                            name: 'Business card',
                            priceMinor: 290000,
                            priceFrom: true,
                            features: ['Up to 5 pages', 'Contact form'],
                            highlighted: true,
                            action: {
                                label: 'Ask for a quote',
                                url: '#contact',
                            },
                        },
                        { ...plan, name: 'Logo', priceMinor: 49950 },
                        { ...plan, name: 'Shop', priceMinor: null },
                    ],
                },
            },
        ]);

        const section = container.querySelector('#pricing');
        // Intl separates the currency with a no-break space.
        const text = (section?.textContent ?? '').replace(/\u00a0/g, ' ');
        expect(text).toContain('from PLN 2,900');
        expect(text).toContain('PLN 499.50');
        expect(text).toContain('Quote on request');
        expect(text).toContain('Recommended');
        expect(text).toContain('Prices are net.');
        expect(
            Array.from(section?.querySelectorAll('ul li') ?? []).map(
                (item) => item.textContent,
            ),
        ).toEqual(['Up to 5 pages', 'Contact form']);
        expect(section?.querySelector('a')?.getAttribute('href')).toBe(
            '#contact',
        );
        expect(section?.querySelectorAll('a')).toHaveLength(1);
    });

    describe('services', () => {
        const services: Section = {
            id: 12,
            type: 'services',
            anchor: 'services',
            content: {
                title: 'What we do',
                description: 'Everything for your site.',
                listUrl: '/services',
                items: [
                    {
                        title: 'Design',
                        summary: 'Look and feel.',
                        url: '/services/design',
                        updatedAt: '2026-01-02T00:00:00+00:00',
                        cover: null,
                        coverAlt: '',
                    },
                    {
                        title: 'Hosting',
                        summary: null,
                        url: '/services/hosting',
                        updatedAt: null,
                        cover: null,
                        coverAlt: '',
                    },
                ],
            },
        };

        it('links to every service and to the full list, without the update date', async () => {
            const container = await render([services]);

            const section = container.querySelector('#services');
            expect(section?.querySelector('h2')?.textContent).toBe(
                'What we do',
            );
            expect(
                Array.from(section?.querySelectorAll('h3') ?? []).map(
                    (heading) => heading.textContent,
                ),
            ).toEqual(['Design', 'Hosting']);
            const hrefs = Array.from(section?.querySelectorAll('a') ?? []).map(
                (link) => link.getAttribute('href'),
            );
            expect(hrefs).toContain('/services/design');
            expect(hrefs).toContain('/services/hosting');
            expect(hrefs).toContain('/services');
            expect(section?.textContent).toContain('All services');
            expect(section?.textContent).not.toContain('2026');
        });

        it('says the description once beside the numbered list', async () => {
            visual.direction = 'professional';
            const container = await render([services]);

            const section = container.querySelector('#services');
            const text = section?.textContent ?? '';
            expect(text.split('Everything for your site.')).toHaveLength(2);
            expect(section?.querySelectorAll('h3')).toHaveLength(2);
        });
    });
});
