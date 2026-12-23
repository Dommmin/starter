import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminRolesCreate from './create';
import AdminRolesEdit from './edit';

type Editor = App.Data.Admin.Roles.RoleEditorData;
type Errors = Record<string, string>;

const submitMock = vi.fn();
const visitMock = vi.fn();
const deleteMock = vi.fn();
/** Answer of the server to the next save; null leaves the page as it is. */
let nextErrors: Errors | null = null;
let pageErrors: Errors = {};
const pageListeners = new Set<() => void>();
let editorProps: Editor;
let pageUrl = '/admin/roles/create';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: <Data extends object>(initial: Data) => {
            const [data, setData] = React.useState(initial);
            const transform = React.useRef<(value: Data) => unknown>(
                (value) => value,
            );

            return {
                data,
                errors: {},
                processing: false,
                isDirty: false,
                setData,
                setDefaults: () => {},
                transform: (callback: (value: Data) => unknown) => {
                    transform.current = callback;
                },
                submit: (
                    route: { url: string },
                    options: {
                        onError?: (errors: Errors) => void;
                        onSuccess?: (page: unknown) => void;
                    },
                ) => {
                    submitMock(route.url, transform.current(data));

                    pageErrors = nextErrors ?? {};
                    pageListeners.forEach((listener) => listener());

                    if (nextErrors) {
                        options.onError?.(nextErrors);
                    } else {
                        options.onSuccess?.({ props: editorProps });
                    }
                },
            };
        },
        usePage: () => {
            const [, rerender] = React.useReducer(
                (count: number) => count + 1,
                0,
            );
            React.useEffect(() => {
                pageListeners.add(rerender);

                return () => void pageListeners.delete(rerender);
            }, []);

            return {
                url: pageUrl,
                props: { ...editorProps, errors: pageErrors },
            };
        },
        router: {
            visit: (...args: unknown[]) => visitMock(...args),
            delete: (...args: unknown[]) => deleteMock(...args),
            on: () => () => {},
        },
        Head: () => null,
        Link: ({
            href,
            children,
        }: {
            href: string | { url: string };
            children: ReactNode;
        }) => (
            <a href={typeof href === 'string' ? href : href.url}>{children}</a>
        ),
    };
});

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const view = ['pages.view_any', 'pages.view'];
const edit = [...view, 'pages.update'];
const full = [...edit, 'pages.delete'];

function makeEditor(overrides: Partial<Editor> = {}): Editor {
    return {
        role: null,
        sections: [
            { id: 'pages', label: 'Pages', view, edit, full },
            {
                id: 'audit_logs',
                label: 'Audit log',
                view: ['audit_logs.view_any'],
                edit: ['audit_logs.view_any'],
                full: ['audit_logs.view_any'],
            },
        ],
        grantable: ['audit_logs.view_any', 'panel.access', ...full],
        templates: [
            { value: '2', label: 'Editor', permissions: edit },
            { value: '3', label: 'Viewer', permissions: view },
        ],
        can: { update: true, delete: false, copy: false },
        readOnlyReason: null,
        ...overrides,
    };
}

const shop = {
    id: 7,
    name: 'Shop',
    builtIn: false,
    usersCount: 0,
    permissions: ['panel.access', ...view].sort(),
    version: 'v1',
};

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'en',
            defaultLocale: 'en',
            messages: {
                admin: { roles: { notGrantable: 'Not to give: :sections' } },
            },
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const mountedRoots: Root[] = [];

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('main');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });

    return container;
}

/** The select whose label starts with the text. */
function select(container: HTMLElement, label: string): HTMLButtonElement {
    const id = Array.from(container.querySelectorAll('label')).find((node) =>
        node.textContent?.startsWith(label),
    )?.htmlFor;

    return container.querySelector<HTMLButtonElement>(`[id="${id}"]`)!;
}

async function open(trigger: HTMLElement): Promise<HTMLElement[]> {
    await act(async () => {
        trigger.focus();
        trigger.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
    });

    return Array.from(document.querySelectorAll('[role="option"]'));
}

async function choose(trigger: HTMLElement, label: string) {
    const option = (await open(trigger)).find(
        (node) => node.textContent === label,
    )!;

    await act(async () => {
        option.focus();
        option.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
    });
}

function button(label: string): HTMLButtonElement | undefined {
    return Array.from(document.querySelectorAll('button')).find((node) =>
        node.textContent?.startsWith(label),
    );
}

async function click(element: HTMLElement | null | undefined) {
    await act(async () => element!.click());
}

function describedBy(element: HTMLElement): string {
    return (element.getAttribute('aria-describedby') ?? '')
        .split(' ')
        .map((id) => document.getElementById(id)?.textContent ?? '')
        .join(' ');
}

/**
 * A save repeated after the password prompt: the page gets the answer, the
 * callbacks of the form do not run.
 */
async function answerWithoutCallbacks(editor: Editor, errors: Errors = {}) {
    await act(async () => {
        editorProps = editor;
        pageErrors = errors;
        pageListeners.forEach((listener) => listener());
    });
}

/** Dialogs give the focus back in a timer. */
async function settle() {
    await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
}

async function submit(container: HTMLElement) {
    await act(async () => {
        container
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
    });
}

beforeEach(() => {
    editorProps = makeEditor();
    pageUrl = '/admin/roles/create';
    nextErrors = null;
    pageErrors = {};
    submitMock.mockClear();
    visitMock.mockClear();
    deleteMock.mockClear();
});

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('role form', () => {
    it('sends the permissions of the chosen level', async () => {
        const container = await render(<AdminRolesCreate />);

        await choose(select(container, 'Pages'), 'admin.roles.levels.edit');
        await submit(container);

        expect(submitMock).toHaveBeenCalledWith('/admin/roles', {
            name: '',
            permissions: [...edit].sort(),
        });
    });

    it('offers only levels that differ', async () => {
        const container = await render(<AdminRolesCreate />);

        const options = await open(select(container, 'Audit log'));

        expect(options.map((option) => option.textContent)).toEqual([
            'admin.roles.levels.none',
            'admin.roles.levels.view',
        ]);
    });

    it('shows built-in roles read-only with a copy action', async () => {
        editorProps = makeEditor({
            role: {
                ...shop,
                id: 2,
                name: 'editor',
                builtIn: true,
                permissions: edit,
            },
            can: { update: false, delete: false, copy: true },
            readOnlyReason: 'built_in',
        });
        const container = await render(<AdminRolesEdit />);

        expect(container.textContent).toContain('admin.roles.copyAdvice');

        expect(container.textContent).toContain(
            'admin.roles.readOnly.built_in',
        );
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.edit',
        );
        expect(select(container, 'Pages').disabled).toBe(true);
        expect(container.querySelector('button[type="submit"]')).toBeNull();
        expect(
            container.querySelector('a[href="/admin/roles/create?from=2"]'),
        ).not.toBeNull();
    });

    it('does not advise copying a role the actor cannot copy', async () => {
        editorProps = makeEditor({
            role: { ...shop, id: 1, name: 'admin', builtIn: true },
            can: { update: false, delete: false, copy: false },
            readOnlyReason: 'built_in',
        });
        const container = await render(<AdminRolesEdit />);

        expect(container.textContent).toContain(
            'admin.roles.readOnly.built_in',
        );
        expect(container.textContent).not.toContain('admin.roles.copyAdvice');
        expect(button('admin.roles.actionCopy')).toBeUndefined();
        expect(container.querySelector('a[href*="from="]')).toBeNull();
    });

    it('disables levels the actor cannot grant and says why once', async () => {
        editorProps = makeEditor({ grantable: ['panel.access', ...view] });
        const container = await render(<AdminRolesCreate />);
        const pages = select(container, 'Pages');

        expect(describedBy(pages)).toContain('admin.roles.blockedLevels');
        expect(
            container.textContent?.split('admin.roles.blockedReason'),
        ).toHaveLength(2);

        const disabled = (await open(pages))
            .filter((option) => option.hasAttribute('data-disabled'))
            .map((option) => option.textContent);

        expect(disabled).toEqual([
            'admin.roles.levels.edit',
            'admin.roles.levels.full',
        ]);
    });

    it('lists the sections the actor can give nothing of', async () => {
        editorProps = makeEditor({ grantable: ['panel.access', ...full] });
        const container = await render(<AdminRolesCreate />);

        expect(select(container, 'Audit log')).toBeNull();
        expect(container.textContent).toContain('Not to give: Audit log');
        expect(container.textContent).not.toContain('blockedReason');
    });

    it('shows every section of a role that cannot be changed', async () => {
        editorProps = makeEditor({
            role: shop,
            grantable: ['panel.access'],
            can: { update: false, delete: false, copy: false },
            readOnlyReason: 'broader',
        });
        const container = await render(<AdminRolesEdit />);

        expect(select(container, 'Audit log')).not.toBeNull();
        expect(container.textContent).not.toContain('Not to give');
        expect(container.textContent).not.toContain('blocked');
    });

    it('opens single permissions under details', async () => {
        const container = await render(<AdminRolesCreate />);
        const details = button('admin.roles.details')!;

        expect(details.getAttribute('aria-expanded')).toBe('false');
        await click(details);
        expect(details.getAttribute('aria-expanded')).toBe('true');

        const box = (name: string) =>
            container.querySelector<HTMLButtonElement>(
                `[role="checkbox"][value="${name}"]`,
            )!;

        // A single permission brings the view permissions with it.
        await click(box('pages.delete'));
        expect(box('pages.view_any').getAttribute('aria-checked')).toBe('true');
        expect(box('pages.view').getAttribute('aria-checked')).toBe('true');
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.custom',
        );

        // Without the view permission nothing of the section is left.
        await click(box('pages.view'));
        expect(box('pages.delete').getAttribute('aria-checked')).toBe('false');
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.none',
        );
    });

    it('asks before a template replaces a changed selection', async () => {
        const container = await render(<AdminRolesCreate />);
        const template = select(container, 'admin.roles.fields.template');

        // Nothing chosen yet, so there is nothing to lose.
        await choose(template, 'Editor');
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.edit',
        );

        await choose(select(container, 'Pages'), 'admin.roles.levels.full');
        await choose(template, 'Viewer');
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        expect(template.textContent).toBe('Editor');

        await click(button('admin.roles.cancel'));
        await settle();
        expect(document.activeElement).toBe(template);
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.full',
        );

        await choose(template, 'Viewer');
        await click(button('admin.roles.replaceConfirm'));
        await settle();
        expect(document.activeElement).toBe(template);
        expect(template.textContent).toBe('Viewer');
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.view',
        );
    });

    it('keeps the question open after Enter chose the template', async () => {
        const container = await render(<AdminRolesCreate />);
        await choose(select(container, 'Pages'), 'admin.roles.levels.full');

        const option = (
            await open(select(container, 'admin.roles.fields.template'))
        ).find((node) => node.textContent === 'Viewer')!;
        const enter = new KeyboardEvent('keydown', {
            key: 'Enter',
            bubbles: true,
            cancelable: true,
        });

        await act(async () => {
            option.focus();
            option.dispatchEvent(enter);
        });
        await settle();

        // A browser goes on with a click on whatever has the focus by then,
        // unless the key press was handled.
        if (!enter.defaultPrevented) {
            await click(document.activeElement as HTMLElement);
        }

        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        expect(document.activeElement).toBe(button('admin.roles.cancel'));
    });

    it('starts a copy with the access of the role', async () => {
        pageUrl = '/admin/roles/create?from=2';
        const container = await render(<AdminRolesCreate />);

        expect(
            select(container, 'admin.roles.fields.template').textContent,
        ).toBe('Editor');
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.edit',
        );
        expect(container.textContent).not.toContain('copyNotAllowed');
    });

    it('says when the role cannot be copied', async () => {
        pageUrl = '/admin/roles/create?from=1';
        const container = await render(<AdminRolesCreate />);

        expect(container.textContent).toContain('admin.roles.copyNotAllowed');
        expect(select(container, 'Pages').textContent).toBe(
            'admin.roles.levels.none',
        );
    });

    it('keeps the version the form was opened with after a conflict', async () => {
        editorProps = makeEditor({ role: shop });
        nextErrors = { conflict: 'Changed' };
        const container = await render(<AdminRolesEdit />);

        editorProps = makeEditor({
            role: { ...shop, name: 'Other', version: 'v2' },
        });
        await submit(container);
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        await click(button('admin.roles.cancel'));
        await submit(container);

        expect(submitMock.mock.calls.map((call) => call[1].version)).toEqual([
            'v1',
            'v1',
        ]);
    });

    it('takes over the new version after a save', async () => {
        editorProps = makeEditor({ role: shop });
        const container = await render(<AdminRolesEdit />);

        editorProps = makeEditor({ role: { ...shop, version: 'v2' } });
        await submit(container);
        await submit(container);

        expect(submitMock.mock.calls.map((call) => call[1].version)).toEqual([
            'v1',
            'v2',
        ]);
    });

    it('shows the errors of a save repeated after the password prompt', async () => {
        const container = await render(<AdminRolesCreate />);

        await answerWithoutCallbacks(editorProps, { name: 'Name is taken.' });

        expect(container.textContent).toContain('Name is taken.');
        expect(document.activeElement?.getAttribute('name')).toBe('name');
    });

    it('follows the version of a save repeated after the password prompt', async () => {
        editorProps = makeEditor({ role: shop });
        const container = await render(<AdminRolesEdit />);

        await answerWithoutCallbacks(
            makeEditor({ role: { ...shop, version: 'v2' } }),
        );
        await submit(container);
        expect(submitMock.mock.lastCall![1].version).toBe('v2');

        await answerWithoutCallbacks(
            makeEditor({ role: { ...shop, name: 'Other', version: 'v3' } }),
            { conflict: 'Changed' },
        );
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        // Any later refresh of the page clears the errors.
        await answerWithoutCallbacks(editorProps);
        await click(button('admin.roles.cancel'));
        await submit(container);
        expect(submitMock.mock.lastCall![1].version).toBe('v2');
    });

    it.each([
        // Squished by the server.
        ['a double space', { name: 'Big  Shop' }, { name: 'Big Shop' }],
        // The stored set lacks the view permissions the server adds.
        [
            'an incomplete set',
            { permissions: ['pages.update'] },
            { permissions: ['panel.access', ...edit].sort() },
        ],
    ])(
        'does not take its own save for a change of someone else: %s',
        async (_, stored, saved) => {
            for (const save of [submit, null]) {
                pageErrors = {};
                editorProps = makeEditor({ role: { ...shop, ...stored } });
                const container = await render(<AdminRolesEdit />);
                const answer = makeEditor({
                    role: { ...shop, ...stored, ...saved, version: 'v2' },
                });

                if (save) {
                    editorProps = answer;
                    await save(container);
                } else {
                    await answerWithoutCallbacks(answer);
                }

                await submit(container);
                expect(submitMock.mock.lastCall![1]).toEqual({
                    name: answer.role!.name,
                    permissions: answer.role!.permissions,
                    version: 'v2',
                });
                await act(async () => mountedRoots.pop()!.unmount());
            }
        },
    );

    it('loads the latest version after a conflict', async () => {
        editorProps = makeEditor({ role: shop });
        nextErrors = { conflict: 'Changed' };
        const container = await render(<AdminRolesEdit />);

        await submit(container);
        await click(button('admin.roles.conflictReload'));

        expect(visitMock).toHaveBeenCalledWith('/admin/roles/7/edit', {
            preserveState: false,
        });
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('shows a rejected selection above all sections', async () => {
        nextErrors = { permissions: 'Give access to one section.' };
        const container = await render(<AdminRolesCreate />);

        await submit(container);

        const pages = select(container, 'Pages');
        const alert = container.querySelector('[role="alert"]')!;
        expect(alert.textContent).toBe('Give access to one section.');
        expect(
            alert.compareDocumentPosition(pages) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        // Not an error of the first section, only the place to start.
        expect(describedBy(pages)).not.toContain('Give access');
        expect(pages.getAttribute('aria-invalid')).not.toBe('true');
        expect(document.activeElement).toBe(pages);
    });

    it('offers the deletion only of a role nobody uses', async () => {
        editorProps = makeEditor({
            role: { ...shop, usersCount: 2 },
            can: { update: true, delete: true, copy: false },
        });
        const used = await render(<AdminRolesEdit />);

        expect(used.textContent).toContain('admin.roles.deleteHint');
        expect(button('admin.roles.delete')).toBeUndefined();

        editorProps = makeEditor({
            role: shop,
            can: { update: true, delete: true, copy: false },
        });
        await render(<AdminRolesEdit />);
        expect(button('admin.roles.delete')).toBeDefined();
    });

    it('closes the question and deletes the role', async () => {
        editorProps = makeEditor({
            role: shop,
            can: { update: true, delete: true, copy: false },
        });
        await render(<AdminRolesEdit />);

        await click(button('admin.roles.delete'));
        await click(
            Array.from(document.querySelectorAll('button')).find(
                (node) => node.textContent === 'admin.roles.deleteConfirm',
            ),
        );

        expect(deleteMock.mock.calls.map(([url]) => url)).toEqual([
            '/admin/roles/7',
        ]);
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });
});
