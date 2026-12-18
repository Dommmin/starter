<?php

use App\Enums\NewsletterDelivery;
use App\Enums\SesRegion;
use App\Models\AuditLog;
use App\Models\NewsletterSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sesSettingsPayload(array $overrides = []): array
{
    return [
        'delivery' => 'ses',
        'ses_region' => 'eu-central-1',
        'ses_smtp_username' => 'AKIATESTUSER',
        'ses_smtp_password' => 'test-smtp-password',
        'ses_configuration_set' => 'newsletter-events',
        'ses_sns_topic_arn' => 'arn:aws:sns:eu-central-1:123456789012:newsletter-events',
        'ses_rate_per_second' => 10,
        'from_name' => 'Newsletter',
        'from_address' => 'news@example.test',
        ...$overrides,
    ];
}

beforeEach(function () {
    config(['modules.newsletter' => true, 'fortify.require_two_factor_for_admin' => false]);

    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
});

test('SES needs a region and credentials', function () {
    $this->put(route('admin.newsletter.settings.update'), sesSettingsPayload([
        'ses_region' => null,
        'ses_smtp_username' => null,
        'ses_smtp_password' => null,
    ]))->assertSessionHasErrors(['ses_region', 'ses_smtp_username', 'ses_smtp_password']);

    expect(session('errors')->first('ses_smtp_password'))->toContain(__('admin.newsletter.sesPassword'))
        ->and(session('errors')->first('ses_region'))->toContain(__('admin.newsletter.sesRegion'))
        ->and(session('errors')->first('ses_region'))->not->toContain('delivery');

    expect(NewsletterSetting::query()->count())->toBe(0);
});

test('an empty password keeps the stored one when SES is switched on', function () {
    NewsletterSetting::factory()->create([
        'delivery' => NewsletterDelivery::App,
        'ses_smtp_username' => 'AKIASTOREDUSER',
        'ses_smtp_password' => 'stored-smtp-password',
    ]);

    $this->put(route('admin.newsletter.settings.update'), sesSettingsPayload([
        'ses_smtp_username' => '',
        'ses_smtp_password' => '',
    ]))->assertSessionHasNoErrors();

    $setting = NewsletterSetting::current();

    expect($setting->delivery)->toBe(NewsletterDelivery::Ses)
        ->and($setting->ses_smtp_username)->toBe('AKIASTOREDUSER')
        ->and($setting->ses_smtp_password)->toBe('stored-smtp-password')
        ->and($setting->ses_region)->toBe('eu-central-1');
});

test('SES secrets never reach the page or the audit', function () {
    $this->put(route('admin.newsletter.settings.update'), sesSettingsPayload())->assertSessionHasNoErrors();

    $this->get(route('admin.newsletter.settings.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('delivery', 'ses')
            ->where('sesRegion', 'eu-central-1')
            ->where('hasSesUsername', true)
            ->where('hasSesPassword', true)
            ->where('sesConfigurationSet', 'newsletter-events')
            ->where('sesSnsTopicArn', 'arn:aws:sns:eu-central-1:123456789012:newsletter-events')
            ->where('sesRatePerSecond', 10)
            ->where('fromName', 'Newsletter')
            ->where('fromAddress', 'news@example.test')
            ->where('defaultFrom', config('mail.from.address'))
            ->where('sesWebhookUrl', route('webhooks.ses'))
            ->where('regions', array_map(fn (SesRegion $region): string => $region->value, SesRegion::cases()))
            ->missing('sesSmtpUsername')
            ->missing('sesSmtpPassword'));

    expect($this->get(route('admin.newsletter.settings.edit'))->getContent())
        ->not->toContain('AKIATESTUSER', 'test-smtp-password');

    $changes = AuditLog::query()->where('action', 'newsletter.settings_updated')->sole()->changes;

    expect(AuditLog::query()->get()->toJson())->not->toContain('AKIATESTUSER', 'test-smtp-password')
        ->and($changes['ses_smtp_username'])->toBe(['redacted' => true])
        ->and($changes['ses_smtp_password'])->toBe(['redacted' => true])
        ->and($changes['ses_region'])->toEqual(['old' => null, 'new' => 'eu-central-1']);
});

test('editors cannot change delivery', function () {
    $this->actingAs(User::factory()->editor()->create())->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('admin.newsletter.settings.update'), sesSettingsPayload())->assertForbidden();

    expect(NewsletterSetting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('the topic ARN and region are validated', function (string $field, mixed $value) {
    $this->put(route('admin.newsletter.settings.update'), sesSettingsPayload([$field => $value]))
        ->assertSessionHasErrors($field);

    expect(NewsletterSetting::query()->count())->toBe(0);
})->with([
    'unknown region' => ['ses_region', 'mars-north-1'],
    'topic without an account' => ['ses_sns_topic_arn', 'arn:aws:sns:eu-central-1:123:newsletter-events'],
    'topic of another service' => ['ses_sns_topic_arn', 'arn:aws:sqs:eu-central-1:123456789012:newsletter-events'],
    'configuration set with a space' => ['ses_configuration_set', 'newsletter events'],
    'rate above the limit' => ['ses_rate_per_second', 51],
    'rate below the limit' => ['ses_rate_per_second', 0],
    'sender that is not an address' => ['from_address', 'not-an-address'],
]);
