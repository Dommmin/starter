import { expect, test } from '@playwright/test';
import { chosenDemoSet } from './demo-journeys';
import { logIn } from './support';

/**
 * Screenshots of the admin panel for the gallery of a chosen demo set
 * (`make e2e SET=<key>`). Defines no tests in the full suite. The data is
 * the set's synthetic content; the only account added is the E2E admin.
 */
const screens = [
    ['dashboard', '/admin'],
    ['pages', '/admin/pages'],
    ['home-sections', '/admin/home-sections'],
    ['services', '/admin/services'],
    ['projects', '/admin/projects'],
    ['media', '/admin/media'],
    ['navigation', '/admin/navigation'],
    ['site-settings', '/admin/site-settings'],
    ['search-stats', '/admin/search-stats'],
    ['redirects', '/admin/redirects'],
    ['users', '/admin/users'],
    ['audit', '/admin/audit'],
] as const;
const widths = [1440, 390] as const;
// E2E_PANEL_VIEWPORT=1: one screen-sized shot per page (no full-page stitching,
// so the sticky sidebar and header stay in place), for pages that show the panel.
const screenOnly = process.env.E2E_PANEL_VIEWPORT === '1';
const schemes = ['light', 'dark'] as const;

if (chosenDemoSet) {
    test.describe('admin panel gallery', () => {
        test.describe.configure({ mode: 'serial' });

        let statePath = '';

        // One sign-in for the whole file: Fortify allows 5 per minute.
        test.beforeAll(async ({ browser }, testInfo) => {
            const context = await browser.newContext();
            await logIn(await context.newPage(), 'admin');
            statePath = testInfo.outputPath('admin-state.json');
            await context.storageState({ path: statePath });
            await context.close();
        });

        for (const scheme of schemes) {
            for (const width of widths) {
                test(`${scheme} ${width}px`, async ({ browser }, testInfo) => {
                    const context = await browser.newContext({
                        storageState: statePath,
                        colorScheme: scheme,
                        reducedMotion: 'reduce',
                        viewport: { width, height: screenOnly ? 1100 : 900 },
                    });
                    await context.addInitScript((value) => {
                        localStorage.setItem('appearance', value);
                    }, scheme);
                    const first = await context.newPage();

                    // The page editor needs an id: open the first page of the list.
                    const targets: (readonly [string, string])[] = [...screens];
                    await first.goto('/admin/pages');
                    const edit = await first
                        .locator('a[href*="/admin/pages/"][href$="/edit"]')
                        .first()
                        .getAttribute('href');
                    await first.close();
                    if (edit) {
                        targets.splice(2, 0, ['page-editor', edit]);
                    }

                    for (const [name, path] of targets) {
                        // A fresh page per screen: a long page in a reused one crashed the browser.
                        const page = await context.newPage();
                        const response = await page.goto(path);
                        expect(response?.status(), path).toBe(200);
                        await expect(
                            page.getByRole('heading', { level: 1 }).first(),
                        ).toBeVisible();
                        await page.waitForLoadState('networkidle');

                        // The map coordinates sit in a collapsed section.
                        if (name === 'site-settings') {
                            await page
                                .getByRole('button', {
                                    name: /^(Contact details|Dane kontaktowe)/,
                                })
                                .click();
                            await expect(
                                page.getByLabel(
                                    /^(Latitude|Szerokość geograficzna)/,
                                ),
                            ).toBeVisible();

                            if (screenOnly) {
                                await page
                                    .getByLabel(
                                        /^(Latitude|Szerokość geograficzna)/,
                                    )
                                    .scrollIntoViewIfNeeded();
                            }
                        }

                        await page.screenshot({
                            path: testInfo.outputPath(`${name}.png`),
                            fullPage: !screenOnly,
                        });
                        await page.close();
                    }

                    await context.close();
                });
            }
        }
    });
}
