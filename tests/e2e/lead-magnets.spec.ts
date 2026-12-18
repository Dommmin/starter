import { expect, test, type Page } from '@playwright/test';
import { hydrationProblems, signedInPage, uniqueId } from './support';

/** Mail sink of the local stack (Mailpit API). */
const mailpitUrl = process.env.E2E_MAILPIT_URL ?? 'http://localhost:8025';

type MailpitMessage = { ID: string; Subject: string };
type MailpitSearch = { messages: MailpitMessage[]; messages_count: number };

/** First message Mailpit holds for the address, or null while none arrived. */
async function latestMail(
    request: Page['request'],
    email: string,
): Promise<MailpitMessage | null> {
    const response = await request.get(
        `${mailpitUrl}/api/v1/search?query=${encodeURIComponent(`to:"${email}"`)}`,
    );

    if (!response.ok()) {
        return null;
    }

    const body = (await response.json()) as MailpitSearch;

    return body.messages[0] ?? null;
}

/** Body of one message, so the links of the mails can be followed. */
async function mailHtml(request: Page['request'], id: string): Promise<string> {
    const response = await request.get(`${mailpitUrl}/api/v1/message/${id}`);

    expect(response.ok()).toBe(true);

    const body = (await response.json()) as { HTML: string };

    return body.HTML;
}

/** First link of the message that points at the given path. */
function linkTo(html: string, path: string): string {
    const match = html.match(
        new RegExp(`href="([^"]*${path.replace(/\//g, '\\/')}[^"]*)"`),
    );

    expect(match, `link to ${path} in the mail`).not.toBeNull();

    return (match?.[1] ?? '').replaceAll('&amp;', '&');
}

test.describe('lead magnets', () => {
    test('a reader asks for a material, confirms, and downloads it', async ({
        browser,
        request,
    }) => {
        const id = uniqueId();
        const slug = `e2e-material-${id}`;
        const title = `E2E material ${id}`;
        const email = `e2e-magnet-${id}@example.test`;

        const admin = await signedInPage(browser, 'admin');
        await admin.goto('/admin/lead-magnets/create');
        await admin
            .getByLabel(/^Title/)
            .first()
            .fill(title);
        await admin
            .getByLabel(/^Description/)
            .first()
            .fill('Synthetic description of the E2E material.');
        await admin
            .getByLabel(/^Button label/)
            .first()
            .fill('Send me the material');
        await admin.getByLabel(/^Address/).fill(slug);
        // The library of the E2E database always holds the prepared file.
        await admin.getByRole('combobox', { name: /^File/ }).click();
        await admin.getByRole('option').first().click();
        await admin.getByRole('button', { name: 'Save material' }).click();
        await expect(admin).toHaveURL(/\/admin\/lead-magnets\/\d+\/edit$/);

        const guest = await browser.newPage();
        expect(await hydrationProblems(guest, `/materials/${slug}`)).toEqual(
            [],
        );
        await expect(
            guest.getByRole('heading', { level: 1, name: title }),
        ).toBeVisible();

        await guest.getByLabel('E-mail address').fill(email);
        await guest.getByRole('checkbox').check();
        await guest
            .getByRole('button', { name: 'Send me the material' })
            .click();
        await expect(
            guest.getByText('Check your inbox', { exact: false }),
        ).toBeVisible();

        // The address is new, so the material comes with the confirmation.
        await expect
            .poll(
                async () => (await latestMail(request, email))?.Subject ?? null,
                { timeout: 20_000, message: 'confirmation mail in Mailpit' },
            )
            .toContain('Confirm');

        const confirmation = await latestMail(request, email);
        await guest.goto(
            linkTo(await mailHtml(request, confirmation?.ID ?? ''), '/confirm'),
        );
        await expect(guest.getByRole('heading', { level: 1 })).toContainText(
            /confirm|subscription/i,
        );

        await expect
            .poll(
                async () => (await latestMail(request, email))?.Subject ?? null,
                { timeout: 20_000, message: 'material mail in Mailpit' },
            )
            .toContain(title);

        const delivery = await latestMail(request, email);
        const download = await guest.request.get(
            linkTo(await mailHtml(request, delivery?.ID ?? ''), '/materials/'),
        );

        expect(download.status()).toBe(200);
        expect(download.headers()['content-disposition']).toContain(
            'attachment',
        );

        await guest.close();

        // The shared E2E database keeps materials between runs.
        await admin.goto('/admin/lead-magnets');
        await admin.getByRole('link', { name: title }).click();
        await admin.getByRole('button', { name: 'Delete material' }).click();
        await admin
            .getByRole('button', { name: 'Delete', exact: true })
            .click();
        await expect(admin).toHaveURL(/\/admin\/lead-magnets$/);
        await admin.close();
    });
});
