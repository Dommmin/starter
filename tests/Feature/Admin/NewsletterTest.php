<?php

use App\Enums\NewsletterStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    config(['modules.newsletter' => true, 'fortify.require_two_factor_for_admin' => false, 'newsletter.mailerlite.api_key' => null]);
    Notification::fake();

    $this->admin = User::factory()->admin()->create();
    $this->subscriber = NewsletterSubscriber::factory()->active()->create(['email' => '=evil@example.com']);
});

test('editors and viewers reach nothing of the newsletter', function (string $role) {
    $translation = ArticleTranslation::factory()->published()->for(Article::factory())->create();
    $user = User::factory()->{$role}()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('admin.newsletter.index'))->assertForbidden();
    $this->get(route('admin.newsletter.export'))->assertForbidden();
    $this->delete(route('admin.newsletter.destroy', $this->subscriber))->assertForbidden();
    $this->get(route('admin.newsletter.settings.edit'))->assertForbidden();
    $this->put(route('admin.newsletter.settings.update'), ['delivery' => 'app', 'mailerlite_group_id' => '1'])->assertForbidden();
    $this->post(route('admin.articles.newsletter.store', $translation->article_id), ['locale' => $translation->locale])->assertForbidden();

    expect(NewsletterSubscriber::query()->count())->toBe(1)
        ->and(NewsletterSetting::query()->count())->toBe(0)
        ->and($translation->refresh()->newsletter_sent_at)->toBeNull();
    Notification::assertNothingSent();
})->with(['editor', 'viewer']);

test('an administrator lists, exports and deletes with an audit trail', function () {
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('admin.newsletter.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('items.0.email', '=evil@example.com'));

    // A spreadsheet must not run the address as a formula.
    expect($this->get(route('admin.newsletter.export'))->assertOk()->streamedContent())->toContain("'=evil@example.com");

    $this->delete(route('admin.newsletter.destroy', $this->subscriber));

    expect(NewsletterSubscriber::query()->count())->toBe(0)
        ->and(AuditLog::query()->pluck('action')->map->value->all())
        ->toContain('resource.exported', 'newsletter.subscriber_deleted');
    expect(AuditLog::query()->get()->toJson())->not->toContain('evil@example.com');
});

test('the keys are stored encrypted and never sent back', function () {
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('admin.newsletter.settings.update'), [
        'delivery' => 'app',
        'mailerlite_api_key' => 'secret-api-key',
        'mailerlite_webhook_secret' => 'secret-hook',
        'mailerlite_group_id' => '42',
        'lead_magnet_media_id' => null,
    ])->assertSessionHasNoErrors();

    $row = (array) DB::table('newsletter_settings')->first();
    expect($row['mailerlite_api_key'])->not->toContain('secret-api-key')
        ->and($this->get(route('admin.newsletter.settings.edit'))->getContent())->not->toContain('secret-api-key', 'secret-hook');

    // An empty key field keeps the stored one.
    $this->put(route('admin.newsletter.settings.update'), ['delivery' => 'app', 'mailerlite_api_key' => '', 'mailerlite_group_id' => '43']);

    expect(NewsletterSetting::query()->sole()->mailerlite_api_key)->toBe('secret-api-key');
});

test('settings need a recently confirmed password', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.newsletter.settings.update'), ['delivery' => 'app', 'mailerlite_group_id' => '1'])
        ->assertRedirect(route('password.confirm'));

    expect(NewsletterSetting::query()->count())->toBe(0);
});

test('the article sends once from the panel', function () {
    $translation = ArticleTranslation::factory()->published()->for(Article::factory())->create(['locale' => 'en']);
    $this->actingAs($this->admin);
    $url = route('admin.articles.newsletter.store', $translation->article_id);

    $this->post($url, ['locale' => 'en'])->assertSessionHasNoErrors();
    $this->post($url, ['locale' => 'en'])->assertSessionHasErrors('locale');

    expect(AuditLog::query()->where('action', 'newsletter.sent')->count())->toBe(1);
});

test('the article editor offers sending only to those who may send', function (string $role, bool $offered) {
    $translation = ArticleTranslation::factory()->published()->for(Article::factory())->create();

    $this->actingAs(User::factory()->{$role}()->create())
        ->get(route('admin.articles.edit', $translation->article_id))
        ->assertInertia(fn (AssertableInertia $page) => $offered
            ? $page->where('newsletterSend', [['locale' => $translation->locale, 'sentAt' => null]])
            : $page->missing('newsletterSend'));
})->with([['admin', true], ['editor', false]]);

test('an administrator can filter suppressed newsletter subscribers', function (NewsletterStatus $status) {
    $subscriber = NewsletterSubscriber::factory()->create(['status' => $status]);

    $this->actingAs($this->admin)
        ->get(route('admin.newsletter.index', ['status' => $status->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)
            ->where('items.0.id', $subscriber->id)
            ->where('items.0.status', $status->value));
})->with([NewsletterStatus::Bounced, NewsletterStatus::Complained]);
