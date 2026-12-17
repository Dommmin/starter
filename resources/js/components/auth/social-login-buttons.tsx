import {
    Button,
    ProviderMark,
    Separator,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

export type SocialLoginProvider = {
    provider: 'google' | 'github';
    url: string;
};

type Props = {
    providers: SocialLoginProvider[];
};

/**
 * "Continue with Google / GitHub" above the e-mail form. Renders nothing while
 * the module is off or no provider is configured.
 */
export default function SocialLoginButtons({ providers }: Props) {
    const { t } = useTranslation();

    if (providers.length === 0) {
        return null;
    }

    return (
        <Stack gap="default">
            <Stack gap="tight">
                {providers.map(({ provider, url }) => (
                    <Button
                        key={provider}
                        variant="outline"
                        href={url}
                        fullPage
                    >
                        <ProviderMark provider={provider} />
                        {t('auth.social.continueWith', {
                            provider: t(`auth.social.providers.${provider}`),
                        })}
                    </Button>
                ))}
            </Stack>

            <Stack gap="tight">
                <Separator />
                <Text variant="caption" align="center">
                    {t('auth.social.orEmail')}
                </Text>
            </Stack>
        </Stack>
    );
}
