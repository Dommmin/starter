<?php

use App\Actions\Contact\SubmitContactMessage;
use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\PushSetting;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\ContactMessageReceived;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\WebPushChannel;

function pushPayload(string $endpoint = 'https://fcm.googleapis.com/fcm/send/device-1'): array
{
    return ['endpoint' => $endpoint, 'public_key' => 'BPublicKey_1-', 'auth_token' => 'authToken_1-'];
}

test('a signed-in user subscribes a device once and can remove it', function () {
    PushSetting::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('push-subscription.store'), pushPayload())->assertRedirect(route('profile.edit'));
    $this->actingAs($user)->post(route('push-subscription.store'), pushPayload())->assertSessionHasNoErrors();

    expect($user->pushSubscriptions()->count())->toBe(1);

    $this->actingAs($user)->delete(route('push-subscription.destroy'), ['endpoint' => pushPayload()['endpoint']]);

    expect($user->pushSubscriptions()->count())->toBe(0);
});

test('a guest cannot subscribe', function () {
    PushSetting::factory()->create();

    $this->post(route('push-subscription.store'), pushPayload())->assertRedirect(route('login'));

    expect(PushSubscription::query()->count())->toBe(0);
});

test('nothing is stored while push is off', function () {
    $this->actingAs(User::factory()->create())->post(route('push-subscription.store'), pushPayload())->assertNotFound();

    expect(PushSubscription::query()->count())->toBe(0);
});

test('only known push services are accepted', function (string $endpoint) {
    PushSetting::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('push-subscription.store'), pushPayload($endpoint))
        ->assertSessionHasErrors('endpoint');

    expect(PushSubscription::query()->count())->toBe(0);
})->with([
    'plain http' => 'http://fcm.googleapis.com/fcm/send/x',
    'internal host' => 'https://redis/x',
    'loopback' => 'https://127.0.0.1/x',
    'look-alike host' => 'https://fcm.googleapis.com.evil.test/x',
    'suffix without a dot' => 'https://evilpush.apple.com/x',
    'credentials' => 'https://user@fcm.googleapis.com/x',
    'other port' => 'https://fcm.googleapis.com:8080/x',
]);

test('the other browser vendors are accepted', function (string $endpoint) {
    PushSetting::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('push-subscription.store'), pushPayload($endpoint))
        ->assertSessionHasNoErrors();
})->with([
    'https://updates.push.services.mozilla.com/wpush/v2/abc',
    'https://web.push.apple.com/abc',
    'https://wns2-par02p.notify.windows.com/w/?token=abc',
]);

test('a user cannot remove the subscription of somebody else', function () {
    $owner = User::factory()->create();
    $owner->updatePushSubscription(pushPayload()['endpoint'], 'key', 'token');

    $this->actingAs(User::factory()->create())
        ->delete(route('push-subscription.destroy'), ['endpoint' => pushPayload()['endpoint']]);

    expect($owner->pushSubscriptions()->count())->toBe(1);
});

test('knowing the endpoint is not enough to take over a subscription', function (array $keys) {
    PushSetting::factory()->create();
    $owner = User::factory()->create();
    $owner->updatePushSubscription(pushPayload()['endpoint'], pushPayload()['public_key'], pushPayload()['auth_token']);
    $intruder = User::factory()->create();

    $this->actingAs($intruder)
        ->post(route('push-subscription.store'), [...pushPayload(), ...$keys])
        ->assertSessionHasErrors('endpoint');

    expect($owner->pushSubscriptions()->count())->toBe(1)
        ->and($intruder->pushSubscriptions()->count())->toBe(0);
})->with([
    'other public key' => [['public_key' => 'BOtherKey']],
    'other auth token' => [['auth_token' => 'otherToken']],
]);

test('the same browser moves its subscription to the account now signed in', function () {
    PushSetting::factory()->create();
    $first = User::factory()->create();
    $first->updatePushSubscription(pushPayload()['endpoint'], pushPayload()['public_key'], pushPayload()['auth_token']);
    $second = User::factory()->create();

    $this->actingAs($second)->post(route('push-subscription.store'), pushPayload())->assertSessionHasNoErrors();

    expect($first->pushSubscriptions()->count())->toBe(0)
        ->and($second->pushSubscriptions()->count())->toBe(1);
});

test('deleting an account removes its subscriptions', function () {
    $user = User::factory()->create();
    $user->updatePushSubscription(pushPayload()['endpoint'], 'key', 'token');

    $user->delete();

    expect(PushSubscription::query()->count())->toBe(0);
});

test('an administrator enables push and the private key never leaves the server', function () {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.system.push.update'), ['contact_email' => 'owner@example.com'])
        ->assertRedirect(route('admin.system.index'));

    $setting = PushSetting::query()->findOrFail(PushSetting::SINGLETON_ID);
    expect($setting->isEnabled())->toBeTrue();
    $this->assertDatabaseMissing('push_settings', ['private_key' => $setting->private_key]);
    expect(AuditLog::query()->sole()->action)->toBe(AuditAction::PushSettingsUpdated);

    $this->actingAs($admin)->get(route('admin.system.index'))
        ->assertOk()
        ->assertDontSee((string) $setting->private_key);
});

test('saving again keeps the keys and the devices', function () {
    $setting = PushSetting::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);
    $admin->updatePushSubscription(pushPayload()['endpoint'], 'key', 'token');

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.system.push.update'), ['contact_email' => 'new@example.com']);

    expect($setting->fresh()->public_key)->toBe('test-public-key')
        ->and(PushSubscription::query()->count())->toBe(1);
});

test('disabling push removes the keys and every device', function () {
    $setting = PushSetting::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);
    $admin->updatePushSubscription(pushPayload()['endpoint'], 'key', 'token');

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('admin.system.push.destroy'));

    expect($setting->fresh()->isEnabled())->toBeFalse()
        ->and(PushSubscription::query()->count())->toBe(0);
});

test('an editor cannot change push settings', function () {
    $editor = User::factory()->create();
    $editor->assignRole(UserRole::Editor->value);

    $this->actingAs($editor)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.system.push.update'), ['contact_email' => 'owner@example.com'])
        ->assertForbidden();

    expect(PushSetting::query()->count())->toBe(0);
});

test('a contact message is pushed only to accounts that may read it', function () {
    Queue::fake();
    Notification::fake();
    PushSetting::factory()->create();

    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);
    $viewer = User::factory()->create();
    $viewer->assignRole(UserRole::Viewer->value);
    $unsubscribed = User::factory()->create();
    $unsubscribed->assignRole(UserRole::Admin->value);
    $admin->updatePushSubscription(pushPayload()['endpoint'], 'key', 'token');
    $viewer->updatePushSubscription(pushPayload('https://web.push.apple.com/v')['endpoint'], 'key', 'token');

    app(SubmitContactMessage::class)->handle('Jan', 'jan@example.com', 'Hello there', 'en');

    Notification::assertSentTo($admin, ContactMessageReceived::class);
    Notification::assertNotSentTo([$viewer, $unsubscribed], ContactMessageReceived::class);
});

test('no push is queued while push is off', function () {
    Queue::fake();
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);
    $admin->updatePushSubscription(pushPayload()['endpoint'], 'key', 'token');

    app(SubmitContactMessage::class)->handle('Jan', 'jan@example.com', 'Hello there', 'en');

    Notification::assertNotSentTo($admin, ContactMessageReceived::class);
});

test('the channel sends with the keys stored in the panel', function () {
    PushSetting::factory()->create();
    $channel = $this->mock(WebPushChannel::class);
    $channel->shouldReceive('send')->once();

    app(PushChannel::class)->send(User::factory()->create(), new Illuminate\Notifications\Notification);

    expect(config('webpush.vapid.public_key'))->toBe('test-public-key')
        ->and(config('webpush.vapid.subject'))->toBe('mailto:owner@example.com');
});

test('the channel does nothing while push is off', function () {
    $this->mock(WebPushChannel::class)->shouldNotReceive('send');

    app(PushChannel::class)->send(User::factory()->create(), new Illuminate\Notifications\Notification);
});

test('the policy allows the service worker', function () {
    expect($this->get('/')->headers->get('Content-Security-Policy-Report-Only'))->toContain("worker-src 'self'");
});
