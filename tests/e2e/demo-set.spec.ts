import { expect, test } from '@playwright/test';

/**
 * The path every industry site depends on: home → project → service →
 * contact, in the same tab, in both languages of the neutral demo set
 * (PrepareE2eCommand seeds its catalog and the portfolio section).
 */
const journeys = [
    {
        locale: 'en',
        home: '/',
        project: 'Riverside office',
        projectPath: '/projects/riverside-office',
        alternate: /hreflang="pl"/i,
        service: 'Consulting',
        servicePath: '/services/consulting',
        contact: 'Talk to us about your project',
        send: 'Send message',
    },
    {
        locale: 'pl',
        home: '/pl',
        project: 'Biuro nad rzeką',
        projectPath: '/pl/projects/biuro-nad-rzeka',
        alternate: /hreflang="en"/i,
        service: 'Doradztwo',
        servicePath: '/pl/services/doradztwo',
        contact: 'Porozmawiaj z nami o swoim projekcie',
        send: 'Wyślij wiadomość',
    },
];

test.describe('catalog journey of the neutral demo set', () => {
    for (const journey of journeys) {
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
            expect(projectHtml).toMatch(journey.alternate);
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
            await page.getByRole('link', { name: journey.contact }).click();
            await expect(
                page
                    .getByRole('dialog')
                    .getByRole('button', { name: journey.send }),
            ).toBeVisible();
            await expect(page).toHaveURL(new RegExp(`${journey.servicePath}$`));

            expect(page.context().pages()).toHaveLength(1);
        });
    }
});
