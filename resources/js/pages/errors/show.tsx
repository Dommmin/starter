import {
    Clock,
    FileQuestion,
    Gauge,
    Hammer,
    RotateCw,
    ServerCrash,
    ShieldAlert,
    type LucideIcon,
} from 'lucide-react';
import {
    Button,
    ErrorScreen,
    Icon,
    PublicChrome,
    Section,
    Seo,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { home } from '@/routes';
import { home as localizedHome } from '@/routes/localized';

type ErrorKey =
    | 'forbidden'
    | 'notFound'
    | 'pageExpired'
    | 'tooManyRequests'
    | 'serverError'
    | 'serviceUnavailable';

type ErrorStatus = App.Data.Errors.ErrorPageData['status'];

const errorKeys: Record<ErrorStatus, ErrorKey> = {
    403: 'forbidden',
    404: 'notFound',
    419: 'pageExpired',
    429: 'tooManyRequests',
    500: 'serverError',
    503: 'serviceUnavailable',
};

const errorIcons: Record<ErrorKey, LucideIcon> = {
    forbidden: ShieldAlert,
    notFound: FileQuestion,
    pageExpired: Clock,
    tooManyRequests: Gauge,
    serverError: ServerCrash,
    serviceUnavailable: Hammer,
};

/** Statuses where trying the same page again can succeed. */
const retryable: ReadonlySet<ErrorStatus> = new Set([419, 429, 500, 503]);

export default function ErrorShow({ status }: App.Data.Errors.ErrorPageData) {
    const { t, locale, defaultLocale, area } = useTranslation();
    const key = errorKeys[status];
    const homeUrl =
        area === 'public' && locale !== defaultLocale
            ? localizedHome.url({ locale })
            : home.url();
    const canRetry = retryable.has(status);

    return (
        <>
            <Seo
                title={t(`errors.${key}.title`)}
                description={null}
                robots="noindex,nofollow"
            />

            <PublicChrome>
                <Section spacing="relaxed" container="reading">
                    <ErrorScreen
                        status={status}
                        icon={errorIcons[key]}
                        label={t(`errors.${key}.label`)}
                        title={t(`errors.${key}.heading`)}
                        description={t(`errors.${key}.description`)}
                        actions={
                            <>
                                <Button
                                    variant={canRetry ? 'outline' : 'primary'}
                                    href={homeUrl}
                                >
                                    {t('errors.backHome')}
                                </Button>
                                {canRetry && (
                                    <Button
                                        variant="primary"
                                        onClick={() => window.location.reload()}
                                    >
                                        <Icon icon={RotateCw} />
                                        {t('errors.retry')}
                                    </Button>
                                )}
                            </>
                        }
                    />
                </Section>
            </PublicChrome>
        </>
    );
}
