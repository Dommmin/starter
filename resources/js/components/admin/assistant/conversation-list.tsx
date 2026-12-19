import { Badge, ItemList, Link, Text } from '@/design-system/primitives';
import type { ItemListItem } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { chat } from '@/routes/admin/assistant';

type Conversation = App.Data.Admin.Assistant.ChatConversationData;

/**
 * The conversations of the author, newest first; the one open in the
 * thread is marked.
 */
export function ConversationList({
    conversations,
    activeId,
}: {
    conversations: Conversation[];
    activeId: string | null;
}) {
    const { t, formatDate } = useTranslation();

    if (conversations.length === 0) {
        return (
            <Text tone="muted" variant="caption">
                {t('admin.assistant.chat.noConversations')}
            </Text>
        );
    }

    const items: ItemListItem[] = conversations.map((conversation) => ({
        id: conversation.id,
        content: (
            <>
                <Link href={chat.url(conversation.id)}>
                    {conversation.title}
                </Link>
                {conversation.id === activeId && (
                    <Badge tone="outline">
                        {t('admin.assistant.chat.active')}
                    </Badge>
                )}
            </>
        ),
        end: conversation.updatedAt
            ? formatDate(conversation.updatedAt, { dateStyle: 'medium' })
            : undefined,
    }));

    return <ItemList items={items} />;
}
