import { expect, test, type Page } from '@playwright/test';
import { signedInPage, uniqueId } from './support';

type ArticleTranslation = { title: string; slug: string; body: string };

/** English (default, unprefixed) and Polish (`/pl`) versions of one article. */
function syntheticArticle(): {
    en: ArticleTranslation;
    pl: ArticleTranslation;
} {
    const id = uniqueId();

    return {
        en: {
            title: `E2E article ${id}`,
            slug: `e2e-article-${id}`,
            body: `Synthetic body of the E2E article ${id}.`,
        },
        pl: {
            title: `E2E artykul ${id}`,
            slug: `e2e-artykul-${id}`,
            body: `Syntetyczna tresc artykulu E2E ${id}.`,
        },
    };
}

/** Fills the active language tab of the article form. */
async function fillTranslation(
    page: Page,
    translation: ArticleTranslation,
    publishedOn?: string,
): Promise<void> {
    const panel = page.getByRole('tabpanel');

    await panel
        .getByRole('textbox', { name: 'Title', exact: true })
        .fill(translation.title);
    await expect(panel.getByLabel('Slug')).toHaveValue(translation.slug);
    await panel
        .getByRole('textbox', { name: 'Content' })
        .fill(translation.body);
    await panel.getByRole('combobox', { name: 'Status' }).click();
    await page.getByRole('option', { name: 'Published' }).click();

    if (publishedOn !== undefined) {
        await panel.getByLabel('Publication date').fill(publishedOn);
    }
}

async function openNewArticleForm(page: Page): Promise<void> {
    await page.goto('/admin/articles');
    // An empty list also shows "New article" in its empty state; the page
    // header action comes first in the document.
    await page.getByRole('link', { name: 'New article' }).first().click();
    await expect(
        page.getByRole('heading', { name: 'New article', level: 1 }),
    ).toBeVisible();
}

async function saveNewArticle(page: Page): Promise<void> {
    await page
        .getByRole('tabpanel')
        .getByRole('button', { name: 'Save changes' })
        .click();
    await expect(page).toHaveURL(/\/admin\/articles\/\d+\/edit$/);
    await expect(page.getByText('Article created.')).toBeVisible();
}

// One admin page per file, restored from the session saved by auth.setup.ts
// (Fortify allows 5 logins per minute and account).
test.describe('articles', () => {
    test.describe.configure({ mode: 'serial' });

    let page: Page;

    test.beforeAll(async ({ browser }) => {
        page = await signedInPage(browser, 'admin');
    });

    test.afterAll(async () => {
        await page.close();
    });

    test('admin publishes a bilingual article, edits its title and deletes it after confirmation', async ({
        browser,
    }) => {
        const article = syntheticArticle();
        const editedTitle = `${article.en.title} edited`;

        await openNewArticleForm(page);

        await fillTranslation(page, article.en);
        await page.getByRole('tab', { name: /^Polski/ }).click();
        await fillTranslation(page, article.pl);
        await saveNewArticle(page);

        // A guest browser: public visibility must not depend on the admin session.
        const visitor = await browser.newPage();

        await visitor.goto('/articles');
        await expect(
            visitor.getByRole('link', { name: article.en.title }),
        ).toBeVisible();

        let response = await visitor.goto(`/articles/${article.en.slug}`);
        expect(response?.status()).toBe(200);
        await expect(
            visitor.getByRole('heading', { name: article.en.title, level: 1 }),
        ).toBeVisible();
        await expect(visitor.getByText(article.en.body)).toBeVisible();

        response = await visitor.goto(`/pl/articles/${article.pl.slug}`);
        expect(response?.status()).toBe(200);
        await expect(
            visitor.getByRole('heading', { name: article.pl.title, level: 1 }),
        ).toBeVisible();

        // An existing slug is kept when the title changes.
        await page.getByRole('tab', { name: /^English/ }).click();
        const panel = page.getByRole('tabpanel');
        await panel
            .getByRole('textbox', { name: 'Title', exact: true })
            .fill(editedTitle);
        await expect(panel.getByLabel('Slug')).toHaveValue(article.en.slug);
        await panel.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Article saved.')).toBeVisible();

        await visitor.goto(`/articles/${article.en.slug}`);
        await expect(
            visitor.getByRole('heading', { name: editedTitle, level: 1 }),
        ).toBeVisible();

        await page.goto(
            `/admin/articles?search=${encodeURIComponent(article.en.slug)}`,
        );
        await page
            .getByRole('button', { name: `Actions for ${editedTitle}` })
            .click();
        await page.getByRole('menuitem', { name: 'Delete' }).click();

        const dialog = page.getByRole('dialog', {
            name: 'Delete this article?',
        });
        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'Move to trash' }).click();

        await expect(
            page.getByText('Article moved to the trash.'),
        ).toBeVisible();
        await expect(dialog).toBeHidden();
        await expect(page.getByRole('link', { name: editedTitle })).toHaveCount(
            0,
        );

        response = await visitor.goto(`/articles/${article.en.slug}`);
        expect(response?.status()).toBe(404);
        response = await visitor.goto(`/pl/articles/${article.pl.slug}`);
        expect(response?.status()).toBe(404);
        await visitor.goto('/articles');
        await expect(
            visitor.getByRole('link', { name: editedTitle }),
        ).toHaveCount(0);
        await visitor.close();
    });

    test('article scheduled for a future date stays hidden from visitors', async ({
        request,
    }) => {
        const { en: article } = syntheticArticle();

        await openNewArticleForm(page);
        await fillTranslation(page, article, '2099-12-31');
        await saveNewArticle(page);

        // The signed preview renders the unpublished version in a new tab.
        const [preview] = await Promise.all([
            page.waitForEvent('popup'),
            page.getByRole('link', { name: /^Preview: English/ }).click(),
        ]);
        await expect(
            preview.getByRole('heading', { name: article.title, level: 1 }),
        ).toBeVisible();
        await expect(
            preview
                .getByRole('status')
                .filter({ hasText: 'Preview — not public' }),
        ).toContainText('Status: scheduled for');
        await expect(preview.getByText(article.body)).toBeVisible();
        await preview.close();

        await page.goto(
            `/admin/articles?search=${encodeURIComponent(article.slug)}`,
        );
        const row = page
            .getByRole('row')
            .filter({ has: page.getByRole('link', { name: article.title }) });
        await expect(row.getByText('Scheduled')).toBeVisible();

        const response = await request.get(`/articles/${article.slug}`);
        expect(response.status()).toBe(404);
        const list = await (await request.get('/articles')).text();
        expect(list).not.toContain(article.title);

        // Clean up through the edit screen's own delete action.
        await row.getByRole('link', { name: article.title }).click();
        await page.getByRole('button', { name: 'Delete article' }).click();
        await page
            .getByRole('dialog', { name: 'Delete this article?' })
            .getByRole('button', { name: 'Move to trash' })
            .click();
        await expect(
            page.getByText('Article moved to the trash.'),
        ).toBeVisible();
        await expect(page).toHaveURL(/\/admin\/articles$/);
    });

    test('a markdown body written in the source mode renders its structure for visitors', async ({
        browser,
    }) => {
        const id = uniqueId();
        const title = `E2E markdown ${id}`;
        const slug = `e2e-markdown-${id}`;
        const markdown = [
            '## Markdown heading',
            '',
            'A paragraph with **bold text** and a [link](https://example.com).',
            '',
            '- first item',
            '- second item',
            '',
            '```php',
            'echo 1;',
            '```',
            '',
            '[Skip down](#ścieżka-żądania)',
            '',
            ...Array.from({ length: 40 }, (_, line) => `Filler ${line}.\n`),
            '## Ścieżka żądania',
            '',
            ...Array.from({ length: 40 }, (_, line) => `Closing ${line}.\n`),
        ].join('\n');

        await openNewArticleForm(page);
        const panel = page.getByRole('tabpanel');
        await panel
            .getByRole('textbox', { name: 'Title', exact: true })
            .fill(title);
        await expect(panel.getByLabel('Slug')).toHaveValue(slug);

        // The source mode edits the raw markdown; the visual mode is offered
        // only for a body the editor would store unchanged.
        const mode = panel.getByRole('group', { name: 'Editing mode' });
        await mode.getByRole('button', { name: 'Source' }).click();
        await panel.getByRole('textbox', { name: 'Content' }).fill(markdown);
        await expect(
            mode.getByRole('button', { name: 'Visual' }),
        ).toBeEnabled();

        await panel.getByRole('combobox', { name: 'Status' }).click();
        await page.getByRole('option', { name: 'Published' }).click();
        await saveNewArticle(page);

        const visitor = await browser.newPage();
        const response = await visitor.goto(`/articles/${slug}`);
        expect(response?.status()).toBe(200);
        // The structure is in the first HTML, before hydration.
        expect(await response?.text()).toContain('Markdown heading');
        await expect(
            visitor.getByRole('heading', {
                name: 'Markdown heading',
                level: 2,
            }),
        ).toBeVisible();
        await expect(
            visitor.getByRole('listitem').filter({ hasText: 'first item' }),
        ).toBeVisible();
        await expect(
            visitor.getByRole('link', { name: 'link', exact: true }),
        ).toHaveAttribute('href', 'https://example.com');
        await expect(visitor.locator('pre code')).toContainText('echo 1;');
        // An anchor to a heading with Polish letters moves the page there.
        const target = visitor.getByRole('heading', {
            name: 'Ścieżka żądania',
        });
        await expect(target).not.toBeInViewport();
        await visitor.getByRole('link', { name: 'Skip down' }).click();
        await expect(target).toBeInViewport();
        await expect(visitor).toHaveURL(/#sciezka-zadania$/);
        await visitor.close();

        // A table has no node in the visual schema: the mode stays closed
        // and the reason is shown next to the switch.
        await mode.getByRole('button', { name: 'Source' }).click();
        await panel
            .getByRole('textbox', { name: 'Content' })
            .fill('| Service | Price |\n| --- | --- |\n| Audit | 1000 |');
        await expect(
            mode.getByRole('button', { name: 'Visual' }),
        ).toBeDisabled();
        await expect(panel.getByText(/contains a table/)).toBeVisible();

        await page.getByRole('button', { name: 'Delete article' }).click();
        await page
            .getByRole('dialog', { name: 'Delete this article?' })
            .getByRole('button', { name: 'Move to trash' })
            .click();
        await expect(
            page.getByText('Article moved to the trash.'),
        ).toBeVisible();
    });
});
