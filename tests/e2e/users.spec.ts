import AxeBuilder from '@axe-core/playwright';
import {
    expect,
    test,
    type APIRequestContext,
    type Locator,
    type Page,
} from '@playwright/test';
import { accounts, e2ePassword, logIn, uniqueId } from './support';

/** Mail sink of the local stack (Mailpit API). */
const mailpitUrl = process.env.E2E_MAILPIT_URL ?? 'http://localhost:8025';

async function openUserRow(page: Page, email: string, name: string) {
    await page.goto(`/admin/users?search=${encodeURIComponent(email)}`);
    await page.getByRole('button', { name: `Actions for ${name}` }).click();
}

/**
 * Account and role changes ask for the password only when the last
 * confirmation of this session is old, so the dialog may not appear.
 */
async function confirmPasswordIfAsked(page: Page, done: Locator) {
    const confirmation = page.getByRole('dialog', { name: 'Confirm password' });

    await expect(confirmation.or(done)).toBeVisible();

    if (await confirmation.isVisible()) {
        await confirmation
            .getByRole('textbox', { name: 'Password' })
            .fill(e2ePassword());
        await confirmation
            .getByRole('button', { name: 'Confirm password' })
            .click();
    }

    await expect(done).toBeVisible();
}

/** The link to the path in the mail with this subject, once it arrives. */
async function mailedLink(
    request: APIRequestContext,
    email: string,
    subject: string,
    path: string,
): Promise<string> {
    let id = '';

    await expect
        .poll(
            async () => {
                const response = await request.get(
                    `${mailpitUrl}/api/v1/search?query=${encodeURIComponent(`to:"${email}" subject:"${subject}"`)}`,
                );
                const found = response.ok()
                    ? (
                          (await response.json()) as {
                              messages: { ID: string }[];
                          }
                      ).messages
                    : [];
                id = found[0]?.ID ?? '';

                return id;
            },
            { timeout: 20_000, message: `"${subject}" mail in Mailpit` },
        )
        .not.toBe('');

    const response = await request.get(`${mailpitUrl}/api/v1/message/${id}`);
    const { HTML } = (await response.json()) as { HTML: string };
    const link = new RegExp(`href="([^"]*${path}[^"]*)"`).exec(HTML)?.[1];

    expect(link, `link to ${path} in the mail`).toBeDefined();

    return (link ?? '').replaceAll('&amp;', '&');
}

// One fresh admin login per file (Fortify allows 5 logins per minute and
// account): the journey confirms the password, which changes the server-side
// session, so it must not reuse the shared session saved by auth.setup.ts.
test.describe('user management', () => {
    test.describe.configure({ mode: 'serial' });

    let page: Page;

    test.beforeAll(async ({ browser }) => {
        // axe accepts only a page of an explicit context.
        page = await (await browser.newContext()).newPage();
        await logIn(page, 'admin');
    });

    test.afterAll(async () => {
        await page.context().close();
    });

    test('admin invites an editor, changes the role and deletes the account after confirmation', async ({
        request,
    }) => {
        const id = uniqueId();
        const user = {
            name: `E2E User ${id}`,
            email: `e2e-user-${id}@example.test`,
        };

        await page.goto('/admin/users');
        await page.getByRole('link', { name: 'New user' }).click();
        await expect(
            page.getByRole('heading', { name: 'New user', level: 1 }),
        ).toBeVisible();

        await page.getByLabel('Name').fill(user.name);
        await page.getByLabel('Email').fill(user.email);
        await page.getByRole('combobox', { name: 'Role' }).click();
        await page.getByRole('option', { name: 'Editor' }).click();
        await page.getByRole('button', { name: 'Save changes' }).click();

        // Account management requires a recent password confirmation; the
        // dialog resumes the pending request (fresh session = always asked).
        const confirmation = page.getByRole('dialog', {
            name: 'Confirm password',
        });
        await confirmation
            .getByRole('textbox', { name: 'Password' })
            .fill(e2ePassword());
        await confirmation
            .getByRole('button', { name: 'Confirm password' })
            .click();

        await expect(page).toHaveURL(/\/admin\/users\/\d+\/edit$/);
        await expect(
            page.getByText('User created. An invitation email is on its way.'),
        ).toBeVisible();
        await expect(page.getByRole('combobox', { name: 'Role' })).toHaveText(
            'Editor',
        );

        // The queued invitation (set-password link) reaches the mail sink.
        await expect
            .poll(
                async () => {
                    const response = await request.get(
                        `${mailpitUrl}/api/v1/search?query=${encodeURIComponent(`to:"${user.email}"`)}`,
                    );

                    return response.ok()
                        ? (
                              (await response.json()) as {
                                  messages_count: number;
                              }
                          ).messages_count
                        : 0;
                },
                { timeout: 20_000, message: 'invitation mail in Mailpit' },
            )
            .toBe(1);

        await page.getByRole('combobox', { name: 'Role' }).click();
        await page.getByRole('option', { name: 'Administrator' }).click();
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('User saved.')).toBeVisible();

        await page.reload();
        await expect(page.getByRole('combobox', { name: 'Role' })).toHaveText(
            'Administrator',
        );

        await page.getByRole('button', { name: 'Delete user' }).click();
        const dialog = page.getByRole('dialog', { name: 'Delete this user?' });
        await expect(dialog).toBeVisible();
        await dialog
            .getByRole('button', { name: 'Delete permanently' })
            .click();

        await expect(page).toHaveURL(/\/admin\/users$/);
        await expect(page.getByText('User deleted.')).toBeVisible();

        await page.goto(
            `/admin/users?search=${encodeURIComponent(user.email)}`,
        );
        await expect(page.getByText('No users found')).toBeVisible();
    });

    test('admin can neither delete nor demote their own account', async () => {
        await openUserRow(page, accounts.admin, 'E2E Admin');
        await expect(
            page.getByRole('menuitem', { name: 'Edit' }),
        ).toBeVisible();
        await expect(
            page.getByRole('menuitem', { name: 'Delete' }),
        ).toHaveCount(0);

        await page.getByRole('menuitem', { name: 'Edit' }).click();
        await expect(page).toHaveURL(/\/admin\/users\/\d+\/edit$/);
        const ownId = /\/admin\/users\/(\d+)\/edit$/.exec(page.url())?.[1];

        await expect(
            page.getByRole('button', { name: 'Delete user' }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('combobox', { name: 'Role' }),
        ).toBeDisabled();
        await expect(
            page.getByText('You cannot change your own role.'),
        ).toBeVisible();

        // The backend denies the request the UI does not offer.
        const xsrf = (await page.context().cookies()).find(
            (cookie) => cookie.name === 'XSRF-TOKEN',
        );
        expect(xsrf).toBeDefined();
        const response = await page.request.delete(`/admin/users/${ownId}`, {
            headers: {
                'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''),
                Accept: 'text/html',
            },
            maxRedirects: 0,
        });
        expect(response.status()).toBe(403);

        await page.reload();
        await expect(
            page.getByRole('heading', { name: 'Edit user', level: 1 }),
        ).toBeVisible();
    });

    test('admin creates a panel role and the account that holds it gets only its sections', async ({
        browser,
        request,
    }) => {
        // Two mails to wait for, axe and about twenty page loads.
        test.setTimeout(120_000);

        const id = uniqueId();
        const role = `E2E role ${id}`;
        const service = `E2E service ${id}`;
        const user = {
            name: `E2E Member ${id}`,
            // The prefix lets app:e2e-prepare remove a leftover account.
            email: `e2e-user-role-${id}@example.test`,
            password: `E2e-Member-${id}!`,
        };

        // A record the view-only account will see in its list.
        await page.goto('/admin/services/create');
        await page
            .getByRole('textbox', { name: 'Name (English)', exact: true })
            .fill(service);
        await page
            .getByRole('textbox', {
                name: 'Description (English)',
                exact: true,
            })
            .fill('Synthetic description of the E2E service.');
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/services\/\d+\/edit$/);
        const serviceUrl = page.url();

        await page.goto('/admin/roles');
        await page.getByRole('link', { name: 'New role' }).click();
        await expect(
            page.getByRole('heading', { name: 'New role', level: 1 }),
        ).toBeVisible();
        await page.getByRole('textbox', { name: /^Role name/ }).fill(role);
        await page
            .getByRole('combobox', { name: 'Services', exact: true })
            .click();
        await page.getByRole('option', { name: 'View', exact: true }).click();
        await page.getByRole('combobox', { name: 'Tags', exact: true }).click();
        await page.getByRole('option', { name: 'Edit', exact: true }).click();

        // axe types its `page` from a newer playwright-core than the runner's.
        type AxeOptions = ConstructorParameters<typeof AxeBuilder>[0];
        // WCAG rules only: ResourceForm sections skip a heading level on every
        // form of the panel, which the best-practice rules report.
        const { violations } = await new AxeBuilder({
            page,
        } as unknown as AxeOptions)
            .include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
            .analyze();
        expect(violations).toEqual([]);

        await page.getByRole('button', { name: 'Save role' }).click();
        await confirmPasswordIfAsked(page, page.getByText('Role created.'));
        await expect(page).toHaveURL(/\/admin\/roles\/\d+\/edit$/);
        const roleUrl = page.url();

        await page.goto('/admin/users/create');
        await page.getByLabel('Name').fill(user.name);
        await page.getByLabel('Email').fill(user.email);
        await page.getByRole('combobox', { name: 'Role' }).click();
        await page.getByRole('option', { name: role }).click();
        await page.getByRole('button', { name: 'Save changes' }).click();
        await confirmPasswordIfAsked(
            page,
            page.getByText('User created. An invitation email is on its way.'),
        );
        const userUrl = page.url();

        // The invited person sets a password, signs in and verifies the
        // address: the panel asks for a verified one.
        const context = await browser.newContext();
        const member = await context.newPage();

        await member.goto(
            await mailedLink(
                request,
                user.email,
                'account',
                '/reset-password/',
            ),
        );
        await member.getByLabel(/^Password\*?$/).fill(user.password);
        await member.getByLabel(/^Confirm password\*?$/).fill(user.password);
        await member.getByRole('button', { name: 'Reset password' }).click();
        await expect(member).toHaveURL(/\/login$/);

        await member.getByLabel('Email address').fill(user.email);
        await member.getByLabel(/^Password\*?$/).fill(user.password);
        await member
            .getByRole('button', { name: 'Log in', exact: true })
            .click();
        await expect(member).not.toHaveURL(/\/login/);

        await member.goto('/admin');
        await expect(member).toHaveURL(/\/email\/verify/);
        await member
            .getByRole('button', { name: 'Resend verification email' })
            .click();
        await member.goto(
            await mailedLink(
                request,
                user.email,
                'Verify your email address',
                '/email/verify/',
            ),
        );
        await member.goto('/admin');
        await expect(member).toHaveURL(/\/admin$/);

        await expect(member.locator('aside nav a')).toHaveText([
            'Dashboard',
            'Tags',
            'Services',
        ]);

        await member.goto('/admin/services');
        await expect(member.getByText(service)).toBeVisible();
        await expect(
            member.getByRole('link', { name: 'New service' }),
        ).toHaveCount(0);
        await expect(member.getByRole('link', { name: service })).toHaveCount(
            0,
        );
        await expect(
            member.getByRole('button', { name: `Actions for ${service}` }),
        ).toHaveCount(0);

        await member.goto('/admin/tags');
        await expect(
            member.getByRole('link', { name: 'Add tag' }),
        ).toBeVisible();

        for (const address of [
            '/admin/services/create',
            new URL(serviceUrl).pathname,
            '/admin/users',
            '/admin/roles',
        ]) {
            const response = await member.goto(address);
            expect(response?.status(), address).toBe(403);
        }

        await context.close();

        // The role is in use, so it cannot be deleted.
        await page.goto(roleUrl);
        await expect(
            page.getByText(
                'You can delete this role once you give its accounts another one.',
            ),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Delete role' }),
        ).toHaveCount(0);

        await page.goto(userUrl);
        await page.getByRole('button', { name: 'Delete user' }).click();
        await page
            .getByRole('dialog', { name: 'Delete this user?' })
            .getByRole('button', { name: 'Delete permanently' })
            .click();
        await confirmPasswordIfAsked(page, page.getByText('User deleted.'));

        await page.goto(roleUrl);
        await page.getByRole('button', { name: 'Delete role' }).click();
        await page
            .getByRole('dialog', { name: 'Delete this role?' })
            .getByRole('button', { name: 'Delete', exact: true })
            .click();
        await confirmPasswordIfAsked(page, page.getByText('Role deleted.'));

        await page.goto(serviceUrl);
        await page.getByRole('button', { name: /^Delete/ }).click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: /^Delete/ })
            .click();
        await expect(page).toHaveURL(/\/admin\/services$/);
    });
});
