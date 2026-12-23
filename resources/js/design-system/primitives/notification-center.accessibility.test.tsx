import { Mail } from 'lucide-react';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    NotificationCenter,
    type NotificationCenterProps,
} from './notification-center';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        onClick,
        ...props
    }: {
        href: string;
        children: ReactNode;
        onClick?: () => void;
        [key: string]: unknown;
    }) => (
        <a
            href={href}
            {...props}
            onClick={(event) => {
                event.preventDefault();
                onClick?.();
            }}
        >
            {children}
        </a>
    ),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

let root: Root | undefined;

afterEach(() => {
    act(() => root?.unmount());
    document.body.innerHTML = '';
});

function render(props: Partial<NotificationCenterProps> = {}) {
    const handlers = {
        onOpen: vi.fn(),
        onSelect: vi.fn(),
        onMarkAllRead: vi.fn(),
        onDeleteRead: vi.fn(),
    };
    const container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
    act(() =>
        root?.render(
            <NotificationCenter
                status="ready"
                unread={12}
                items={[
                    {
                        id: 'a',
                        title: 'New contact message',
                        time: '5 minutes ago',
                        dateTime: '2026-12-10T10:00:00Z',
                        href: '/admin/contact/1',
                        icon: Mail,
                        read: false,
                    },
                ]}
                labels={{
                    title: 'Notifications',
                    open: 'Notifications, unread: 12',
                    unread: 'Unread',
                    empty: 'No notifications yet.',
                    error: 'Could not load.',
                    retry: 'Try again',
                    markAllRead: 'Mark all as read',
                    deleteRead: 'Delete read',
                }}
                {...handlers}
                {...props}
            />,
        ),
    );

    return handlers;
}

const bell = () =>
    document.querySelector<HTMLButtonElement>(
        '[aria-label="Notifications, unread: 12"]',
    )!;

describe('NotificationCenter', () => {
    it('names the bell with the unread count and caps the badge', () => {
        render();

        expect(bell().textContent).toBe('9+');
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('opens the panel, reloads and reports the selected entry', () => {
        const handlers = render();

        act(() => bell().click());

        expect(handlers.onOpen).toHaveBeenCalledOnce();
        const link =
            document.querySelector<HTMLAnchorElement>('[role="dialog"] a')!;
        expect(link.textContent).toContain('Unread');

        act(() => link.click());

        expect(handlers.onSelect).toHaveBeenCalledWith('a');
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('offers a retry when loading failed', () => {
        const handlers = render({ status: 'error', items: [] });

        act(() => bell().click());
        const retry = Array.from(document.querySelectorAll('button')).find(
            (button) => button.textContent === 'Try again',
        )!;
        act(() => retry.click());

        expect(handlers.onOpen).toHaveBeenCalledTimes(2);
    });

    it('marks an entry without a screen as read, without a link', () => {
        const handlers = render({
            items: [
                {
                    id: 'b',
                    title: 'Comment to review',
                    time: '1 minute ago',
                    dateTime: '2026-12-10T10:00:00Z',
                    href: null,
                    icon: Mail,
                    read: false,
                },
            ],
        });

        act(() => bell().click());

        expect(document.querySelector('[role="dialog"] li a')).toBeNull();

        act(() =>
            document
                .querySelector<HTMLButtonElement>('[role="dialog"] li button')
                ?.click(),
        );

        expect(handlers.onSelect).toHaveBeenCalledWith('b');
    });
});
