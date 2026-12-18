import { Head } from '@inertiajs/react';
import { PageHeader, Stack, Text } from '@/design-system/primitives';

/**
 * Placeholder of the assistant chat screen: the routes of Task 6 render this
 * page, Task 8 replaces it with the real screen.
 */
export default function AdminAssistantChat() {
    return (
        <>
            <Head title="Asystent" />
            <Stack gap="relaxed">
                <PageHeader title="Asystent" />
                <Text tone="muted">
                    Ekran czatu asystenta powstaje w kolejnym zadaniu.
                </Text>
            </Stack>
        </>
    );
}
