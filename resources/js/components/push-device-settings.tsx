import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Alert,
    Button,
    Heading,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import {
    currentSubscription,
    pushSupported,
    subscribeDevice,
} from '@/lib/push-subscription';
import { destroy, store } from '@/routes/push-subscription';

type DeviceState = 'loading' | 'unsupported' | 'blocked' | 'off' | 'on';

/**
 * Browser push on this device. The permission prompt opens only after the
 * button is pressed.
 */
export function PushDeviceSettings({ publicKey }: { publicKey: string }) {
    const { t } = useTranslation();
    const [state, setState] = useState<DeviceState>('loading');
    const [pending, setPending] = useState(false);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        let active = true;

        async function read(): Promise<DeviceState> {
            if (!pushSupported()) {
                return 'unsupported';
            }

            if (Notification.permission === 'denied') {
                return 'blocked';
            }

            return (await currentSubscription(publicKey)) ? 'on' : 'off';
        }

        void read()
            .catch((): DeviceState => 'off')
            .then((next) => active && setState(next));

        return () => {
            active = false;
        };
    }, [publicKey]);

    async function enable(): Promise<void> {
        setPending(true);
        setFailed(false);

        try {
            if ((await Notification.requestPermission()) !== 'granted') {
                setState(
                    Notification.permission === 'denied' ? 'blocked' : 'off',
                );
                setPending(false);

                return;
            }

            const subscription = await subscribeDevice(publicKey);

            router.post(store.url(), subscription, {
                preserveScroll: true,
                onSuccess: () => setState('on'),
                onError: () => setFailed(true),
                onFinish: () => setPending(false),
            });
        } catch {
            setFailed(true);
            setPending(false);
        }
    }

    async function disable(): Promise<void> {
        setPending(true);
        setFailed(false);

        try {
            const subscription = await currentSubscription(publicKey);

            if (!subscription) {
                setState('off');
                setPending(false);

                return;
            }

            await subscription.unsubscribe();

            router.delete(destroy.url(), {
                data: { endpoint: subscription.endpoint },
                preserveScroll: true,
                onSuccess: () => setState('off'),
                onFinish: () => setPending(false),
            });
        } catch {
            setFailed(true);
            setPending(false);
        }
    }

    return (
        <Stack gap="default" align="start">
            <Stack gap="tight">
                <Heading level={2} variant="group">
                    {t('settings.push.title')}
                </Heading>
                <Text tone="muted">{t('settings.push.description')}</Text>
            </Stack>

            {state === 'unsupported' && (
                <Alert tone="neutral" title={t('settings.push.noSupport')} />
            )}
            {state === 'blocked' && (
                <Alert tone="neutral" title={t('settings.push.blocked')} />
            )}
            {failed && (
                <Alert tone="danger" title={t('settings.push.failed')} />
            )}

            {state === 'off' && (
                <Button onClick={() => void enable()} isPending={pending}>
                    {t('settings.push.enable')}
                </Button>
            )}
            {state === 'on' && (
                <Button
                    variant="outline"
                    onClick={() => void disable()}
                    isPending={pending}
                >
                    {t('settings.push.disable')}
                </Button>
            )}
        </Stack>
    );
}
