import { expect, test, type Browser, type Page } from '@playwright/test';
import { signedInPage } from './support';

/** The longest allowed label (40 characters) with nowhere to break. */
const LONG_LABEL = 'Abcdefghij'.repeat(4);

async function addView(
    page: Page,
    position: number,
    view: { label: string; title: string; button: string },
): Promise<void> {
    await page.getByRole('button', { name: 'Add view' }).click();
    const item = page.getByRole('group', { name: `View ${position}` });
    await item.getByLabel(/^Name on the switcher/).fill(view.label);
    await item.getByLabel(/^Heading/).fill(view.title);
    await item.getByLabel(/^Text/).fill(`Synthetic text of view ${position}.`);
    await item.getByRole('combobox', { name: 'Button: target' }).click();
    await page
        .getByRole('option', { name: 'Contact form on this page' })
        .click();
    await item.getByLabel('Button: label').fill(view.button);
}

async function openSection(page: Page): Promise<void> {
    await page.goto('/admin/home-sections?locale=en');
    await page.getByRole('link', { name: /View switcher/ }).click();
    await expect(page).toHaveURL(/\/admin\/home-sections\/\d+\/edit$/);
}

async function saveSection(page: Page): Promise<void> {
    const saved = page.waitForResponse(
        (response) =>
            response.request().method() !== 'GET' &&
            response.url().includes('/admin/home-sections/'),
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saved;
}

async function setVisible(page: Page, visible: boolean): Promise<void> {
    await page.goto('/admin/home-sections?locale=en');
    const toggle = page.getByRole('switch', { name: /View switcher/ });
    if ((await toggle.isChecked()) !== visible) {
        await toggle.click();
    }
    await expect(toggle).toBeChecked({ checked: visible });
}

async function checkSwitcher(
    browser: Browser,
    javaScriptEnabled: boolean,
): Promise<void> {
    const context = await browser.newContext({
        javaScriptEnabled,
        viewport: { width: 320, height: 640 },
    });
    const page = await context.newPage();
    try {
        await page.goto('/');
        const section = page.locator('#switcher');
        const radios = section.getByRole('radio');
        const first = section.getByRole('heading', { name: 'First view' });
        const second = section.getByRole('heading', { name: 'Second view' });
        const firstAction = section.getByRole('link', { name: 'Ask first' });
        const secondAction = section.getByRole('link', { name: 'Ask second' });
        await section.scrollIntoViewIfNeeded();

        await expect(first).toBeVisible();
        await expect(second).toBeHidden();
        await expect(secondAction).toHaveCount(0);

        // Tab goes from the chosen option to the action of its view only.
        await radios.first().focus();
        await page.keyboard.press('Tab');
        await expect(firstAction).toBeFocused();

        await radios.first().focus();
        await page.keyboard.press('ArrowRight');
        await expect(radios.nth(1)).toBeChecked();
        await expect(second).toBeVisible();
        await expect(first).toBeHidden();
        await page.keyboard.press('Tab');
        await expect(secondAction).toBeFocused();

        await section.getByText(LONG_LABEL).click();
        await expect(first).toBeVisible();
        await expect(second).toBeHidden();

        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(overflow).toBe(0);
        const labelRight = await section
            .getByText(LONG_LABEL)
            .evaluate((label) => label.getBoundingClientRect().right);
        expect(labelRight).toBeLessThanOrEqual(320);
    } finally {
        await context.close();
    }
}

test('the view switcher shows one view at a time, with and without scripts', async ({
    browser,
}) => {
    const admin = await signedInPage(browser, 'admin');
    try {
        await openSection(admin);
        // Leftovers of an earlier run would shift the positions.
        const remove = admin.getByRole('button', { name: /^Remove/ });
        while ((await remove.count()) > 0) {
            await remove.first().click();
        }
        await addView(admin, 1, {
            label: LONG_LABEL,
            title: 'First view',
            button: 'Ask first',
        });
        await addView(admin, 2, {
            label: 'Bath',
            title: 'Second view',
            button: 'Ask second',
        });
        await saveSection(admin);
        await setVisible(admin, true);

        await checkSwitcher(browser, true);
        await checkSwitcher(browser, false);
    } finally {
        await setVisible(admin, false);
        await admin.context().close();
    }
});
