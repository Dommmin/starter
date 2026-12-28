// @vitest-environment node
import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { renderToString } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminThemesCreate from './create';
import AdminThemesEdit from './edit';
import AdminThemesIndex from './index';
import colors from './theme-form.fixture.json';
import { perMode } from './theme-overrides';

type Editor = App.Data.Admin.Themes.ThemeEditorData;

const settings: App.Data.Admin.Themes.ThemeSettingsData = {
    primary: colors.saved,
    background: null,
    text: null,
    layout: null,
    headingFont: null,
    bodyFont: null,
    radius: null,
    effect: null,
};

const editor: Editor = {
    theme: {
        id: 7,
        slug: 'custom-a1b2c3d4',
        name: 'Bakery',
        settings,
        version: 'v1',
        isActive: false,
        hasReservedSettings: false,
        advanced: {
            overrides: perMode(() => ({ '--border': colors.override })),
            customCss: 'main h1 { letter-spacing: 0; }',
        },
    },
    source: null,
    draft: null,
    base: {
        slug: 'studio',
        name: 'Studio',
        colors: colors.base,
        effect: null,
        layout: 'default',
    },
    options: { fonts: [], radii: [], effects: [], layouts: [] },
    previewSlug: 'custom-a1b2c3d4',
    can: { update: true, delete: true, copy: true },
    advanced: {
        groups: [{ id: 'lines', tokens: ['--border'] }],
        colors: perMode(() => ({ '--border': colors.calculated })),
    },
};

const newTheme: Editor = {
    ...editor,
    theme: null,
    source: {
        slug: 'studio',
        name: 'Studio',
        settings,
        hasReservedSettings: false,
        advanced: null,
    },
};

const list: App.Data.Admin.Themes.ThemeIndexData = {
    items: [
        {
            id: 7,
            slug: 'custom-a1b2c3d4',
            name: 'Bakery',
            baseName: 'Studio',
            effect: null,
            isActive: false,
            isWorking: true,
            hasReservedSettings: false,
            can: { update: true, delete: true, copy: true },
        },
    ],
    can: { create: true, suggest: true },
};

/** The page as the SSR server renders it, without the frame of the panel. */
async function renderOnServer(
    component: ResolvedComponent,
    props: object,
): Promise<string> {
    const page = {
        component: 'page',
        url: '/admin/themes',
        version: null,
        props: {
            errors: {},
            i18n: {
                area: 'admin',
                locale: 'en',
                defaultLocale: 'en',
                messages: {},
                fallback: 'en',
                dir: 'ltr',
                availableLocales: [],
            },
            ...props,
        },
    } as unknown as Page<PageProps & SharedPageProps>;

    const { body } = (await createInertiaApp({
        page,
        render: renderToString,
        resolve: () => component,
        setup: ({ App, props: appProps }) => (
            <I18nProvider initialPage={page}>
                <App {...appProps} />
            </I18nProvider>
        ),
    })) as { body: string };

    return body;
}

describe('themes on the SSR server', () => {
    it('has no browser to lean on', () => {
        expect(typeof window).toBe('undefined');
        expect(typeof document).toBe('undefined');
    });

    it.each([
        ['the edit form', AdminThemesEdit, editor, 'value="Bakery"'],
        ['the advanced part', AdminThemesEdit, editor, 'name="custom_css"'],
        ['the create form', AdminThemesCreate, newTheme, 'name="primary"'],
        ['the list', AdminThemesIndex, list, 'Bakery'],
    ] as [string, ResolvedComponent, object, string][])(
        'renders %s',
        async (_name, component, props, expected) => {
            expect(await renderOnServer(component, props)).toContain(expected);
        },
    );
});
