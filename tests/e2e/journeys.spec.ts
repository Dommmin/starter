import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import {
    e2ePassword,
    logIn,
    publishPage,
    signedInPage,
    uniqueId,
} from './support';

/** Mail sink of the local stack (Mailpit API). */
const mailpitUrl = process.env.E2E_MAILPIT_URL ?? 'http://localhost:8025';

function contactForm(page: Page) {
    return page
        .locator('form')
        .filter({ has: page.getByRole('button', { name: 'Send message' }) });
}

test.describe('public website', () => {
    test('home page is server-rendered with SEO meta, contact form and language switcher', async ({
        page,
        request,
    }) => {
        const response = await request.get('/');
        expect(response.status()).toBe(200);

        // First HTML, before any JavaScript runs.
        const html = await response.text();
        expect(html).toMatch(/<title[^>]*>[^<]*Punkt Startowy[^<]*<\/title>/);
        expect(html).toMatch(/<meta name="description" content="[^"]+"/);
        expect(html).toMatch(/<link rel="canonical" href="[^"]+"/);
        expect(html).toContain('Websites and apps that work for your business');
        expect(html).toContain('Send message');
        expect(html).toContain('aria-label="Select language: English"');

        await page.goto('/');
        await expect(page).toHaveTitle(/Punkt Startowy/);
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');

        const contact = contactForm(page);
        await expect(contact.getByLabel('Name')).toBeVisible();
        await expect(contact.getByLabel('Email')).toBeVisible();
        await expect(contact.getByLabel('Message')).toBeVisible();

        await page.getByRole('button', { name: 'Select language' }).click();
        await page.getByRole('menuitem', { name: /Polski/ }).click();
        await expect(page).toHaveURL(/\/pl$/);
        await expect(page.locator('html')).toHaveAttribute('lang', 'pl');
        await expect(
            page.getByRole('button', { name: 'Wyślij wiadomość' }),
        ).toBeVisible();
    });

    for (const width of [360, 768, 1024, 1280]) {
        test(`accessibility settings open at ${width}px without covering the text`, async ({
            page,
        }) => {
            await page.setViewportSize({ width, height: 800 });
            await page.goto('/', { waitUntil: 'networkidle' });
            const trigger = page.getByRole('button', {
                name: 'Accessibility settings',
            });

            if (width < 640) {
                await expect(trigger).toBeHidden();
                await page.getByRole('button', { name: 'Open menu' }).click();
            }

            await expect(trigger).toHaveCount(1);
            const box = await trigger.boundingBox();
            const isFloating = await trigger.evaluate(
                (element) => getComputedStyle(element).position === 'fixed',
            );
            expect(isFloating).toBe(width >= 1280);
            if (isFloating) {
                // It stays in the margin, left of the page content.
                const content = await page
                    .getByRole('banner')
                    .getByRole('link', { name: /Punkt Startowy/ })
                    .boundingBox();
                expect(box!.x + box!.width).toBeLessThan(content!.x);
            }

            await trigger.click();
            await expect(
                page.getByRole('dialog', { name: 'Accessibility settings' }),
            ).toBeVisible();
        });
    }

    test('a contact link on another page opens the form in a dialog', async ({
        page,
    }) => {
        await page.goto('/articles', { waitUntil: 'networkidle' });
        // Same markup as a contact link written in a page or article body.
        await page.evaluate(() => {
            document
                .querySelector('main')
                ?.insertAdjacentHTML(
                    'afterbegin',
                    '<a href="/#contact">Talk about your project</a>',
                );
        });

        await page
            .getByRole('link', { name: 'Talk about your project' })
            .click();

        const dialog = page.getByRole('dialog');
        await expect(dialog.getByLabel('Message')).toBeVisible();
        await expect(page).toHaveURL(/\/articles$/);
        await page.screenshot({ path: 'test-results/contact-dialog.png' });

        await dialog.getByLabel('Name').fill('E2E Visitor');
        await dialog
            .getByLabel('Email')
            .fill(`e2e-dialog-${uniqueId()}@example.test`);
        await dialog
            .getByLabel('Message')
            .fill('Synthetic message sent from the contact dialog.');
        // Faster submissions than contact.min_fill_seconds are discarded.
        await page.waitForTimeout(3_500);
        await dialog.getByRole('button', { name: 'Send message' }).click();

        await expect(dialog.getByText('Message received')).toBeVisible();
        await expect(page).toHaveURL(/\/articles$/);

        await dialog.getByRole('button', { name: 'Close the form' }).click();
        await expect(dialog).toBeHidden();
    });

    test('contact form submission shows the success message and is delivered to the mail sink', async ({
        page,
        request,
    }) => {
        const token = `e2e${uniqueId().replace(/[^a-z0-9]/g, '')}`;

        await page.goto('/');
        // The server silently discards submissions faster than
        // contact.min_fill_seconds (3 s), so delivery proves the guard passed.
        const renderedAt = Date.now();

        const contact = contactForm(page);
        await contact.getByLabel('Name').fill('E2E Visitor');
        await contact
            .getByLabel('Email')
            .fill(`e2e-contact-${uniqueId()}@example.test`);
        await contact
            .getByLabel('Message')
            .fill(`Synthetic message ${token} sent by the browser E2E suite.`);

        await page.waitForTimeout(
            Math.max(0, 3_500 - (Date.now() - renderedAt)),
        );
        await contact.getByRole('button', { name: 'Send message' }).click();

        await expect(page.getByText('Message received')).toBeVisible();

        await expect
            .poll(
                async () => {
                    const response = await request.get(
                        `${mailpitUrl}/api/v1/search?query=${token}`,
                    );

                    return response.ok()
                        ? (
                              (await response.json()) as {
                                  messages_count: number;
                              }
                          ).messages_count
                        : 0;
                },
                { timeout: 20_000, message: 'contact mail in Mailpit' },
            )
            .toBe(1);
    });

    test('unknown slug renders the 404 page', async ({ page }) => {
        const response = await page.goto(`/e2e-missing-${uniqueId()}`);

        expect(response?.status()).toBe(404);
        await expect(
            page.getByRole('heading', {
                level: 1,
                name: 'This page does not exist',
            }),
        ).toBeVisible();
        await expect(page.locator('meta[name="robots"]')).toHaveAttribute(
            'content',
            /noindex/,
        );
    });
});

test.describe('administration', () => {
    test('admin publishes a page that is served on its public URL', async ({
        browser,
        request,
    }) => {
        const page = await signedInPage(browser, 'admin');
        await page
            .getByRole('link', { name: 'Pages', exact: true })
            .first()
            .click();
        await expect(page).toHaveURL(/\/admin\/pages$/);

        const published = await publishPage(page);

        const publicPage = await page.context().newPage();
        const response = await publicPage.goto(`/${published.slug}`);
        expect(response?.status()).toBe(200);
        await expect(
            publicPage.getByRole('heading', {
                name: published.title,
                level: 1,
            }),
        ).toBeVisible();
        await expect(publicPage.getByText(published.body)).toBeVisible();
        await expect(
            publicPage.locator('link[rel="canonical"]'),
        ).toHaveAttribute('href', new RegExp(`/${published.slug}$`));

        // Guests get the same content in the first, server-rendered HTML.
        const html = await (await request.get(`/${published.slug}`)).text();
        expect(html).toContain(published.body);
        expect(html).toMatch(
            new RegExp(`<link rel="canonical" href="[^"]*/${published.slug}"`),
        );
        await page.close();
    });

    test('the sidebar opens the parent of the current sub-entry and passes axe', async ({
        browser,
    }) => {
        const page = await signedInPage(browser, 'admin');
        await page.goto('/admin/redirects/not-found');

        const sidebar = page.locator('aside');
        await expect(
            sidebar.getByRole('button', { name: 'Submenu: Redirects' }),
        ).toHaveAttribute('aria-expanded', 'true');
        const current = sidebar.locator('[aria-current="page"]');
        await expect(current).toHaveCount(1);
        await expect(current).toHaveAttribute(
            'href',
            '/admin/redirects/not-found',
        );
        await expect(current).toBeInViewport();

        // axe types its `page` from a newer playwright-core than the runner's.
        type AxeOptions = ConstructorParameters<typeof AxeBuilder>[0];
        const { violations } = await new AxeBuilder({
            page,
        } as unknown as AxeOptions)
            .include('aside')
            .analyze();
        expect(violations).toEqual([]);
        await page.close();
    });

    test('editor has no audit or user management and gets 403 on both screens', async ({
        browser,
    }) => {
        const page = await signedInPage(browser, 'editor');

        const navigation = page.getByRole('navigation').first();
        await expect(
            page.getByRole('link', { name: 'Pages' }).first(),
        ).toBeVisible();
        await expect(page.getByRole('link', { name: 'Audit log' })).toHaveCount(
            0,
        );
        await expect(page.getByRole('link', { name: 'Users' })).toHaveCount(0);
        await expect(navigation).toBeVisible();

        for (const path of ['/admin/audit', '/admin/users']) {
            const response = await page.goto(path);
            expect(response?.status()).toBe(403);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText(
                'You do not have access',
            );
        }
        await page.close();
    });

    test('password confirmation dialog loads on the first 423 and resumes the visit', async ({
        page,
    }) => {
        const dialogChunks: string[] = [];
        page.on('request', (request) => {
            if (request.url().includes('password-confirmation-dialog')) {
                dialogChunks.push(request.url());
            }
        });

        // A fresh login: confirming the password changes the server-side
        // session, which must not leak into the shared saved session.
        await logIn(page, 'editor');
        await page.goto('/settings/profile');
        expect(dialogChunks).toHaveLength(0);

        await page.getByRole('link', { name: 'Security' }).first().click();

        const dialog = page.getByRole('dialog', { name: 'Confirm password' });
        await expect(dialog).toBeVisible();
        expect(dialogChunks).toHaveLength(1);
        await expect(
            dialog.getByRole('textbox', { name: 'Password' }),
        ).toBeFocused();

        await dialog
            .getByRole('textbox', { name: 'Password' })
            .fill('not-the-password');
        await dialog.getByRole('button', { name: 'Confirm password' }).click();
        await expect(dialog.getByText(/incorrect/i)).toBeVisible();
        await expect(page).toHaveURL(/\/settings\/profile$/);

        await dialog
            .getByRole('textbox', { name: 'Password' })
            .fill(e2ePassword());
        await dialog.getByRole('button', { name: 'Confirm password' }).click();
        await expect(dialog).toBeHidden();
        await expect(page).toHaveURL(/\/settings\/security$/);
    });
});

test('the administrator can save the order of the public contact fields', async ({
    browser,
}) => {
    const page = await signedInPage(browser, 'admin');
    try {
        await page.goto('/admin/contact-forms/create');
        await page.getByRole('textbox', { name: 'Key', exact: true }).fill(
            `test_${uniqueId()
                .replace(/[^a-z0-9]/gi, '')
                .toLowerCase()}`,
        );
        await page
            .getByRole('textbox', { name: 'Title — English' })
            .fill('Ordered contact form');
        await page
            .getByRole('combobox', { name: 'Position 1', exact: true })
            .click();
        await page
            .getByRole('option', { name: 'Additional questions', exact: true })
            .click();
        await page
            .getByRole('combobox', { name: 'Position 3', exact: true })
            .click();
        await page.getByRole('option', { name: 'Name', exact: true }).click();
        await page
            .getByRole('button', { name: 'Save form', exact: true })
            .click();
        await expect(page).toHaveURL(/\/admin\/contact-forms\/\d+\/edit$/);
        await page.reload();
        await expect(
            page.getByRole('combobox', { name: 'Position 1', exact: true }),
        ).toHaveText('Additional questions');
        await expect(
            page.getByRole('combobox', { name: 'Position 3', exact: true }),
        ).toHaveText('Name');
    } finally {
        await page.context().close();
    }
});
