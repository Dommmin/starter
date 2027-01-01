import { expect, test } from '@playwright/test';
import { demoSet, journeysOf } from './demo-journeys';

/**
 * The path every industry site depends on: home → project → service →
 * contact, in the same tab, in both languages of the demo set. A set without
 * projects goes home → service → contact. The full suite
 * runs it on the neutral set (PrepareE2eCommand seeds its catalog and the
 * portfolio section), `make e2e SET=<key>` on a chosen one.
 */
const contactLabels = {
    en: { contact: 'Get in touch', send: 'Send message' },
    pl: { contact: 'Skontaktuj się z nami', send: 'Wyślij wiadomość' },
} as const;

test.describe(`catalog journey of the ${demoSet} demo set`, () => {
    for (const journey of journeysOf(demoSet)) {
        const { contact, send } = contactLabels[journey.locale];
        const pricing = journey.pricing;
        if (pricing) {
            test(`${journey.locale}: selecting a price carries an editable service into the form`, async ({
                page,
            }) => {
                await page.goto(pricing.path);
                await page
                    .locator(
                        `[data-slot="price-list"] a[href$="#service=${pricing.value}"]`,
                    )
                    .click();
                await expect(page).toHaveURL(
                    `${pricing.destination}#service=${pricing.value}`,
                );
                const selection = page.locator(
                    `select[name="fields[${pricing.field}]"]`,
                );
                await expect(selection).toHaveValue(pricing.value);
                await page.goto(pricing.destination + '#service=unknown');
                await page.reload();
                await expect(selection).toHaveValue('');
            });
        }
        const alternate =
            journey.locale === 'en' ? /hreflang="pl"/i : /hreflang="en"/i;
        const { project, projectPath } = journey;
        const route =
            project === undefined
                ? 'home → service'
                : 'home → project → service';
        test(`${journey.locale}: ${route} → contact in one tab`, async ({
            page,
            request,
        }) => {
            // First HTML, before any JavaScript runs. Links are absolute
            // (http://web/...): match the path and the closing quote.
            const homeHtml = await (await request.get(journey.home)).text();
            // The page that carries the head of the journey: the project, or
            // the service when the set has no projects.
            let headPath = journey.servicePath;
            let headHtml: string;

            if (project !== undefined && projectPath !== undefined) {
                expect(homeHtml).toContain(project);
                expect(homeHtml).toContain(`${projectPath}"`);

                const projectResponse = await request.get(projectPath);
                expect(projectResponse.status()).toBe(200);
                headPath = projectPath;
                headHtml = await projectResponse.text();
                expect(headHtml).toContain(project);
                expect(headHtml).toContain(journey.service);
            } else {
                expect(homeHtml).toContain(journey.service);
                expect(homeHtml).toContain(`${journey.servicePath}"`);

                const serviceResponse = await request.get(journey.servicePath);
                expect(serviceResponse.status()).toBe(200);
                headHtml = await serviceResponse.text();
                expect(headHtml).toContain(journey.service);
            }

            expect(headHtml, headPath).toMatch(
                /<link rel="canonical" href="[^"]+"/,
            );
            // Attribute names are case-insensitive; the SSR head writes `hrefLang`.
            expect(headHtml, headPath).toMatch(alternate);
            expect(headHtml, headPath).toMatch(
                /<meta name="description" content="[^"]+"/,
            );

            await page.goto(journey.home);
            await expect(page.locator('html')).toHaveAttribute(
                'lang',
                journey.locale,
            );

            if (project !== undefined && projectPath !== undefined) {
                const projectLink = page
                    .locator(`a[href$="${projectPath}"]`)
                    .first();
                await expect(projectLink).not.toHaveAttribute(
                    'target',
                    '_blank',
                );
                await projectLink.click();
                await expect(page).toHaveURL(new RegExp(`${projectPath}$`));
                await expect(
                    page.getByRole('heading', { level: 1, name: project }),
                ).toBeVisible();
            }

            await page
                .locator(`main a[href$="${journey.servicePath}"]`)
                .first()
                .click();
            await expect(page).toHaveURL(new RegExp(`${journey.servicePath}$`));
            await expect(
                page.getByRole('heading', { level: 1, name: journey.service }),
            ).toBeVisible();

            if (pricing) {
                await page
                    .locator(`main a[href*="${pricing.destination}#service="]`)
                    .click();
                await expect(
                    page.locator(`select[name="fields[${pricing.field}]"]`),
                ).not.toHaveValue('');
                return;
            }

            // On a page without the contact section the link opens the form
            // in a dialog (contact-modal-layout) and keeps the visitor here.
            await page
                .getByRole('link', { name: journey.contactLabel ?? contact })
                .click();
            await expect(
                page
                    .getByRole('dialog')
                    .getByRole('button', { name: journey.submitLabel ?? send }),
            ).toBeVisible();
            await expect(page).toHaveURL(new RegExp(`${journey.servicePath}$`));

            expect(page.context().pages()).toHaveLength(1);
        });
    }
});
