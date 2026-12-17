import {
    Button,
    Heading,
    ProviderMark,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

export type SocialAccount = {
    provider: 'google' | 'github';
    connected: boolean;
    connectUrl: string | null;
    disconnectUrl: string | null;
};

/**
 * "Connected accounts" of the profile. Hidden while the module is off. Both
 * actions ask for the password first (the server redirects to confirmation).
 */
export default function ConnectedAccounts({
    accounts,
}: {
    accounts: SocialAccount[];
}) {
    const { t } = useTranslation();

    if (accounts.length === 0) {
        return null;
    }

    return (
        <Stack gap="default">
            <Stack gap="tight">
                <Heading level={2} variant="group">
                    {t('auth.social.accountsTitle')}
                </Heading>
                <Text variant="caption">
                    {t('auth.social.accountsDescription')}
                </Text>
            </Stack>

            <Stack gap="tight">
                {accounts.map((account) => {
                    const name = t(`auth.social.providers.${account.provider}`);

                    return (
                        <Stack key={account.provider} gap="tight">
                            <Text variant="body">
                                <ProviderMark provider={account.provider} />{' '}
                                {name} ·{' '}
                                {account.connected
                                    ? t('auth.social.connected')
                                    : t('auth.social.notConnected')}
                            </Text>
                            {account.connected && account.disconnectUrl ? (
                                <DisconnectButton
                                    url={account.disconnectUrl}
                                    label={`${t('auth.social.disconnect')} ${name}`}
                                />
                            ) : (
                                account.connectUrl && (
                                    <Button
                                        variant="outline"
                                        href={account.connectUrl}
                                        fullPage
                                        ariaLabel={`${t('auth.social.connect')} ${name}`}
                                    >
                                        {t('auth.social.connect')}
                                    </Button>
                                )
                            )}
                        </Stack>
                    );
                })}
            </Stack>
        </Stack>
    );
}

function DisconnectButton({ url, label }: { url: string; label: string }) {
    const { t } = useTranslation();

    return (
        <form method="post" action={url}>
            <input type="hidden" name="_method" value="DELETE" />
            <Button type="submit" variant="outline" ariaLabel={label}>
                {t('auth.social.disconnect')}
            </Button>
        </form>
    );
}
