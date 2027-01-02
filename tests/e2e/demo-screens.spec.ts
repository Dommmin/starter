import { expect, test } from '@playwright/test';
import { chosenDemoSet, journeysOf } from './demo-journeys';

/**
 * Screenshots for the visual review of a chosen demo set, plus the two
 * defects a script can see: a page wider than the screen and an image that
 * did not load. Defines no tests in the full suite.
 */
const widths = [360, 768, 1440] as const;
const schemes = ['light', 'dark'] as const;

for (const journey of chosenDemoSet ? journeysOf(chosenDemoSet) : []) {
    const prefix = journey.locale === 'pl' ? '/pl' : '';
    // A set without projects has neither the list nor a project page.
    const projectPaths =
        journey.projectPath === undefined
            ? []
            : [`${prefix}/projects`, journey.projectPath];
    const paths = [
        journey.home,
        ...projectPaths,
        `${prefix}/services`,
        journey.servicePath,
        ...journey.pages,
    ];

    for (const scheme of schemes) {
        for (const width of widths) {
            test(`${journey.locale} ${scheme} ${width}px`, async ({
                page,
            }, testInfo) => {
                await page.addInitScript((value) => {
                    localStorage.setItem('appearance', value);
                }, scheme);
                await page.emulateMedia({
                    colorScheme: scheme,
                    reducedMotion: 'reduce',
                });
                await page.setViewportSize({ width, height: 900 });

                for (const [index, path] of paths.entries()) {
                    // An error page has a heading too, so the status decides.
                    const response = await page.goto(path);
                    expect(response?.status(), path).toBe(200);
                    await expect(
                        page.getByRole('heading', { level: 1 }),
                    ).toBeVisible();

                    // Lazy images load only near the viewport, and an image in
                    // a closed view of the switcher cannot be scrolled to, so
                    // each one is asked to load now.
                    for (const image of await page.locator('main img').all()) {
                        await image.evaluate((element) => {
                            element.setAttribute('loading', 'eager');
                        });
                        await expect
                            .poll(
                                () =>
                                    image.evaluate(
                                        (element) =>
                                            element instanceof
                                                HTMLImageElement &&
                                            element.naturalWidth > 0,
                                    ),
                                { message: `image on ${path}` },
                            )
                            .toBe(true);
                    }

                    const overflow = await page.evaluate(
                        () =>
                            document.documentElement.scrollWidth -
                            document.documentElement.clientWidth,
                    );
                    expect
                        .soft(overflow, `${path} is wider than the screen`)
                        .toBeLessThanOrEqual(0);

                    await page.evaluate(() => window.scrollTo(0, 0));
                    await page.screenshot({
                        path: testInfo.outputPath(
                            `${index + 1}${path.replaceAll('/', '-')}.png`,
                        ),
                        fullPage: true,
                    });
                }
            });
        }
    }
}
