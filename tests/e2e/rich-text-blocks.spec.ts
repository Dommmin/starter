import { expect, test } from '@playwright/test';
import { signedInPage, uniqueId } from './support';

test.describe('rich text blocks', () => {
    test('a box, a button and a video written in the editor reach the public page', async ({
        browser,
    }, testInfo) => {
        const slug = `e2e-blocks-${uniqueId()}`;
        const admin = await signedInPage(browser, 'admin');
        await admin.goto('/admin/pages/create');
        const panel = admin.getByRole('tabpanel');
        await panel
            .getByRole('textbox', { name: 'Title', exact: true })
            .fill(slug);
        await expect(panel.getByLabel('Slug')).toHaveValue(slug);

        const body = panel.getByRole('textbox', { name: 'Content' });
        const toolbar = panel.getByRole('toolbar');
        await body.click();
        await admin.keyboard.type('Read this first.');
        await toolbar.getByRole('button', { name: 'Warning box' }).click();
        await expect(body.locator('[data-callout="warning"]')).toBeVisible();

        await toolbar
            .getByRole('button', { name: 'Button', exact: true })
            .click();
        const dialog = admin.getByRole('dialog');
        await dialog.getByLabel('Button text').fill('Write to us');
        await dialog.getByLabel('Address').fill('/contact');
        await dialog.getByRole('button', { name: 'Insert' }).click();
        await expect(body.locator('[data-button]')).toBeVisible();

        await toolbar.getByRole('button', { name: 'Video' }).click();
        await dialog
            .getByLabel('Video address')
            .fill('https://youtu.be/dQw4w9WgXcQ');
        await dialog.getByRole('button', { name: 'Insert' }).click();
        await expect(body.locator('[data-video]')).toBeVisible();

        await panel.getByRole('combobox', { name: 'Status' }).click();
        await admin.getByRole('option', { name: 'Published' }).click();
        await panel.getByRole('button', { name: 'Save changes' }).click();
        await expect(admin).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        await admin.screenshot({
            path: testInfo.outputPath('editor.png'),
            fullPage: true,
        });

        const visitor = await browser.newPage();
        await visitor.goto(`/${slug}`);

        const box = visitor.locator('[data-callout="warning"]');
        await expect(box).toHaveText('Read this first.');
        // The separate stylesheet of the blocks is applied.
        await expect(box).toHaveCSS('border-left-width', '4px');
        await expect(
            visitor.getByRole('link', { name: 'Write to us' }),
        ).toHaveAttribute('href', '/contact');
        await expect(visitor.locator('iframe')).toHaveCount(0);
        await expect(
            visitor.getByRole('button', { name: /YouTube/ }),
        ).toBeVisible();
        await visitor.screenshot({
            path: testInfo.outputPath('public.png'),
            fullPage: true,
        });

        await visitor.close();
        await admin.context().close();
    });
});
