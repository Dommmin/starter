import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';

type Visit = { method: string; url: URL; prefetch: boolean };
type Listener = (event: {
    detail: { visit: Visit };
    preventDefault: () => void;
}) => void;

let listener: Listener | null = null;

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (_name: string, callback: Listener) => {
            listener = callback;

            return () => {
                listener = null;
            };
        },
    },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const roots: Root[] = [];

function Probe({ isDirty }: { isDirty: boolean }) {
    useUnsavedChangesGuard(isDirty, 'Leave?');

    return null;
}

async function render(isDirty: boolean) {
    const root = createRoot(document.createElement('div'));
    roots.push(root);

    await act(async () => root.render(<Probe isDirty={isDirty} />));
}

function visit(overrides: Partial<Visit> = {}) {
    const preventDefault = vi.fn();

    listener?.({
        detail: {
            visit: {
                method: 'get',
                url: new URL('/admin/tags', window.location.origin),
                prefetch: false,
                ...overrides,
            },
        },
        preventDefault,
    });

    return preventDefault;
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    vi.restoreAllMocks();
});

describe('useUnsavedChangesGuard', () => {
    it('asks before leaving a dirty form and stays when refused', async () => {
        window.confirm = vi.fn(() => false);
        await render(true);

        const preventDefault = visit();

        expect(window.confirm).toHaveBeenCalledWith('Leave?');
        expect(preventDefault).toHaveBeenCalled();
    });

    it('stays silent when a hovered link only prefetches', async () => {
        window.confirm = vi.fn(() => false);
        await render(true);

        const preventDefault = visit({ prefetch: true });

        expect(window.confirm).not.toHaveBeenCalled();
        expect(preventDefault).not.toHaveBeenCalled();
    });

    it('lets a form submission through', async () => {
        window.confirm = vi.fn(() => false);
        await render(true);

        visit({ method: 'post' });

        expect(window.confirm).not.toHaveBeenCalled();
    });

    it('does not listen while the form is clean', async () => {
        await render(false);

        expect(listener).toBeNull();
    });
});
