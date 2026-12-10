import { expect, test, type Page } from '@playwright/test';
import { hydrationProblems, signedInPage, uniqueId } from './support';

const BODY = [
    '## First step',
    '',
    'Synthetic paragraph of the first step.',
    '',
    '## Second step',
    '',
    ...Array.from({ length: 30 }, () => 'Synthetic filler paragraph.\n'),
    '## Third step',
    '',
    'Synthetic paragraph of the third step.',
].join('\n');

async function publishPart(
    admin: Page,
    slug: string,
    series: string,
    part: number,
    tag: string,
): Promise<void> {
    await admin.goto('/admin/articles/create');
    const panel = admin.getByRole('tabpanel');
    await panel.getByRole('textbox', { name: 'Title', exact: true }).fill(slug);
    await expect(panel.getByLabel('Slug')).toHaveValue(slug);
    await panel
        .getByRole('group', { name: 'Editing mode' })
        .getByRole('button', { name: 'Source' })
        .click();
    await panel.getByRole('textbox', { name: 'Content' }).fill(BODY);
    await panel.getByRole('combobox', { name: 'Status' }).click();
    await admin.getByRole('option', { name: 'Published' }).click();
    // Series and tags start folded.
    await panel.getByRole('button', { name: /^Series/ }).click();
    await panel.getByRole('button', { name: /^Tags/ }).click();
    await panel.getByRole('combobox', { name: 'Series' }).click();
    await admin.getByRole('option', { name: series }).click();
    await panel.getByLabel('Part number').fill(String(part));
    await panel.getByRole('combobox', { name: 'Tags' }).click();
    await admin.getByRole('option', { name: tag }).click();
    await admin.keyboard.press('Escape');
    await panel.getByRole('button', { name: 'Save changes' }).click();
    await expect(admin).toHaveURL(/\/admin\/articles\/\d+\/edit$/);
}

test.describe('article extras', () => {
    test('a series, contents, neighbours and a call to action reach the reader', async ({
        browser,
    }, testInfo) => {
        const id = uniqueId();
        const series = `E2E series ${id}`;
        const cta = `E2E offer ${id}`;
        const first = `e2e-part-one-${id}`;
        const second = `e2e-part-two-${id}`;

        const admin = await signedInPage(browser, 'admin');

        const tag = `E2E tag ${id}`;
        await admin.goto('/admin/tags/create');
        await admin.getByLabel(/^Name \(English\)/).fill(tag);
        await admin.getByLabel(/^Filter address/).fill(`e2e-tag-${id}`);
        await admin.getByRole('button', { name: 'Save tag' }).click();
        await expect(admin).toHaveURL(/\/admin\/tags\/\d+\/edit$/);
        const tagUrl = admin.url();

        await admin.goto('/admin/article-series/create');
        await admin.getByLabel('Name (English)').fill(series);
        await admin.getByRole('button', { name: 'Save series' }).click();
        await expect(admin).toHaveURL(/\/admin\/article-series\/\d+\/edit$/);
        const seriesUrl = admin.url();

        await admin.goto('/admin/article-ctas/create');
        await admin
            .getByLabel(/^Title/)
            .first()
            .fill(cta);
        await admin.getByLabel(/^Text/).first().fill('Synthetic offer text.');
        await admin
            .getByLabel(/^Button label/)
            .first()
            .fill('Write to us');
        await admin
            .getByLabel(/^Button address/)
            .first()
            .fill('/articles');
        await admin.getByRole('switch', { name: 'Default box' }).click();
        await admin.getByRole('button', { name: 'Save box' }).click();
        await expect(admin).toHaveURL(/\/admin\/article-ctas\/\d+\/edit$/);
        const ctaUrl = admin.url();

        await publishPart(admin, first, series, 1, tag);
        await publishPart(admin, second, series, 2, tag);

        const guest = await browser.newPage();
        expect(await hydrationProblems(guest, `/articles/${second}`)).toEqual(
            [],
        );

        const box = guest.getByRole('navigation', {
            name: `Series: ${series}`,
        });
        await expect(box.getByRole('link', { name: first })).toBeVisible();
        await expect(box.locator('[aria-current="page"]')).toHaveText(second);
        await expect(guest.getByText(/min read/)).toBeVisible();
        await expect(
            guest.getByRole('link', { name: `Previous article ${first}` }),
        ).toBeVisible();
        await expect(
            guest.getByRole('complementary', { name: cta }),
        ).toBeVisible();

        await expect(
            guest
                .getByRole('region', { name: 'Related articles' })
                .getByRole('link'),
        ).toHaveCount(1);

        const contents = guest.getByRole('navigation', { name: 'Contents' });
        await contents.getByRole('link', { name: 'Third step' }).click();
        await expect(
            guest.getByRole('heading', { name: 'Third step' }),
        ).toBeInViewport();

        for (const colorScheme of ['light', 'dark'] as const) {
            for (const [device, viewport] of [
                ['phone', { width: 390, height: 844 }],
                ['desktop', { width: 1280, height: 900 }],
            ] as const) {
                await guest.emulateMedia({ colorScheme });
                await guest.setViewportSize(viewport);
                await guest.goto(`/articles/${second}`);
                await guest.waitForLoadState('networkidle');
                await guest.screenshot({
                    path: testInfo.outputPath(`${device}-${colorScheme}.png`),
                    fullPage: true,
                });
            }
        }

        await guest.close();

        // The shared E2E database keeps series and boxes between runs.
        await admin.goto(ctaUrl);
        await admin.getByRole('button', { name: 'Delete box' }).click();
        await admin
            .getByRole('button', { name: 'Delete', exact: true })
            .click();
        await expect(admin).toHaveURL(/\/admin\/article-ctas$/);
        await admin.goto(seriesUrl);
        await admin.getByRole('button', { name: 'Delete series' }).click();
        await admin
            .getByRole('button', { name: 'Delete', exact: true })
            .click();
        await expect(admin).toHaveURL(/\/admin\/article-series$/);
        await admin.goto(tagUrl);
        await admin.getByRole('button', { name: 'Delete tag' }).click();
        await admin
            .getByRole('button', { name: 'Delete', exact: true })
            .click();
        await expect(admin).toHaveURL(/\/admin\/tags$/);
        await admin.close();
    });
});
