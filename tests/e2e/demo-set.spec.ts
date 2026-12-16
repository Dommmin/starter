import { expect, test } from '@playwright/test';
import { demoSet, journeysOf } from './demo-journeys';

/**
 * The path every industry site depends on: home → project → service →
 * contact, in the same tab, in both languages of the demo set. The full suite
 * runs it on the neutral set (PrepareE2eCommand seeds its catalog and the
 * portfolio section), `make e2e SET=<key>` on a chosen one.
 */
const contactLabels = {
    en: { contact: 'Talk to us about your project', send: 'Send message' },
    pl: {
        contact: 'Porozmawiaj z nami o swoim projekcie',
        send: 'Wyślij wiadomość',
    },
} as const;

test.describe(`catalog journey of the ${demoSet} demo set`, () => {
    for (const journey of journeysOf(demoSet)) {
        const { contact, send } = contactLabels[journey.locale];
        const alternate =
            journey.locale === 'en' ? /hreflang="pl"/i : /hreflang="en"/i;
        test(`${journey.locale}: home → project → service → contact in one tab`, async ({
            page,
            request,
        }) => {
            // First HTML, before any JavaScript runs.
            const homeHtml = await (await request.get(journey.home)).text();
            expect(homeHtml).toContain(journey.project);
            // Links are absolute (http://web/...): match the path and the closing quote.
            expect(homeHtml).toContain(`${journey.projectPath}"`);

            const projectResponse = await request.get(journey.projectPath);
            expect(projectResponse.status()).toBe(200);
            const projectHtml = await projectResponse.text();
            expect(projectHtml).toContain(journey.project);
            expect(projectHtml).toContain(journey.service);
            expect(projectHtml).toMatch(/<link rel="canonical" href="[^"]+"/);
            // Attribute names are case-insensitive; the SSR head writes `hrefLang`.
            expect(projectHtml).toMatch(alternate);
            expect(projectHtml).toMatch(
                /<meta name="description" content="[^"]+"/,
            );

            await page.goto(journey.home);
            await expect(page.locator('html')).toHaveAttribute(
                'lang',
                journey.locale,
            );

            const projectLink = page
                .locator(`a[href$="${journey.projectPath}"]`)
                .first();
            await expect(projectLink).not.toHaveAttribute('target', '_blank');
            await projectLink.click();
            await expect(page).toHaveURL(new RegExp(`${journey.projectPath}$`));
            await expect(
                page.getByRole('heading', { level: 1, name: journey.project }),
            ).toBeVisible();

            await page
                .locator(`main a[href$="${journey.servicePath}"]`)
                .first()
                .click();
            await expect(page).toHaveURL(new RegExp(`${journey.servicePath}$`));
            await expect(
                page.getByRole('heading', { level: 1, name: journey.service }),
            ).toBeVisible();

            // On a page without the contact section the link opens the form
            // in a dialog (contact-modal-layout) and keeps the visitor here.
            await page.getByRole('link', { name: contact }).click();
            await expect(
                page.getByRole('dialog').getByRole('button', { name: send }),
            ).toBeVisible();
            await expect(page).toHaveURL(new RegExp(`${journey.servicePath}$`));

            expect(page.context().pages()).toHaveLength(1);
        });
    }
});
