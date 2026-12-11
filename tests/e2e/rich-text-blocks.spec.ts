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

        // A selected block is changed in place.
        await body.locator('[data-button]').click();
        await toolbar
            .getByRole('button', { name: 'Edit the selected element' })
            .click();
        await expect(dialog.getByLabel('Button text')).toHaveValue(
            'Write to us',
        );
        await dialog.getByLabel('Button text').fill('Talk to us');
        await dialog.getByRole('button', { name: 'Save changes' }).click();
        await expect(body.locator('[data-button]')).toHaveText('Talk to us');

        await panel.getByRole('combobox', { name: 'Status' }).click();
        await admin.getByRole('option', { name: 'Published' }).click();
        await panel.getByRole('button', { name: 'Save changes' }).click();
        await expect(admin).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        // Link to published content found by its title (this page).
        await body.getByText('Read this first.').click({ clickCount: 3 });
        await toolbar
            .getByRole('button', { name: 'Insert or edit link' })
            .click();
        await dialog.getByLabel('Search pages and articles').fill(slug);
        await dialog.getByRole('button', { name: slug }).click();
        await expect(dialog.getByLabel('Link address')).toHaveValue(
            new RegExp(`/${slug}$`),
        );
        await admin.screenshot({
            path: testInfo.outputPath('link-search.png'),
        });
        await dialog.getByRole('button', { name: 'Apply link' }).click();
        await panel.getByRole('button', { name: 'Save changes' }).click();
        await expect(body.getByRole('link')).toBeVisible();
        await admin.screenshot({
            path: testInfo.outputPath('editor.png'),
            fullPage: true,
        });

        const visitor = await browser.newPage();
        await visitor.goto(`/${slug}`);

        const box = visitor.locator('[data-callout="warning"]');
        await expect(box).toHaveText('Read this first.');
        await expect(
            box.getByRole('link', { name: 'Read this first.' }),
        ).toHaveAttribute('href', new RegExp(`^/.*${slug}$`));
        // The separate stylesheet of the blocks is applied.
        await expect(box).toHaveCSS('border-left-width', '4px');
        await expect(
            visitor.getByRole('link', { name: 'Talk to us' }),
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
