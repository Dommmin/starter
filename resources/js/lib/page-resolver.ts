import type { ResolvedComponent } from '@inertiajs/react';
import type { ComponentType, ReactNode } from 'react';
import { preloadMarkdownContent } from '@/design-system/primitives/markdown-renderer';
import ContactModalLayout from '@/layouts/contact-modal-layout';

type PageModule = { default: ResolvedComponent };
type LayoutComponent = ComponentType<{ children: ReactNode }>;
type LayoutGroup = 'none' | 'auth' | 'settings' | 'admin';

/**
 * Page modules, lazy-loaded per visit. Tests colocated with pages
 * (`*.test.tsx`) are excluded so they never reach the client or SSR bundle;
 * design-system showcase sections are modules of their page, not pages.
 */
const pages = import.meta.glob<PageModule>([
    '../pages/**/*.tsx',
    '!../pages/**/*.test.tsx',
    '!../pages/admin/design-system/sections/**',
    '!../pages/design-system/sections/**',
]);

/**
 * Layouts are split out of the entry chunk: public pages (welcome, CMS pages,
 * errors) do not download the admin shell. A layout is loaded before its page
 * resolves, so `resolveLayout` can stay synchronous for Inertia.
 */
const layoutLoaders: Record<
    Exclude<LayoutGroup, 'none'>,
    () => Promise<LayoutComponent[]>
> = {
    auth: async () => [(await import('@/layouts/auth-layout')).default],
    settings: async () => {
        const [publicLayout, settings] = await Promise.all([
            import('@/layouts/public-layout'),
            import('@/layouts/settings/layout'),
        ]);

        return [publicLayout.default, settings.default];
    },
    admin: async () => [(await import('@/layouts/admin-layout')).default],
};

const loadedLayouts = new Map<LayoutGroup, LayoutComponent[]>();

/**
 * Every page belongs to an explicit group. An unknown prefix fails fast so a
 * new page area cannot silently render without its frame; add the prefix here
 * (and to `surfaceFor`/app.blade.php when it needs a surface).
 */
function layoutGroup(name: string): LayoutGroup {
    switch (true) {
        case name === 'welcome':
        case name.startsWith('pages/'):
        case name.startsWith('articles/'):
        // Pages behind the links of newsletter mails.
        case name.startsWith('newsletter/'):
        // Public pages of the materials offered for a sign-up.
        case name.startsWith('lead-magnets/'):
        // Public pages of generated modules (`app:make-resource --public`).
        case name.startsWith('public/'):
        case name.startsWith('errors/'):
        case name.startsWith('design-system/'):
            return 'none';
        case name.startsWith('auth/'):
            return 'auth';
        case name.startsWith('settings/'):
            return 'settings';
        case name.startsWith('admin/'):
            return 'admin';
        default:
            throw new Error(`No layout group for page: ${name}`);
    }
}

/**
 * Visual surface of a page. Only the admin panel uses the admin surface;
 * account settings live in the public frame. app.blade.php renders the same decision on <html> for the first
 * response, `syncSurface` keeps it current across Inertia visits.
 */
export function surfaceFor(name: string): 'admin' | null {
    const group = layoutGroup(name);

    return group === 'admin' ? 'admin' : null;
}

/**
 * Keeps the document in step with the page across Inertia visits: the surface
 * and, on public pages only, the composition of the theme (`data-direction`).
 * The custom CSS of the theme is on where the server says so
 * (`App\Themes\CustomCssPages`) and never in the panel, whose documents do
 * not hold it anyway. app.blade.php renders the same decision for the first
 * response. Every argument is required: one left out by mistake would switch
 * the composition or the CSS off without a failing test.
 */
export function syncSurface(
    name: string,
    direction: string | undefined,
    appliesCustomCss: boolean | undefined,
): void {
    const surface = surfaceFor(name);
    const root = document.documentElement;

    if (surface) {
        root.dataset.surface = surface;
    } else {
        delete root.dataset.surface;
    }

    if (
        surface === null &&
        direction !== undefined &&
        direction !== 'default'
    ) {
        root.dataset.direction = direction;
    } else {
        delete root.dataset.direction;
    }

    const customCss = document.querySelector<HTMLStyleElement>(
        'style#theme-custom-css',
    );

    if (customCss) {
        customCss.media =
            surface === null && appliesCustomCss ? 'all' : 'not all';
    }
}

/**
 * A page whose props carry a markdown body needs the markdown renderer
 * before it renders (SSR and hydration); see `preloadMarkdownContent`.
 */
function hasMarkdownBody(page?: { props?: Record<string, unknown> }): boolean {
    const body = page?.props?.bodyMarkdown;

    return typeof body === 'string' && body.trim() !== '';
}

export async function loadPage(
    name: string,
    page?: { props?: Record<string, unknown> },
): Promise<ResolvedComponent> {
    const importPage = pages[`../pages/${name}.tsx`];

    if (!importPage) {
        throw new Error(`Page not found: ${name}`);
    }

    const group = layoutGroup(name);
    const [module, layouts] = await Promise.all([
        importPage(),
        group === 'none' || loadedLayouts.has(group)
            ? Promise.resolve(null)
            : layoutLoaders[group](),
        hasMarkdownBody(page) ? preloadMarkdownContent() : Promise.resolve(),
    ]);

    if (layouts) {
        loadedLayouts.set(group, layouts);
    }

    return module.default;
}

export function resolveLayout(
    name: string,
): LayoutComponent | LayoutComponent[] | null {
    const group = layoutGroup(name);

    // Public pages render their own frame; the layout only adds the contact dialog.
    if (group === 'none') {
        return ContactModalLayout;
    }

    const layouts = loadedLayouts.get(group);

    if (!layouts) {
        throw new Error(`Layout for page ${name} was not loaded.`);
    }

    return layouts.length === 1 ? layouts[0] : layouts;
}
