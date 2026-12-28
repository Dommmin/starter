import AxeBuilder from '@axe-core/playwright';
import {
    expect,
    test,
    type Browser,
    type Locator,
    type Page,
} from '@playwright/test';
import { signedInPage, uniqueId, waitForHydration } from './support';

const desktop = { width: 1440, height: 900 };
const phone = { width: 320, height: 640 };
const readable = 'Texts are readable in the light and dark mode.';
const colors = { primary: '#b4521e', unreadableText: '#f4f4f4' };

/** Every page an action follows is opened here: a click before hydration is lost. */
async function open(page: Page, url: string): Promise<void> {
    await page.goto(url);
    await waitForHydration(page);
}

const hexInput = (page: Page, name: string) =>
    page.getByRole('textbox', { name, exact: true });

async function expectNoAxeViolations(
    page: Page,
    scope = 'main',
): Promise<void> {
    // axe types its `page` from a newer playwright-core than the runner's.
    type AxeOptions = ConstructorParameters<typeof AxeBuilder>[0];
    const { violations } = await new AxeBuilder({
        page,
    } as unknown as AxeOptions)
        .include(scope)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(violations).toEqual([]);
}

/** `phoneOnly` is what the narrow layout adds, i.e. the sign that it is there. */
async function expectAccessibleOnEveryWidth(
    page: Page,
    phoneOnly?: Locator,
): Promise<void> {
    for (const [viewport, count] of [
        [phone, 1],
        [desktop, 0],
    ] as const) {
        await page.setViewportSize(viewport);

        if (phoneOnly) {
            await expect(phoneOnly).toHaveCount(count);
        }

        expect(
            await page.evaluate(
                () =>
                    document.documentElement.scrollWidth <=
                    document.documentElement.clientWidth,
            ),
        ).toBe(true);
        await expectNoAxeViolations(page);
    }
}

const themeRadio = (page: Page, theme: string) =>
    page.locator(`input[name="theme-choice"][value="${theme}"]`);

async function chosenTheme(page: Page): Promise<string> {
    await open(page, '/admin/site-settings');

    return page.locator('input[name="theme-choice"]:checked').inputValue();
}

async function activateTheme(page: Page, theme: string): Promise<void> {
    if ((await chosenTheme(page)) === theme) {
        return;
    }

    // The input is visually hidden; its label is what a person clicks.
    await page
        .locator('label')
        .filter({ has: themeRadio(page, theme) })
        .click();
    await page.getByRole('button', { name: 'Save theme', exact: true }).click();
    // The button is there only while the choice differs from the saved theme.
    await expect(
        page.getByRole('button', { name: 'Save theme', exact: true }),
    ).toHaveCount(0);
    expect(await chosenTheme(page)).toBe(theme);
}

async function deleteTheme(page: Page, name: string): Promise<void> {
    await open(page, '/admin/themes');
    await expect(
        page.getByRole('heading', { name: 'Themes', level: 1 }),
    ).toBeVisible();

    const actions = page.getByRole('button', { name: `More actions: ${name}` });

    // A journey that failed early has not saved it.
    if ((await actions.count()) === 0) {
        return;
    }

    await actions.click();
    await page.getByRole('menuitem', { name: 'Delete' }).click();
    await page.getByRole('button', { name: 'Delete theme' }).click();
    await expect(page.getByText('Theme deleted.')).toBeVisible();
    await expect(actions).toHaveCount(0);
}

/** The main colour of the site as the browser computed it. */
function mainColor(page: Page): Promise<string> {
    return page.evaluate(() =>
        getComputedStyle(document.documentElement).getPropertyValue(
            '--primary',
        ),
    );
}

async function guestMainColor(browser: Browser): Promise<string> {
    const guest = await browser.newContext();

    try {
        const page = await guest.newPage();
        await page.goto('/');

        return await mainColor(page);
    } finally {
        await guest.close();
    }
}

/** What custom CSS could do to the page around the preview notice. */
async function hideAndCoverPage(page: Page): Promise<void> {
    await page.evaluate(() => {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(`
            html, body, body * {
                display: none !important;
                visibility: hidden !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }
            html::after {
                content: '';
                display: block !important;
                visibility: visible !important;
                pointer-events: auto !important;
                position: fixed;
                inset: 0;
                z-index: 2147483647;
                background: black;
            }
        `);
        document.adoptedStyleSheets = [sheet];
    });
    await expect(page.locator('main')).toBeHidden();
}

const magazine = 'Magazine: serif headings, large photos';

const layoutField = (page: Page) =>
    page.getByRole('combobox', { name: 'Page layout' });

async function guestLayout(browser: Browser): Promise<string | null> {
    const guest = await browser.newContext();

    try {
        const page = await guest.newPage();
        await page.goto('/');

        return await page.locator('html').getAttribute('data-direction');
    } finally {
        await guest.close();
    }
}

test.describe('themes', () => {
    const name = `E2E theme ${uniqueId()}`;
    let originalTheme: string | null = null;
    let originalColor = '';

    // Runs after a failure too: the other specs need the site as it was.
    test.afterEach(async ({ browser }) => {
        if (originalTheme === null) {
            return;
        }

        const page = await signedInPage(browser, 'admin');

        try {
            await activateTheme(page, originalTheme);
        } finally {
            try {
                await deleteTheme(page, name);
            } finally {
                await page.context().close();
            }
        }

        expect(await guestMainColor(browser)).toBe(originalColor);
    });

    test('an administrator makes a theme, tries it on the site and publishes it', async ({
        browser,
    }) => {
        // Four axe runs and about fifteen page loads.
        test.setTimeout(180_000);

        const page = await signedInPage(browser, 'admin');
        originalTheme = await chosenTheme(page);
        originalColor = await guestMainColor(browser);

        // Copy a ready-made theme.
        await open(page, '/admin/themes');
        await expect(
            page.getByRole('heading', { name: 'Themes', level: 1 }),
        ).toBeVisible();
        await expectAccessibleOnEveryWidth(page);
        await page.getByRole('link', { name: 'Copy theme: Studio' }).click();
        await expect(
            page.getByRole('heading', { name: 'New theme', level: 1 }),
        ).toBeVisible();
        await expect(page.getByText(readable)).toBeVisible();
        await page.getByRole('textbox', { name: /^Name/ }).fill(name);
        await hexInput(page, 'Main colour').fill(colors.primary);
        await expect(layoutField(page)).toHaveText('As in Studio');
        await layoutField(page).click();
        await page.getByRole('option', { name: magazine }).click();
        await expect(layoutField(page)).toHaveText(magazine);

        // Text that blends into the background is refused with advice.
        await hexInput(page, 'Text').fill(colors.unreadableText);
        const advice = page.getByText(
            'The text blends into the background. Make the text darker or the background lighter.',
        );
        await expect(advice).toBeVisible();
        await page
            .getByRole('button', { name: 'Save theme', exact: true })
            .click();
        await expect(hexInput(page, 'Text')).toBeFocused();
        await expect(advice).toBeInViewport();
        await expect(page).toHaveURL(/\/admin\/themes\/create/);

        // The colour of the base theme is one click away.
        await page
            .getByRole('button', { name: 'Restore the colour of Studio: Text' })
            .click();
        await expect(page.getByText(readable)).toBeVisible();
        await expect(advice).toHaveCount(0);
        await expectAccessibleOnEveryWidth(
            page,
            page.getByRole('button', { name: 'Preview', exact: true }),
        );

        // Look at it on the site; both ways back keep the unsaved values.
        const seeOnSite = async () => {
            await page.getByRole('button', { name: 'See on the site' }).click();
            await expect(
                page.getByText('Theme preview: only you see this.'),
            ).toBeVisible();
            await expect(page).toHaveURL(/\/$/);
            await waitForHydration(page);
        };
        const expectKeptValues = async () => {
            await expect(page).toHaveURL(/\/admin\/themes\/create/);
            await waitForHydration(page);
            await expect(
                page.getByRole('textbox', { name: /^Name/ }),
            ).toHaveValue(name);
            await expect(hexInput(page, 'Main colour')).toHaveValue(
                colors.primary,
            );
            await expect(layoutField(page)).toHaveText(magazine);
            await expect(
                page.getByText('You have unsaved changes'),
            ).toBeVisible();
        };
        await seeOnSite();
        const root = page.locator('html');
        await expect(root).toHaveAttribute('data-direction', 'editorial');
        const triedColor = await mainColor(page);
        expect(triedColor).not.toBe(originalColor);
        expect(await guestMainColor(browser)).toBe(originalColor);
        await page.goBack();
        await expectKeptValues();
        await expect(root).not.toHaveAttribute('data-direction');
        await seeOnSite();
        await hideAndCoverPage(page);
        const back = page.getByRole('link', { name: 'Back to editing' });
        // A trial click fails when anything else would take it.
        await page
            .getByRole('button', { name: 'End preview' })
            .click({ trial: true });
        await back.click();
        await expectKeptValues();
        // The panel is a new document, so the rules did not come along. The
        // editor adopts a sheet of its own for the sample.
        expect(
            await page.evaluate(() =>
                document.adoptedStyleSheets.some((sheet) =>
                    [...sheet.cssRules].some((rule) =>
                        rule.cssText.startsWith('html::after'),
                    ),
                ),
            ),
        ).toBe(false);

        // Saved, but not published.
        await page
            .getByRole('button', { name: 'Save theme', exact: true })
            .click();
        await expect(page).toHaveURL(/\/admin\/themes\/\d+\/edit$/);
        await expect(page.getByText('You have unsaved changes')).toHaveCount(0);
        const editUrl = page.url();
        expect(await guestMainColor(browser)).toBe(originalColor);

        // Published: visitors get it, and the editor says so.
        await open(page, '/admin/site-settings');
        const slug = await page
            .getByRole('radio', { name, exact: true })
            .inputValue();
        await activateTheme(page, slug);
        expect(await guestMainColor(browser)).toBe(triedColor);
        expect(await guestLayout(browser)).toBe('editorial');
        await open(page, editUrl);
        await expect(
            page.getByRole('button', { name: 'Save and publish' }),
        ).toBeVisible();

        await page.context().close();
    });
});

test('an administrator saves a theme proposed from a description', async ({
    browser,
}) => {
    test.setTimeout(90_000);

    // The answer of AssistantChatE2eFakeProvider.
    const name = 'E2E proposed theme';
    const page = await signedInPage(browser, 'admin');
    const originalColor = await guestMainColor(browser);

    try {
        await open(page, '/admin/themes');
        await expectAccessibleOnEveryWidth(page);
        const opener = page.getByRole('button', {
            name: 'Propose from a description',
        });
        await expect(opener).toBeVisible();
        await opener.click();
        const dialog = page.getByRole('dialog', {
            name: 'Theme from a description',
        });
        await dialog
            .getByRole('textbox', { name: /^What should the site feel like/ })
            .fill('warm, for a bakery');
        // Colours are measured once the dialog has faded in.
        await dialog.evaluate((node) =>
            Promise.all(node.getAnimations().map(({ finished }) => finished)),
        );
        await expectNoAxeViolations(page, '[role="dialog"]');
        await dialog
            .getByRole('button', { name: 'Propose', exact: true })
            .click();

        // An unsaved draft in the usual editor.
        await expect(page).toHaveURL(/\/admin\/themes\/create/);
        await expect(page.getByRole('textbox', { name: /^Name/ })).toHaveValue(
            name,
        );
        await expect(hexInput(page, 'Main colour')).toHaveValue(colors.primary);
        await expect(page.getByText(readable)).toBeVisible();
        await page
            .getByRole('button', { name: 'Save theme', exact: true })
            .click();
        await expect(page).toHaveURL(/\/admin\/themes\/\d+\/edit$/);

        // Saved, but not on the site.
        await open(page, '/admin/themes');
        await expect(
            page.getByRole('heading', { name, level: 3 }),
        ).toBeVisible();
        expect(await guestMainColor(browser)).toBe(originalColor);
    } finally {
        await deleteTheme(page, name);
        await page.context().close();
    }
});
