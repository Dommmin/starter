import { expect, test, type Page } from '@playwright/test';
import { e2ePassword, readerEmail, signedInPage, uniqueId } from './support';

async function publishArticle(admin: Page, slug: string): Promise<void> {
    await admin.goto('/admin/articles');
    await admin.getByRole('link', { name: 'New article' }).first().click();
    const panel = admin.getByRole('tabpanel');
    await panel.getByRole('textbox', { name: 'Title', exact: true }).fill(slug);
    await expect(panel.getByLabel('Slug')).toHaveValue(slug);
    await panel
        .getByRole('textbox', { name: 'Content' })
        .fill('Synthetic body of the comment journey.');
    await panel.getByRole('combobox', { name: 'Status' }).click();
    await admin.getByRole('option', { name: 'Published' }).click();
    await panel.getByRole('button', { name: 'Save changes' }).click();
    await expect(admin).toHaveURL(/\/admin\/articles\/\d+\/edit$/);
}

test.describe('comments', () => {
    test('a first comment waits for approval, later replies appear at once', async ({
        browser,
    }) => {
        const id = uniqueId();
        const slug = `e2e-comments-${id}`;
        const first = `First thought ${id}`;
        const reply = `Follow-up ${id}`;

        const admin = await signedInPage(browser, 'admin');
        await publishArticle(admin, slug);

        const reader = await browser.newPage();
        await reader.goto('/login');
        await reader.getByLabel('Email address').fill(readerEmail);
        await reader.getByLabel(/^Password\*?$/).fill(e2ePassword());
        await reader
            .getByRole('button', { name: 'Log in', exact: true })
            .click();
        await expect(reader).toHaveURL(/\/$/);

        await reader.goto(`/articles/${slug}`);
        await reader
            .getByRole('textbox', { name: /^Your comment/ })
            .fill(first);
        await reader.getByRole('button', { name: 'Post comment' }).click();
        await expect(reader.getByText(first)).toBeVisible();
        await expect(reader.getByText('Awaiting approval')).toBeVisible();

        const guest = await browser.newPage();
        await guest.goto(`/articles/${slug}`);
        await expect(guest.getByText(first)).toHaveCount(0);

        await admin.goto(`/admin/comments?search=${id}`);
        await admin
            .getByRole('button', {
                name: 'Actions for the comment by E2E Reader',
            })
            .click();
        await admin.getByRole('menuitem', { name: 'Approve' }).click();
        await expect(admin.getByText('Comment approved.')).toBeVisible();

        await guest.reload();
        await expect(guest.getByText(first)).toBeVisible();

        await reader.reload();
        await reader.getByRole('button', { name: 'Reply' }).click();
        const answer = reader.getByRole('textbox', {
            name: /^Reply to E2E Reader/,
        });
        await answer.fill(reply);
        await reader
            .locator('form')
            .filter({ has: answer })
            .getByRole('button', { name: 'Post comment' })
            .click();
        await expect(
            reader.getByRole('list', { name: 'Replies' }),
        ).toContainText(reply);
        await expect(reader.getByText('Awaiting approval')).toHaveCount(0);

        await guest.reload();
        await expect(guest.getByText(reply)).toBeVisible();

        // Votes: the first pair of thumbs on the page belongs to the article.
        const like = reader.getByRole('button', { name: /^Like \(/ }).first();
        // The button reads as pressed before the vote is stored, so wait for
        // the server: a reload would otherwise cancel the request.
        const saved = reader.waitForResponse(
            (response) => response.request().method() === 'PUT',
        );
        await like.click();
        await expect(like).toHaveAttribute('aria-pressed', 'true');
        await saved;
        await reader.reload();
        await expect(like).toHaveAccessibleName('Like (1)');
        await expect(like).toHaveAttribute('aria-pressed', 'true');

        await guest.reload();
        await expect(
            guest.getByRole('link', { name: /^Like \(1\)/ }),
        ).toBeVisible();

        await guest.close();
        await reader.close();
        await admin.close();
    });
});
