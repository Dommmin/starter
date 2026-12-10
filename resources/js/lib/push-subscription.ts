/** Browser side of Web Push: the service worker and its subscription. */

export function pushSupported(): boolean {
    return (
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

export function decodeKey(key: string): Uint8Array<ArrayBuffer> {
    const base64 = key.replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '='));

    return Uint8Array.from(raw, (character) => character.charCodeAt(0));
}

function usesKey(subscription: PushSubscription, publicKey: string): boolean {
    const used = subscription.options.applicationServerKey;
    const expected = decodeKey(publicKey);

    if (!used || used.byteLength !== expected.length) {
        return false;
    }

    return new Uint8Array(used).every(
        (byte, index) => byte === expected[index],
    );
}

/** The subscription of this device for the current server key, if any. */
export async function currentSubscription(
    publicKey: string,
): Promise<PushSubscription | null> {
    const registration = await navigator.serviceWorker.getRegistration('/');
    const subscription = await registration?.pushManager.getSubscription();

    return subscription && usesKey(subscription, publicKey)
        ? subscription
        : null;
}

/** Register the worker, subscribe and return the payload for the server. */
export async function subscribeDevice(publicKey: string): Promise<{
    endpoint: string;
    public_key: string;
    auth_token: string;
}> {
    await navigator.serviceWorker.register('/sw.js', {
        updateViaCache: 'none',
    });
    const registration = await navigator.serviceWorker.ready;
    let subscription = await registration.pushManager.getSubscription();

    // A subscription made for replaced server keys cannot be reused.
    if (subscription && !usesKey(subscription, publicKey)) {
        await subscription.unsubscribe();
        subscription = null;
    }

    subscription ??= await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: decodeKey(publicKey),
    });

    const { endpoint, keys } = subscription.toJSON();

    if (!endpoint || !keys?.p256dh || !keys.auth) {
        throw new Error('Incomplete push subscription.');
    }

    return { endpoint, public_key: keys.p256dh, auth_token: keys.auth };
}
