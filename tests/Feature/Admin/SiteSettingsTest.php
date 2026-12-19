<?php

use App\Actions\Settings\UpdateSiteSettings;
use App\Enums\AnnouncementDisplay;
use App\Enums\AnnouncementTone;
use App\Enums\AuditAction;
use App\Enums\ThemePreference;
use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Models\SiteSettingTranslation;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function siteSettingsPayload(array $overrides = []): array
{
    return [
        'updated_at' => null,
        'site_name' => 'Acme Studio',
        'logo_media_id' => null,
        'og_image_media_id' => null,
        'contact_email' => 'hello@acme.test',
        'contact_phone' => '+48 123 456 789',
        'address_line' => 'Main Street 1',
        'postal_code' => '00-001',
        'city' => 'Warsaw',
        'country_code' => 'PL',
        'contact_recipient_email' => 'inbox@acme.test',
        'social_links' => [
            'linkedin' => 'https://www.linkedin.com/company/acme',
            'github' => '',
        ],
        'default_theme' => 'system',
        'contact_auto_reply' => false,
        'announcement_enabled' => false,
        'announcement_tone' => 'info',
        'translations' => [
            'en' => [
                'tagline' => 'We build things',
                'footer_text' => 'Acme Studio. All rights reserved.',
                'seo_title' => 'Acme Studio — software house',
                'seo_description' => 'We design and build web applications.',
            ],
            'pl' => ['tagline' => 'Budujemy rzeczy', 'footer_text' => '', 'seo_title' => '', 'seo_description' => ''],
            'de' => ['tagline' => '', 'footer_text' => '', 'seo_title' => '', 'seo_description' => ''],
        ],
        ...$overrides,
    ];
}

test('an administrator saves the settings with an audit entry that hides the recipient', function () {
    $admin = User::factory()->admin()->create();
    $logo = MediaAsset::factory()->withVariants()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['logo_media_id' => $logo->id]))
        ->assertRedirect(route('admin.site-settings.edit'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.siteSettings.updated')]);

    $settings = SiteSetting::query()->sole();
    expect($settings->id)->toBe(SiteSetting::SINGLETON_ID)
        ->and($settings->site_name)->toBe('Acme Studio')
        ->and($settings->logo_media_id)->toBe($logo->id)
        ->and($settings->contact_recipient_email)->toBe('inbox@acme.test')
        ->and($settings->social_links)->toBe(['linkedin' => 'https://www.linkedin.com/company/acme'])
        ->and($settings->updated_by)->toBe($admin->id)
        ->and($settings->updated_at)->not->toBeNull();

    expect(SiteSettingTranslation::query()->orderBy('locale')->pluck('locale')->all())->toBe(['en', 'pl']);

    $audit = AuditLog::query()->sole();
    expect($audit->action)->toBe(AuditAction::SiteSettingsUpdated)
        ->and($audit->actor_id)->toBe($admin->id)
        ->and($audit->changes['site_name']['new'])->toBe('Acme Studio')
        ->and($audit->changes['contact_email'])->toEqual(['old' => null, 'new' => 'hello@acme.test'])
        ->and($audit->changes['en.seo_title']['new'])->toBe('Acme Studio — software house')
        ->and($audit->changes['contact_recipient_email'])->toEqual(['redacted' => true]);

    expect(json_encode($audit->changes))->not->toContain('inbox@acme.test');
});

test('the edit form shows the fallback name before the first save and the saved values afterwards', function () {
    config(['seo.site_name' => 'Configured Name']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/site-settings/edit', false)
            ->where('settings.updatedAt', null)
            ->where('settings.siteName', 'Configured Name')
            ->where('settings.socialLinks.github', '')
            ->has('settings.translations', 3)
            ->has('socialNetworks', 7)
        );

    $this->actingAs($admin)->put(route('admin.site-settings.update'), siteSettingsPayload());

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('settings.siteName', 'Acme Studio')
            ->where('settings.contactRecipientEmail', 'inbox@acme.test')
            ->where('settings.socialLinks.linkedin', 'https://www.linkedin.com/company/acme')
            ->where('settings.translations.pl.tagline', 'Budujemy rzeczy')
            ->where('settings.translations.de.tagline', null)
            ->where('auth.can.manageSiteSettings', true)
        );
});

test('editors and users without a panel role cannot open or change the settings', function (string $role) {
    $user = $role === 'editor' ? User::factory()->editor()->create() : User::factory()->create();

    $this->actingAs($user)->get(route('admin.site-settings.edit'))->assertForbidden();
    $this->actingAs($user)->put(route('admin.site-settings.update'), siteSettingsPayload())->assertForbidden();

    expect(SiteSetting::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->exists())->toBeFalse();
})->with(['editor', 'user']);

test('an editor does not see the site settings ability', function () {
    $this->actingAs(User::factory()->editor()->create())
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('auth.can.manageSiteSettings', false));
});

test('guests are redirected to the login page and change nothing', function () {
    $this->get(route('admin.site-settings.edit'))->assertRedirect(route('login'));
    $this->put(route('admin.site-settings.update'), siteSettingsPayload())->assertRedirect(route('login'));

    expect(SiteSetting::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->exists())->toBeFalse();
});

test('a stale version is rejected as a conflict without changing the settings', function () {
    $admin = User::factory()->admin()->create();
    $settings = SiteSetting::factory()->create(['site_name' => 'Current']);
    $settings->forceFill(['updated_at' => Carbon::parse('2026-09-01 10:00:00')])->save();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['updated_at' => '2026-08-01T10:00:00+00:00']))
        ->assertSessionHasErrors(['conflict' => __('admin.siteSettings.conflict')]);

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['updated_at' => null]))
        ->assertSessionHasErrors('conflict');

    expect($settings->refresh()->site_name)->toBe('Current')
        ->and(AuditLog::query()->exists())->toBeFalse();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['updated_at' => '2026-09-01T10:00:00+00:00']))
        ->assertSessionHasNoErrors();

    expect($settings->refresh()->site_name)->toBe('Acme Studio');
});

test('invalid settings are rejected without saving anything', function (Closure $override, string $errorKey) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload($override()))
        ->assertSessionHasErrors($errorKey);

    expect(SiteSetting::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->exists())->toBeFalse();
})->with([
    'logo in quarantine' => [fn () => ['logo_media_id' => MediaAsset::factory()->create()->id], 'logo_media_id'],
    'rejected og image' => [fn () => ['og_image_media_id' => MediaAsset::factory()->rejected()->create()->id], 'og_image_media_id'],
    'clean pdf as logo' => [fn () => ['logo_media_id' => MediaAsset::factory()->clean()->pdf()->create()->id], 'logo_media_id'],
    'missing site name' => [fn () => ['site_name' => ''], 'site_name'],
    'invalid contact email' => [fn () => ['contact_email' => 'not-an-email'], 'contact_email'],
    'header injection in recipient' => [fn () => ['contact_recipient_email' => "inbox@acme.test\r\nBcc: x@evil.test"], 'contact_recipient_email'],
    'plain http social link' => [fn () => ['social_links' => ['facebook' => 'http://facebook.com/acme']], 'social_links.facebook'],
    'javascript social link' => [fn () => ['social_links' => ['x' => 'javascript:alert(1)']], 'social_links.x'],
    'network outside the allowlist' => [fn () => ['social_links' => ['myspace' => 'https://myspace.com/acme']], 'social_links'],
    'unknown locale' => [fn () => ['translations' => ['en' => ['tagline' => 'Hi'], 'fr' => ['tagline' => 'Salut']]], 'translations'],
    'too long seo title' => [fn () => ['translations' => ['en' => ['seo_title' => str_repeat('a', 71)]]], 'translations.en.seo_title'],
    'lowercase country code' => [fn () => ['country_code' => 'pl'], 'country_code'],
    'unknown theme' => [fn () => ['theme' => 'neon'], 'theme'],
    'missing default theme' => [fn () => ['default_theme' => null], 'default_theme'],
    'favicon in quarantine' => [fn () => ['favicon_media_id' => MediaAsset::factory()->create()->id], 'favicon_media_id'],
    'app icon that is not square' => [fn () => ['app_icon_media_id' => MediaAsset::factory()->withVariants()->create(['width' => 1024, 'height' => 768])->id], 'app_icon_media_id'],
    'app icon below 512 px' => [fn () => ['app_icon_media_id' => MediaAsset::factory()->withVariants()->create(['width' => 256, 'height' => 256])->id], 'app_icon_media_id'],
    'app icon in quarantine' => [fn () => ['app_icon_media_id' => MediaAsset::factory()->create(['width' => 1024, 'height' => 1024])->id], 'app_icon_media_id'],
    'tax id with markup' => [fn () => ['tax_id' => '<b>123</b>'], 'tax_id'],
    'plain http map link' => [fn () => ['map_url' => 'http://maps.example.com/acme'], 'map_url'],
    'latitude without longitude' => [fn () => ['map_latitude' => '52.2297', 'map_longitude' => null], 'map_longitude'],
    'longitude without latitude' => [fn () => ['map_latitude' => null, 'map_longitude' => '21.0122'], 'map_latitude'],
    'latitude out of range' => [fn () => ['map_latitude' => '91', 'map_longitude' => '21.0122'], 'map_latitude'],
    'longitude out of range' => [fn () => ['map_latitude' => '52.2297', 'map_longitude' => '-181'], 'map_longitude'],
    'coordinates as text' => [fn () => ['map_latitude' => 'north', 'map_longitude' => 'east'], 'map_latitude'],
    'full meta tag as verification' => [fn () => ['google_site_verification' => '<meta name="google-site-verification" content="abc">'], 'google_site_verification'],
    'unknown weekday' => [fn () => ['opening_hours' => ['funday' => ['opens' => '09:00', 'closes' => '17:00']]], 'opening_hours'],
    'closing before opening' => [fn () => ['opening_hours' => ['monday' => ['opens' => '17:00', 'closes' => '09:00']]], 'opening_hours.monday.closes'],
    'opening without closing' => [fn () => ['opening_hours' => ['monday' => ['opens' => '09:00', 'closes' => null]]], 'opening_hours.monday.closes'],
    'malformed time' => [fn () => ['opening_hours' => ['monday' => ['opens' => '9am', 'closes' => '17:00']]], 'opening_hours.monday.opens'],
    'too many recipients' => [fn () => ['contact_recipients' => ['a@acme.test', 'b@acme.test', 'c@acme.test', 'd@acme.test', 'e@acme.test', 'f@acme.test']], 'contact_recipients'],
    'duplicate recipient' => [fn () => ['contact_recipients' => ['a@acme.test', 'A@acme.test']], 'contact_recipients.1'],
    'invalid recipient' => [fn () => ['contact_recipients' => ['not-an-email']], 'contact_recipients.0'],
    'header injection in a recipient' => [fn () => ['contact_recipients' => ["a@acme.test\r\nBcc: x@evil.test"]], 'contact_recipients.0'],
    'too long auto-reply' => [fn () => ['translations' => ['en' => ['auto_reply_text' => str_repeat('a', 1001)]]], 'translations.en.auto_reply_text'],
    'plausible domain with a scheme' => [fn () => ['plausible_domain' => 'https://acme.test'], 'plausible_domain'],
    'plausible domain with a path' => [fn () => ['plausible_domain' => 'acme.test/blog'], 'plausible_domain'],
    'plausible domain with a port' => [fn () => ['plausible_domain' => 'acme.test:8080'], 'plausible_domain'],
    'plausible domain with a space' => [fn () => ['plausible_domain' => 'acme .test'], 'plausible_domain'],
    'plausible domain without a dot' => [fn () => ['plausible_domain' => 'localhost'], 'plausible_domain'],
    'plausible domain with a leading hyphen' => [fn () => ['plausible_domain' => '-acme.test'], 'plausible_domain'],
    'plausible domain with user info' => [fn () => ['plausible_domain' => 'user@acme.test'], 'plausible_domain'],
    'too long plausible domain' => [fn () => ['plausible_domain' => str_repeat('a', 250).'.test'], 'plausible_domain'],
    'unknown announcement tone' => [fn () => ['announcement_tone' => 'danger'], 'announcement_tone'],
    'announcement on without fallback text' => [fn () => ['announcement_enabled' => true, 'translations' => ['pl' => ['announcement_text' => 'Nieczynne']]], 'translations.en.announcement_text'],
    'too long announcement' => [fn () => ['translations' => ['en' => ['announcement_text' => str_repeat('a', 161)]]], 'translations.en.announcement_text'],
    'html in the announcement' => [fn () => ['translations' => ['en' => ['announcement_text' => 'Closed <a href="x">here</a>']]], 'translations.en.announcement_text'],
    'line break in the announcement' => [fn () => ['translations' => ['en' => ['announcement_text' => "Closed\ntoday"]]], 'translations.en.announcement_text'],
    'announcement link without a label' => [fn () => ['announcement_link_url' => '/contact', 'translations' => ['en' => ['announcement_text' => 'Closed']]], 'translations.en.announcement_link_label'],
    'javascript announcement link' => [fn () => ['announcement_link_url' => 'javascript:alert(1)'], 'announcement_link_url'],
    'protocol-relative announcement link' => [fn () => ['announcement_link_url' => '//evil.test/x'], 'announcement_link_url'],
    'announcement link with spaces' => [fn () => ['announcement_link_url' => '/a b'], 'announcement_link_url'],
    'announcement ending before it starts' => [fn () => ['announcement_starts_on' => '2026-12-26', 'announcement_ends_on' => '2026-12-24'], 'announcement_ends_on'],
    'malformed announcement date' => [fn () => ['announcement_starts_on' => '24.12.2026'], 'announcement_starts_on'],
]);

test('the plausible domain is saved lowercase, audited and shown in the form', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['plausible_domain' => ' Shop.Acme.TEST ']))
        ->assertSessionHasNoErrors();

    expect(SiteSetting::query()->sole()->plausible_domain)->toBe('shop.acme.test')
        ->and(AuditLog::query()->sole()->changes['plausible_domain'])->toEqual(['old' => null, 'new' => 'shop.acme.test']);

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('settings.plausibleDomain', 'shop.acme.test'));
});

test('an editor cannot change the plausible domain', function () {
    SiteSetting::factory()->create(['plausible_domain' => 'acme.test']);

    $this->actingAs(User::factory()->editor()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['plausible_domain' => 'evil.test']))
        ->assertForbidden();

    expect(SiteSetting::query()->sole()->plausible_domain)->toBe('acme.test')
        ->and(AuditLog::query()->exists())->toBeFalse();
});

test('the cookie banner texts saved in the panel replace the defaults of their language only', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'translations' => [
                'pl' => ['cookie_banner_title' => 'Ciasteczka', 'cookie_banner_description' => 'Mierzymy ruch za Twoją zgodą.'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $this->get('/pl')->assertInertia(fn (Assert $inertia) => $inertia
        ->where('consent.title', 'Ciasteczka')
        ->where('consent.description', 'Mierzymy ruch za Twoją zgodą.'));

    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia
        ->where('consent.title', null)
        ->where('consent.description', null));
});

test('the announcement bar is saved with whole days, audited and shown in the form', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'announcement_enabled' => true,
            'announcement_tone' => 'warning',
            'announcement_link_url' => 'https://example.com/hours',
            'announcement_starts_on' => '2026-12-24',
            'announcement_ends_on' => '2026-12-26',
            'translations' => [
                'en' => ['announcement_text' => 'Closed 24–26.12', 'announcement_link_label' => 'Opening hours'],
                'pl' => ['announcement_text' => '', 'announcement_link_label' => ''],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->announcement_enabled)->toBeTrue()
        ->and($settings->announcement_tone)->toBe(AnnouncementTone::Warning)
        ->and($settings->announcement_link_url)->toBe('https://example.com/hours')
        ->and($settings->announcement_starts_at?->toDateTimeString())->toBe('2026-12-24 00:00:00')
        ->and($settings->announcement_ends_at?->toDateTimeString())->toBe('2026-12-26 23:59:59');

    expect(SiteSettingTranslation::query()->pluck('locale')->all())->toBe(['en']);

    $changes = AuditLog::query()->sole()->changes;
    expect($changes['announcement_enabled'])->toEqual(['old' => null, 'new' => true])
        ->and($changes['announcement_tone']['new'])->toBe('warning')
        ->and($changes['en.announcement_text'])->toEqual(['old' => null, 'new' => 'Closed 24–26.12']);

    $this->actingAs($admin)
        ->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('settings.announcementEnabled', true)
            ->where('settings.announcementTone', 'warning')
            ->where('settings.announcementStartsOn', '2026-12-24')
            ->where('settings.announcementEndsOn', '2026-12-26')
            ->where('settings.translations.en.announcementText', 'Closed 24–26.12')
            ->where('settings.translations.en.announcementLinkLabel', 'Opening hours')
        );
});

test('an editor cannot turn on the announcement bar', function () {
    $settings = SiteSetting::factory()->create();

    $this->actingAs(User::factory()->editor()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'updated_at' => $settings->updated_at?->toIso8601String(),
            'announcement_enabled' => true,
            'translations' => ['en' => ['announcement_text' => 'Hacked']],
        ]))
        ->assertForbidden();

    expect($settings->refresh()->announcement_enabled)->toBeFalse()
        ->and(SiteSettingTranslation::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->exists())->toBeFalse();
});

test('recipients and the auto-reply are saved, the recipients audited without their addresses', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'contact_recipients' => ['one@acme.test', 'two@acme.test'],
            'contact_auto_reply' => true,
            'translations' => ['en' => ['auto_reply_text' => 'Thanks, we reply within a day.']],
        ]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->contact_recipients)->toBe(['one@acme.test', 'two@acme.test'])
        ->and($settings->contact_recipient_email)->toBe('one@acme.test')
        ->and($settings->contact_auto_reply)->toBeTrue()
        ->and($settings->translations()->where('locale', 'en')->value('auto_reply_text'))->toBe('Thanks, we reply within a day.');

    $changes = AuditLog::query()->sole()->changes;
    expect($changes['contact_recipients'])->toBe(['redacted' => true])
        ->and(json_encode($changes))->not->toContain('two@acme.test');
});

test('appearance and company details are saved, audited and shown in the form', function () {
    $admin = User::factory()->admin()->create();
    $favicon = MediaAsset::factory()->withVariants()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'theme' => 'ocean',
            'default_theme' => 'dark',
            'favicon_media_id' => $favicon->id,
            'tax_id' => 'PL 123-456-32-18',
            'map_url' => 'https://maps.example.com/acme',
            'map_latitude' => '52.229676',
            'map_longitude' => '21.012229',
            'google_site_verification' => 'abc_DEF-123',
            'opening_hours' => [
                'monday' => ['opens' => '09:00', 'closes' => '17:00'],
                'saturday' => ['opens' => '10:00', 'closes' => '14:00'],
                'sunday' => ['opens' => '', 'closes' => ''],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->theme)->toBe('ocean')
        ->and($settings->default_theme)->toBe(ThemePreference::Dark)
        ->and($settings->favicon_media_id)->toBe($favicon->id)
        ->and($settings->tax_id)->toBe('PL 123-456-32-18')
        ->and($settings->opening_hours)->toHaveCount(7)
        ->and($settings->opening_hours[0])->toBe(['day' => 'monday', 'opens' => '09:00', 'closes' => '17:00'])
        ->and($settings->opening_hours[1])->toBe(['day' => 'tuesday', 'opens' => null, 'closes' => null])
        ->and($settings->map_latitude)->toBe(52.229676)
        ->and($settings->map_longitude)->toBe(21.012229)
        ->and($settings->opening_hours[5])->toBe(['day' => 'saturday', 'opens' => '10:00', 'closes' => '14:00']);

    expect(AuditLog::query()->sole()->changes)
        ->toHaveKeys(['theme', 'default_theme', 'favicon_media_id', 'tax_id', 'map_url', 'map_latitude', 'map_longitude', 'opening_hours', 'google_site_verification']);

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('settings.theme', 'ocean')
            ->where('activeTheme', 'ocean')
            ->where('settings.defaultTheme', 'dark')
            ->where('settings.openingHours.monday', ['opens' => '09:00', 'closes' => '17:00'])
            ->where('settings.openingHours.tuesday', ['opens' => '', 'closes' => ''])
        );
});

test('a week without any open day stores no opening hours', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'opening_hours' => ['monday' => ['opens' => '', 'closes' => '']],
        ]))
        ->assertSessionHasNoErrors();

    expect(SiteSetting::query()->sole()->opening_hours)->toBeNull();
});

test('the brand name can be changed alone from the console', function () {
    $settings = SiteSetting::factory()->create(['site_name' => 'Old', 'contact_email' => 'keep@acme.test']);
    SiteSettingTranslation::factory()->for($settings)->create(['tagline' => 'Kept']);

    app(UpdateSiteSettings::class)->updateSiteName('  New Brand  ');

    $settings->refresh();
    expect($settings->site_name)->toBe('New Brand')
        ->and($settings->contact_email)->toBe('keep@acme.test')
        ->and($settings->translations()->sole()->tagline)->toBe('Kept');

    $audit = AuditLog::query()->sole();
    expect($audit->actor_id)->toBeNull()
        ->and($audit->changes)->toEqual(['site_name' => ['old' => 'Old', 'new' => 'New Brand']]);
});

test('the console creates the settings row when setting the name for the first time', function () {
    app(UpdateSiteSettings::class)->updateSiteName('First Brand');

    expect(SiteSetting::query()->sole()->site_name)->toBe('First Brand');
});

test('an invalid brand name from the console is rejected', function () {
    expect(fn () => app(UpdateSiteSettings::class)->updateSiteName("Bad\nName"))
        ->toThrow(ValidationException::class);

    expect(SiteSetting::query()->exists())->toBeFalse();
});

test('the announcement can be shown as a popup', function () {
    SiteSetting::factory()->create(['announcement_enabled' => true, 'announcement_display' => 'popup']);
    SiteSetting::query()->firstOrFail()->translations()->updateOrCreate(['locale' => 'en'], ['announcement_text' => 'News']);

    $announcement = app(SiteSettingsRepository::class)->announcement('en');

    expect($announcement?->display)->toBe(AnnouncementDisplay::Popup);
});

test('the article page switches are saved and kept when the form omits them', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->put(route('admin.site-settings.update'), siteSettingsPayload([
        'article_display' => ['reading_time' => false, 'toc' => true, 'related' => false, 'neighbours' => true, 'updated_at' => false, 'author' => true],
    ]))->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->articleDisplay())->toBe(['reading_time' => false, 'toc' => true, 'related' => false, 'neighbours' => true, 'updated_at' => false, 'author' => true]);

    $this->put(route('admin.site-settings.update'), siteSettingsPayload([
        'updated_at' => $settings->updated_at->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($settings->fresh()->articleDisplay()['related'])->toBeFalse();

    $this->put(route('admin.site-settings.update'), siteSettingsPayload([
        'updated_at' => $settings->fresh()->updated_at->toIso8601String(),
        'article_display' => ['popups' => true],
    ]))->assertSessionHasErrors('article_display');
});

test('a square clean image of at least 512 px is saved as the app icon', function () {
    $admin = User::factory()->admin()->create();
    $icon = MediaAsset::factory()->withVariants()->create(['width' => 1024, 'height' => 1024]);

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['app_icon_media_id' => $icon->id]))
        ->assertSessionHasNoErrors();

    expect(SiteSetting::query()->sole()->app_icon_media_id)->toBe($icon->id);

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('settings.appIconMediaId', $icon->id));
});

test('new content opens in the editor chosen in the settings, rich text by default', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    foreach (['admin.pages.create', 'admin.articles.create'] as $screen) {
        $this->get(route($screen))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('defaultContentFormat', 'tiptap'));
    }

    $this->put(route('admin.site-settings.update'), siteSettingsPayload(['default_content_format' => 'markdown']))
        ->assertSessionHasNoErrors();

    foreach (['admin.pages.create', 'admin.articles.create'] as $screen) {
        $this->get(route($screen))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('defaultContentFormat', 'markdown'));
    }
});

test('an unknown content format is rejected and nothing is saved', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['default_content_format' => 'html']))
        ->assertSessionHasErrors('default_content_format');

    expect(SiteSetting::query()->exists())->toBeFalse();
});

test('the sign-in link of the public header can be hidden and is kept when the form omits it', function () {
    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia->where('site.showLoginLink', true));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['show_login_link' => false]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->show_login_link)->toBeFalse()
        ->and(AuditLog::query()->sole()->changes['show_login_link'])->toEqual(['old' => true, 'new' => false]);

    $this->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('settings.showLoginLink', false));

    $this->put(route('admin.site-settings.update'), siteSettingsPayload([
        'updated_at' => $settings->updated_at->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($settings->fresh()->show_login_link)->toBeFalse();

    auth()->logout();
    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia->where('site.showLoginLink', false));
    // Only the link is hidden; signing in still works.
    $this->get(route('login'))->assertOk();
});

test('an invalid sign-in link switch is rejected and nothing is saved', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['show_login_link' => 'maybe']))
        ->assertSessionHasErrors('show_login_link');

    expect(SiteSetting::query()->exists())->toBeFalse();
});

test('the sticky header is off by default, can be turned on and is kept when the form omits it', function () {
    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia->where('site.stickyHeader', false));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['sticky_header' => true]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->sticky_header)->toBeTrue()
        ->and(AuditLog::query()->sole()->changes['sticky_header'])->toEqual(['old' => false, 'new' => true]);

    $this->put(route('admin.site-settings.update'), siteSettingsPayload([
        'updated_at' => $settings->updated_at->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($settings->fresh()->sticky_header)->toBeTrue();

    auth()->logout();
    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia->where('site.stickyHeader', true));
});

test('an invalid sticky header switch is rejected and nothing is saved', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['sticky_header' => 'maybe']))
        ->assertSessionHasErrors('sticky_header');

    expect(SiteSetting::query()->exists())->toBeFalse();
});

test('the alert and report recipients are saved, audited without their addresses and shown in the form', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload([
            'ops_alert_emails' => ' ops@acme.test ,second@acme.test',
            'ops_report_emails' => 'owner@acme.test',
        ]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->ops_alert_emails)->toBe('ops@acme.test, second@acme.test')
        ->and($settings->ops_report_emails)->toBe('owner@acme.test');

    $changes = AuditLog::query()->sole()->changes;
    expect($changes['ops_alert_emails'])->toBe(['redacted' => true])
        ->and($changes['ops_report_emails'])->toBe(['redacted' => true])
        ->and(json_encode($changes))->not->toContain('owner@acme.test');

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('settings.opsAlertEmails', 'ops@acme.test, second@acme.test')
            ->where('settings.opsReportEmails', 'owner@acme.test')
        );
});

test('the alert and report recipients are kept when the form omits them and cleared when sent empty', function () {
    $admin = User::factory()->admin()->create();
    $settings = SiteSetting::factory()->create(['ops_alert_emails' => 'ops@acme.test', 'ops_report_emails' => 'owner@acme.test']);
    $settings->forceFill(['updated_at' => Carbon::parse('2026-09-01 10:00:00')])->save();
    $version = '2026-09-01T10:00:00+00:00';

    $this->actingAs($admin)->put(route('admin.site-settings.update'), siteSettingsPayload(['updated_at' => $version]))
        ->assertSessionHasNoErrors();

    expect($settings->refresh()->ops_alert_emails)->toBe('ops@acme.test')
        ->and($settings->ops_report_emails)->toBe('owner@acme.test');

    $this->actingAs($admin)->put(route('admin.site-settings.update'), siteSettingsPayload([
        'updated_at' => $settings->updated_at?->toIso8601String(),
        'ops_alert_emails' => '',
        'ops_report_emails' => '',
    ]))->assertSessionHasNoErrors();

    expect($settings->refresh()->ops_alert_emails)->toBeNull()
        ->and($settings->ops_report_emails)->toBeNull();
});

test('invalid alert and report recipients are rejected without saving anything', function (array $override, string $errorKey) {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload($override))
        ->assertSessionHasErrors($errorKey);

    expect(SiteSetting::query()->exists())->toBeFalse();
})->with([
    'not an address' => [['ops_alert_emails' => 'not-an-email'], 'ops_alert_emails'],
    'one bad address in a list' => [['ops_report_emails' => 'ok@acme.test, nope'], 'ops_report_emails'],
    'six addresses' => [['ops_alert_emails' => 'a@acme.test,b@acme.test,c@acme.test,d@acme.test,e@acme.test,f@acme.test'], 'ops_alert_emails'],
    'duplicate address' => [['ops_alert_emails' => 'a@acme.test, A@acme.test'], 'ops_alert_emails'],
    'header injection' => [['ops_alert_emails' => "a@acme.test\r\nBcc: x@evil.test"], 'ops_alert_emails'],
    'too long' => [['ops_report_emails' => str_repeat('a', 495).'@b.test'], 'ops_report_emails'],
]);

test('an editor cannot change the alert and report recipients', function () {
    SiteSetting::factory()->create(['ops_alert_emails' => 'ops@acme.test']);

    $this->actingAs(User::factory()->editor()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['ops_alert_emails' => 'evil@evil.test']))
        ->assertForbidden();

    expect(SiteSetting::query()->sole()->ops_alert_emails)->toBe('ops@acme.test')
        ->and(AuditLog::query()->exists())->toBeFalse();
});
