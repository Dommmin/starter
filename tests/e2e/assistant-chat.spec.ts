import { expect, test } from '@playwright/test';
import { signedInPage } from './support';

/**
 * The assistant chat journey with a faked model (AI_CHAT_E2E_FAKE in
 * compose.e2e.yaml): one command, one draft page in the change set of the
 * message, the set published, the page public, then its step undone and the
 * page gone from the public site.
 */
test('the administrator publishes an assistant draft page and undoes it', async ({
    browser,
    request,
}) => {
    const page = await signedInPage(browser, 'admin');

    try {
        await page.goto('/admin/assistant/chat');
        await expect(
            page.getByRole('heading', { name: 'Assistant', level: 1 }),
        ).toBeVisible();

        await page.getByLabel('Command').fill('Add a page about the company');
        await page.getByRole('button', { name: 'Send', exact: true }).click();

        // The answer is written by a queued job and the screen polls every
        // two seconds, so the set appears a moment after the redirect.
        const set = page.locator('section').filter({
            has: page.getByRole('heading', { name: 'Changes to approve' }),
        });
        await expect(set).toBeVisible({ timeout: 30_000 });
        await expect(set.getByText('E2E assistant page')).toBeVisible();
        await expect(page.getByText('Created a draft page.')).toBeVisible();

        // Nothing is public before the person publishes the set.
        expect((await request.get('/e2e-assistant-page')).status()).toBe(404);

        await set.getByRole('button', { name: 'Publish set' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await dialog
            .getByRole('button', { name: 'Publish', exact: true })
            .click();

        await expect(set.getByText(/Published 1 change/)).toBeVisible();

        const publicPage = await page.context().newPage();
        const published = await publicPage.goto('/e2e-assistant-page');
        expect(published?.status()).toBe(200);
        await expect(
            publicPage.getByRole('heading', {
                name: 'E2E assistant page',
                level: 1,
            }),
        ).toBeVisible();
        await expect(
            publicPage.getByText('Synthetic body of the E2E assistant page.'),
        ).toBeVisible();

        // Every step of the set can be taken back, also after publishing:
        // the set made the page public itself, so this is no conflict.
        await set
            .getByRole('button', { name: 'Undo: E2E assistant page' })
            .click();

        await expect(set.getByText('Undone')).toBeVisible();

        expect((await request.get('/e2e-assistant-page')).status()).toBe(404);
        await publicPage.close();
    } finally {
        await page.context().close();
    }
});
