import {
    expect,
    type Browser,
    type ConsoleMessage,
    type Page,
} from '@playwright/test';

/** Synthetic accounts prepared by `php artisan app:e2e-prepare` (config/e2e.php). */
export const accounts = {
    admin: 'e2e-admin@example.test',
    editor: 'e2e-editor@example.test',
} as const;

/** Verified account without a panel role (comments journey). */
export const readerEmail = 'e2e-reader@example.test';

export function e2ePassword(): string {
    const password = process.env.E2E_PASSWORD;

    if (!password) {
        throw new Error(
            'E2E_PASSWORD is not set. Run the suite with `make e2e`, which prepares the accounts.',
        );
    }

    return password;
}

/** Unique, run-scoped identifier; slugs keep the `e2e-` prefix cleaned up by app:e2e-prepare. */
export function uniqueId(): string {
    return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`;
}

/**
 * Signed-in browser state saved once per run by `auth.setup.ts`, so the suite
 * stays well below Fortify's 5 logins per minute for an account and IP.
 * The directory is git-ignored.
 */
export function authStatePath(account: keyof typeof accounts): string {
    return `playwright/.auth/${account}.json`;
}

/**
 * Opens the admin panel in a new context restored from the saved session.
 * Closing the page closes its context.
 */
export async function signedInPage(
    browser: Browser,
    account: keyof typeof accounts,
): Promise<Page> {
    // A dedicated context (not browser.newPage) so a journey can open more
    // tabs in the same signed-in session through page.context().newPage().
    const context = await browser.newContext({
        storageState: authStatePath(account),
    });
    const page = await context.newPage();
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/admin$/);

    return page;
}

export async function logIn(
    page: Page,
    account: keyof typeof accounts,
): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email address').fill(accounts[account]);
    // The required mark (*) is aria-hidden but still part of the label text
    // Playwright matches; anchor the name so "Show password" never matches.
    await page.getByLabel(/^Password\*?$/).fill(e2ePassword());
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    // Signing in lands on the home page; the panel is a separate visit.
    await expect(page).toHaveURL(/\/$/);
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/admin$/);
}

export type PublishedPage = { title: string; slug: string; body: string };

/** New content opens in rich text; switches the empty body to markdown source. */
export async function writeMarkdownSource(page: Page): Promise<void> {
    const panel = page.getByRole('tabpanel');

    await panel.getByRole('combobox', { name: 'Content editor' }).click();
    await page.getByRole('option', { name: 'Markdown' }).click();
    await panel
        .getByRole('group', { name: 'Editing mode' })
        .getByRole('button', { name: 'Source' })
        .click();
}

/** Creates and publishes an English page through the admin UI. */
export async function publishPage(page: Page): Promise<PublishedPage> {
    const id = uniqueId();
    const published: PublishedPage = {
        title: `E2E page ${id}`,
        slug: `e2e-page-${id}`,
        body: `Synthetic body of the E2E page ${id}.`,
    };

    await page.goto('/admin/pages/create');
    await expect(
        page.getByRole('heading', { name: 'New page', level: 1 }),
    ).toBeVisible();

    await page
        .getByRole('textbox', { name: 'Title', exact: true })
        .fill(published.title);
    await expect(page.getByLabel('Slug')).toHaveValue(published.slug);
    await page.getByRole('textbox', { name: 'Content' }).fill(published.body);
    await page.getByRole('combobox', { name: 'Status' }).click();
    await page.getByRole('option', { name: 'Published' }).click();
    await page.getByRole('button', { name: 'Save changes' }).click();

    await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
    await expect(page.getByText('Page created.')).toBeVisible();

    return published;
}

/**
 * React reports a server/client mismatch as a (minified in production)
 * recoverable error: #418 hydration failed, #419/#422 fallback to client
 * rendering, #423 recoverable error, #425 text did not match.
 */
const hydrationProblem =
    /hydrat|did not match|recoverable|Minified React error #(418|419|422|423|425)\b/i;

/**
 * Opens a public URL in a guest page and returns the hydration problems
 * reported in the console or as uncaught errors while the server-rendered
 * HTML was hydrated.
 */
export async function hydrationProblems(
    page: Page,
    url: string,
): Promise<string[]> {
    const problems: string[] = [];
    const onConsole = (message: ConsoleMessage) => {
        if (
            ['error', 'warning'].includes(message.type()) &&
            hydrationProblem.test(message.text())
        ) {
            problems.push(
                `${url} console.${message.type()}: ${message.text()}`,
            );
        }
    };
    const onPageError = (error: Error) => {
        if (hydrationProblem.test(`${error.message}`)) {
            problems.push(`${url} pageerror: ${error.message}`);
        }
    };

    page.on('console', onConsole);
    page.on('pageerror', onPageError);

    try {
        const response = await page.goto(url);

        // Server-rendered markup: the page content is in the first HTML.
        expect(await response?.text()).toContain('id="main-content"');

        // Hydration has finished once React owns the Inertia root.
        await page.waitForFunction(() => {
            const root = document.getElementById('app');

            return (
                root !== null &&
                Object.keys(root).some((key) =>
                    key.startsWith('__reactContainer'),
                )
            );
        });
        await page.waitForLoadState('networkidle');
    } finally {
        page.off('console', onConsole);
        page.off('pageerror', onPageError);
    }

    return problems;
}
