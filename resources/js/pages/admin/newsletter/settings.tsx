import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    Alert,
    Button,
    FormActions,
    FormSection,
    Inline,
    NumberField,
    PageHeader,
    PasswordField,
    SelectField,
    Stack,
    Surface,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useVisitSuccess } from '@/hooks/use-visit-success';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index as newsletterIndex } from '@/routes/admin/newsletter';
import { edit, test, update } from '@/routes/admin/newsletter/settings';

type SettingsProps = {
    hasApiKey: boolean;
    hasWebhookSecret: boolean;
    groupId: string | null;
    leadMagnetId: number | null;
    files: { id: number; name: string }[];
    webhookUrl: string;
    delivery: App.Enums.NewsletterDelivery;
    sesRegion: string | null;
    hasSesUsername: boolean;
    hasSesPassword: boolean;
    sesConfigurationSet: string | null;
    sesSnsTopicArn: string | null;
    sesRatePerSecond: number;
    fromName: string | null;
    fromAddress: string | null;
    defaultFrom: string;
    regions: string[];
    sesWebhookUrl: string;
    /** Validation messages of the last response, including the test mail. */
    errors?: Record<string, string>;
};

type SesTestValues = {
    ses_region: string;
    ses_smtp_username: string;
    ses_smtp_password: string;
    from_name: string;
    from_address: string;
};

/** Radix Select has no empty value, so "no file" needs its own. */
const NO_FILE = 'none';

/**
 * MailerLite access, the welcome file and the way newsletter mails leave the
 * application. The secrets are write-only; saving and the test mail ask for
 * the password (423 handled by PasswordConfirmationModal).
 */
export default function AdminNewsletterSettings() {
    const props = usePage<SettingsProps>().props;
    const { t } = useTranslation();
    const form = useForm({
        mailerlite_api_key: '',
        mailerlite_webhook_secret: '',
        mailerlite_group_id: props.groupId ?? '',
        lead_magnet_media_id: props.leadMagnetId
            ? String(props.leadMagnetId)
            : NO_FILE,
        delivery: props.delivery,
        ses_region: props.sesRegion ?? '',
        ses_smtp_username: '',
        ses_smtp_password: '',
        ses_configuration_set: props.sesConfigurationSet ?? '',
        ses_sns_topic_arn: props.sesSnsTopicArn ?? '',
        ses_rate_per_second: String(props.sesRatePerSecond),
        from_name: props.fromName ?? '',
        from_address: props.fromAddress ?? '',
    });
    const testForm = useForm<SesTestValues>({
        ses_region: '',
        ses_smtp_username: '',
        ses_smtp_password: '',
        from_name: '',
        from_address: '',
    });
    const isSes = form.data.delivery === 'ses';
    const sesTestError = props.errors?.ses_test;

    useVisitSuccess(update(), () =>
        form.setData((data) => ({
            ...data,
            mailerlite_api_key: '',
            mailerlite_webhook_secret: '',
            ses_smtp_username: '',
            ses_smtp_password: '',
        })),
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            lead_magnet_media_id:
                data.lead_magnet_media_id === NO_FILE
                    ? null
                    : Number(data.lead_magnet_media_id),
            ses_rate_per_second:
                data.ses_rate_per_second === ''
                    ? null
                    : Number(data.ses_rate_per_second),
        }));
        form.submit(update(), { preserveScroll: true });
    }

    /** The test mail takes the values of the form and stores nothing. */
    function sendTest() {
        testForm.transform(() => ({
            ses_region: form.data.ses_region,
            ses_smtp_username: form.data.ses_smtp_username,
            ses_smtp_password: form.data.ses_smtp_password,
            from_name: form.data.from_name,
            from_address: form.data.from_address,
        }));
        testForm.submit(test(), { preserveScroll: true });
    }

    const secretHint = (isSet: boolean) =>
        isSet
            ? t('admin.newsletter.secretKept')
            : t('admin.newsletter.secretMissing');

    return (
        <>
            <Head title={t('admin.newsletter.settingsTitle')} />
            <Stack gap="relaxed">
                <PageHeader
                    density="compact"
                    title={t('admin.newsletter.settingsTitle')}
                    description={t('admin.newsletter.settingsDescription')}
                />
                <Surface
                    tone="default"
                    padding="default"
                    radius="default"
                    border
                >
                    <form onSubmit={submit} noValidate>
                        <Stack gap="default">
                            <FormSection
                                title={t('admin.newsletter.integrationTitle')}
                                description={t(
                                    'admin.newsletter.integrationDescription',
                                )}
                            >
                                <Button
                                    variant="link"
                                    href="https://dashboard.mailerlite.com/"
                                    external
                                >
                                    {t('admin.newsletter.openMailerLite')}
                                </Button>
                                <PasswordField
                                    name="mailerlite_api_key"
                                    label={t('admin.newsletter.apiKey')}
                                    value={form.data.mailerlite_api_key}
                                    onChange={(value) =>
                                        form.setData(
                                            'mailerlite_api_key',
                                            value,
                                        )
                                    }
                                    description={secretHint(props.hasApiKey)}
                                    error={form.errors.mailerlite_api_key}
                                    autoComplete="off"
                                    showPasswordLabel={t(
                                        'auth.passwordField.show',
                                    )}
                                    hidePasswordLabel={t(
                                        'auth.passwordField.hide',
                                    )}
                                />
                                <TextField
                                    name="mailerlite_group_id"
                                    label={t('admin.newsletter.groupId')}
                                    value={form.data.mailerlite_group_id}
                                    onChange={(value) =>
                                        form.setData(
                                            'mailerlite_group_id',
                                            value,
                                        )
                                    }
                                    error={form.errors.mailerlite_group_id}
                                    autoComplete="off"
                                />
                                <TextField
                                    name="webhook_url"
                                    label={t('admin.newsletter.webhookUrl')}
                                    value={props.webhookUrl}
                                    readOnly
                                />
                                <PasswordField
                                    name="mailerlite_webhook_secret"
                                    label={t('admin.newsletter.webhookSecret')}
                                    value={form.data.mailerlite_webhook_secret}
                                    onChange={(value) =>
                                        form.setData(
                                            'mailerlite_webhook_secret',
                                            value,
                                        )
                                    }
                                    description={secretHint(
                                        props.hasWebhookSecret,
                                    )}
                                    error={
                                        form.errors.mailerlite_webhook_secret
                                    }
                                    autoComplete="off"
                                    showPasswordLabel={t(
                                        'auth.passwordField.show',
                                    )}
                                    hidePasswordLabel={t(
                                        'auth.passwordField.hide',
                                    )}
                                />
                                <SelectField
                                    name="lead_magnet_media_id"
                                    label={t('admin.newsletter.leadMagnet')}
                                    description={t(
                                        'admin.newsletter.leadMagnetHint',
                                    )}
                                    value={form.data.lead_magnet_media_id}
                                    onChange={(value) =>
                                        form.setData(
                                            'lead_magnet_media_id',
                                            value,
                                        )
                                    }
                                    options={[
                                        {
                                            value: NO_FILE,
                                            label: t('admin.newsletter.noFile'),
                                        },
                                        ...props.files.map((file) => ({
                                            value: String(file.id),
                                            label: file.name,
                                        })),
                                    ]}
                                    error={form.errors.lead_magnet_media_id}
                                />
                            </FormSection>

                            <FormSection
                                title={t('admin.newsletter.deliveryTitle')}
                                description={t(
                                    'admin.newsletter.deliveryDescription',
                                )}
                            >
                                <SelectField
                                    name="delivery"
                                    label={t('admin.newsletter.delivery')}
                                    value={form.data.delivery}
                                    onChange={(value) => {
                                        if (
                                            value === 'app' ||
                                            value === 'ses'
                                        ) {
                                            form.setData('delivery', value);
                                        }
                                    }}
                                    options={[
                                        {
                                            value: 'app',
                                            label: t(
                                                'admin.newsletter.deliveryApp',
                                            ),
                                        },
                                        {
                                            value: 'ses',
                                            label: t(
                                                'admin.newsletter.deliverySes',
                                            ),
                                        },
                                    ]}
                                    error={form.errors.delivery}
                                />

                                {isSes && (
                                    <>
                                        <SelectField
                                            name="ses_region"
                                            label={t(
                                                'admin.newsletter.sesRegion',
                                            )}
                                            value={form.data.ses_region}
                                            onChange={(value) =>
                                                form.setData(
                                                    'ses_region',
                                                    value,
                                                )
                                            }
                                            options={props.regions.map(
                                                (region) => ({
                                                    value: region,
                                                    label: region,
                                                }),
                                            )}
                                            error={form.errors.ses_region}
                                            required
                                        />
                                        <PasswordField
                                            name="ses_smtp_username"
                                            label={t(
                                                'admin.newsletter.sesUsername',
                                            )}
                                            value={form.data.ses_smtp_username}
                                            onChange={(value) =>
                                                form.setData(
                                                    'ses_smtp_username',
                                                    value,
                                                )
                                            }
                                            description={secretHint(
                                                props.hasSesUsername,
                                            )}
                                            error={
                                                form.errors.ses_smtp_username
                                            }
                                            autoComplete="off"
                                            showPasswordLabel={t(
                                                'auth.passwordField.show',
                                            )}
                                            hidePasswordLabel={t(
                                                'auth.passwordField.hide',
                                            )}
                                        />
                                        <PasswordField
                                            name="ses_smtp_password"
                                            label={t(
                                                'admin.newsletter.sesPassword',
                                            )}
                                            value={form.data.ses_smtp_password}
                                            onChange={(value) =>
                                                form.setData(
                                                    'ses_smtp_password',
                                                    value,
                                                )
                                            }
                                            description={secretHint(
                                                props.hasSesPassword,
                                            )}
                                            error={
                                                form.errors.ses_smtp_password
                                            }
                                            autoComplete="off"
                                            showPasswordLabel={t(
                                                'auth.passwordField.show',
                                            )}
                                            hidePasswordLabel={t(
                                                'auth.passwordField.hide',
                                            )}
                                        />
                                        <TextField
                                            name="ses_configuration_set"
                                            label={t(
                                                'admin.newsletter.sesConfigurationSet',
                                            )}
                                            value={
                                                form.data.ses_configuration_set
                                            }
                                            onChange={(value) =>
                                                form.setData(
                                                    'ses_configuration_set',
                                                    value,
                                                )
                                            }
                                            error={
                                                form.errors
                                                    .ses_configuration_set
                                            }
                                            autoComplete="off"
                                        />
                                        <TextField
                                            name="ses_sns_topic_arn"
                                            label={t(
                                                'admin.newsletter.sesSnsTopicArn',
                                            )}
                                            value={form.data.ses_sns_topic_arn}
                                            onChange={(value) =>
                                                form.setData(
                                                    'ses_sns_topic_arn',
                                                    value,
                                                )
                                            }
                                            error={
                                                form.errors.ses_sns_topic_arn
                                            }
                                            autoComplete="off"
                                        />
                                        <NumberField
                                            name="ses_rate_per_second"
                                            label={t(
                                                'admin.newsletter.sesRatePerSecond',
                                            )}
                                            description={t(
                                                'admin.newsletter.sesRateHint',
                                            )}
                                            value={
                                                form.data.ses_rate_per_second
                                            }
                                            onChange={(value) =>
                                                form.setData(
                                                    'ses_rate_per_second',
                                                    value,
                                                )
                                            }
                                            error={
                                                form.errors.ses_rate_per_second
                                            }
                                            min={1}
                                            max={50}
                                            step={1}
                                        />
                                    </>
                                )}

                                <TextField
                                    name="from_name"
                                    label={t('admin.newsletter.fromName')}
                                    value={form.data.from_name}
                                    onChange={(value) =>
                                        form.setData('from_name', value)
                                    }
                                    error={form.errors.from_name}
                                    autoComplete="off"
                                />
                                <TextField
                                    name="from_address"
                                    type="email"
                                    label={t('admin.newsletter.fromAddress')}
                                    value={form.data.from_address}
                                    onChange={(value) =>
                                        form.setData('from_address', value)
                                    }
                                    placeholder={props.defaultFrom}
                                    error={form.errors.from_address}
                                    autoComplete="off"
                                />
                                <Text variant="caption" tone="muted">
                                    {t('admin.newsletter.senderHint')}
                                </Text>
                                <TextField
                                    name="ses_webhook_url"
                                    label={t('admin.newsletter.sesWebhookUrl')}
                                    value={props.sesWebhookUrl}
                                    readOnly
                                />

                                <Inline gap="default" wrap>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={sendTest}
                                        isPending={testForm.processing}
                                        disabled={
                                            testForm.processing ||
                                            form.data.ses_region === ''
                                        }
                                    >
                                        {t('admin.newsletter.sesTest')}
                                    </Button>
                                    <Text variant="caption" tone="muted">
                                        {t('admin.newsletter.sesTestHint')}
                                    </Text>
                                </Inline>
                                {sesTestError && (
                                    <Alert tone="danger" title={sesTestError} />
                                )}
                            </FormSection>

                            <FormActions align="end">
                                <Button
                                    type="submit"
                                    isPending={form.processing}
                                    disabled={form.processing}
                                >
                                    {t('admin.newsletter.save')}
                                </Button>
                            </FormActions>
                        </Stack>
                    </form>
                </Surface>
            </Stack>
        </>
    );
}

AdminNewsletterSettings.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.newsletter.title', href: newsletterIndex() },
        { title: 'admin.newsletter.settings', href: edit() },
    ],
};
