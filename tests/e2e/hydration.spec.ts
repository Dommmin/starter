import { expect, test } from '@playwright/test';
import {
    hydrationProblems,
    publishPage,
    signedInPage,
    uniqueId,
} from './support';

test.describe('server-side rendering', () => {
    test('public pages hydrate without mismatches in every public locale', async ({
        browser,
    }) => {
        // Content that exists only after publishing: a CMS page and an
        // article (without a cover), created through the admin UI.
        const admin = await signedInPage(browser, 'admin');
        const cmsPage = await publishPage(admin);
        const articleSlug = `e2e-article-${uniqueId()}`;

        await admin.goto('/admin/articles');
        await admin.getByRole('link', { name: 'New article' }).first().click();
        const panel = admin.getByRole('tabpanel');
        await panel
            .getByRole('textbox', { name: 'Title', exact: true })
            .fill(articleSlug);
        await expect(panel.getByLabel('Slug')).toHaveValue(articleSlug);
        await panel
            .getByRole('textbox', { name: 'Content' })
            .fill('Synthetic body of the hydration check.');
        await panel.getByRole('combobox', { name: 'Status' }).click();
        await admin.getByRole('option', { name: 'Published' }).click();
        await panel.getByRole('button', { name: 'Save changes' }).click();
        await expect(admin).toHaveURL(/\/admin\/articles\/\d+\/edit$/);
        await admin.close();

        const urls = [
            '/',
            '/pl',
            '/de',
            '/articles',
            '/pl/articles',
            '/articles?page=2',
            `/articles/${articleSlug}`,
            `/${cmsPage.slug}`,
            `/e2e-missing-${uniqueId()}`,
        ];

        const visitor = await browser.newPage();
        const problems: string[] = [];

        for (const url of urls) {
            problems.push(...(await hydrationProblems(visitor, url)));
        }

        await visitor.close();

        expect(problems).toEqual([]);
    });

    test('a markdown body hydrates without mismatches and keeps its structure', async ({
        browser,
    }) => {
        const admin = await signedInPage(browser, 'admin');
        const slug = `e2e-markdown-${uniqueId()}`;
        const markdown = [
            '## Hydration heading',
            '',
            'A paragraph with **bold text**.',
            '',
            '```js',
            'const a = 1;',
            '```',
        ].join('\n');

        await admin.goto('/admin/articles');
        await admin.getByRole('link', { name: 'New article' }).first().click();
        const panel = admin.getByRole('tabpanel');
        await panel
            .getByRole('textbox', { name: 'Title', exact: true })
            .fill(slug);
        await expect(panel.getByLabel('Slug')).toHaveValue(slug);
        await panel
            .getByRole('group', { name: 'Editing mode' })
            .getByRole('button', { name: 'Source' })
            .click();
        await panel.getByRole('textbox', { name: 'Content' }).fill(markdown);
        await panel.getByRole('combobox', { name: 'Status' }).click();
        await admin.getByRole('option', { name: 'Published' }).click();
        await panel.getByRole('button', { name: 'Save changes' }).click();
        await expect(admin).toHaveURL(/\/admin\/articles\/\d+\/edit$/);
        await admin.close();

        const visitor = await browser.newPage();
        const problems = await hydrationProblems(visitor, `/articles/${slug}`);

        expect(problems).toEqual([]);
        await expect(
            visitor.getByRole('heading', {
                name: 'Hydration heading',
                level: 2,
            }),
        ).toBeVisible();
        await expect(visitor.locator('pre code')).toContainText('const a = 1;');
        await visitor.close();
    });
});
