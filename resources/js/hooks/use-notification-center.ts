import { useHttp } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Clock,
    FileWarning,
    Mail,
    MailWarning,
    MessageSquare,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { notify } from '@/design-system/primitives';
import type { NotificationCenterProps } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { formatTimeAgo } from '@/lib/time-ago';
import {
    destroyRead,
    index,
    read,
    readAll,
} from '@/routes/admin/notifications';

type CenterData = App.Data.Admin.Notifications.NotificationCenterData;

const POLL_MS = 60_000;

const icons: Record<App.Enums.PanelNotificationKind, LucideIcon> = {
    contactReceived: Mail,
    contactFailed: MailWarning,
    contactUnanswered: Clock,
    commentPending: MessageSquare,
    mediaRejected: FileWarning,
};

/**
 * Data of the topbar bell: loaded with the panel, refreshed every minute
 * while the tab is visible and each time the bell is opened.
 */
export function useNotificationCenter(): NotificationCenterProps {
    const { t, locale } = useTranslation();
    const [data, setData] = useState<CenterData | null>(null);
    const [failed, setFailed] = useState(false);
    const change = useHttp<Record<string, never>, CenterData>({});

    const load = useCallback(async () => {
        try {
            const response = await fetch(index.url(), {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error(`Notifications failed: ${response.status}`);
            }

            setData((await response.json()) as CenterData);
            setFailed(false);
        } catch {
            setFailed(true);
        }
    }, []);

    useEffect(() => {
        void load();

        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void load();
            }
        }, POLL_MS);

        return () => window.clearInterval(timer);
    }, [load]);

    const apply = async (request: Promise<CenterData>) => {
        try {
            setData(await request);
        } catch {
            notify({
                tone: 'danger',
                message: t('admin.notifications.actionError'),
            });
        }
    };

    const unread = data?.unread ?? 0;

    return {
        status: data ? 'ready' : failed ? 'error' : 'loading',
        unread,
        items: (data?.items ?? []).map((item) => ({
            id: item.id,
            title: t(`admin.notifications.kinds.${item.kind}`),
            description: item.label ?? undefined,
            time: formatTimeAgo(item.createdAt, locale),
            dateTime: item.createdAt,
            href: item.url,
            icon: icons[item.kind],
            read: item.read,
        })),
        labels: {
            title: t('admin.notifications.title'),
            open:
                unread > 0
                    ? t('admin.notifications.openUnread', { count: unread })
                    : t('admin.notifications.title'),
            close: t('actions.close'),
            unread: t('admin.notifications.unread'),
            empty: t('admin.notifications.empty'),
            error: t('admin.notifications.loadError'),
            retry: t('admin.notifications.retry'),
            markAllRead: t('admin.notifications.markAllRead'),
            deleteRead: t('admin.notifications.deleteRead'),
        },
        onOpen: () => void load(),
        onSelect: (id) => void apply(change.post(read.url(id))),
        onMarkAllRead: () => void apply(change.post(readAll.url())),
        onDeleteRead: () => void apply(change.delete(destroyRead.url())),
    };
}
