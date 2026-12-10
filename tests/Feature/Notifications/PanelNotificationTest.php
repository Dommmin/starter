<?php

use App\Actions\Contact\SubmitContactMessage;
use App\Actions\Media\RecordMediaScanResult;
use App\Actions\Notifications\NotifyPanel;
use App\Enums\PanelNotificationKind;
use App\Jobs\SendContactMessage;
use App\Models\ContactMessage;
use App\Models\MediaAsset;
use App\Models\User;
use App\Repositories\Notifications\PanelNotificationRepository;
use App\Services\Media\ScanResult;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function panelAdmin(): User
{
    return User::factory()->admin()->create();
}

test('a contact message reaches panel accounts without any personal data', function () {
    Queue::fake();
    $admin = panelAdmin();
    $reader = User::factory()->create();

    $message = app(SubmitContactMessage::class)->handle('Jan Testowy', 'jan@example.com', 'Tajna treść', 'pl');

    expect($admin->notifications()->sole()->type)->toBe('contactReceived')
        ->and($admin->notifications()->sole()->data)->toBe(['subjectId' => $message->id, 'label' => null])
        ->and($reader->notifications()->count())->toBe(0);
});

test('a failed delivery and a rejected file are reported', function () {
    Storage::fake('local');
    $admin = panelAdmin();
    $message = ContactMessage::factory()->create();
    $asset = MediaAsset::factory()->create(['disk' => 'local']);

    (new SendContactMessage($message->id))->failed(null);
    app(RecordMediaScanResult::class)->handle($asset, ScanResult::infected('Eicar'));

    expect($admin->notifications()->pluck('type')->sort()->values()->all())->toBe(['contactFailed', 'mediaRejected']);
});

test('the same unread event is not repeated until it is read', function () {
    $admin = panelAdmin();
    $notify = app(NotifyPanel::class);

    $notify->handle(PanelNotificationKind::ContactFailed, 7);
    $notify->handle(PanelNotificationKind::ContactFailed, 7);

    expect($admin->notifications()->count())->toBe(1);

    $admin->unreadNotifications()->update(['read_at' => now()]);
    $notify->handle(PanelNotificationKind::ContactFailed, 7);

    expect($admin->notifications()->count())->toBe(2);
});

test('an account lists, reads and clears its own entries', function () {
    $admin = panelAdmin();
    app(NotifyPanel::class)->handle(PanelNotificationKind::ContactReceived, 1);
    app(NotifyPanel::class)->handle(PanelNotificationKind::ContactReceived, 2);
    $id = $admin->notifications()->get()->firstWhere('data.subjectId', 1)->id;

    $this->actingAs($admin)->getJson(route('admin.notifications.index'))
        ->assertOk()
        ->assertJsonPath('unread', 2)
        ->assertJsonCount(2, 'items');

    $this->actingAs($admin)->postJson(route('admin.notifications.read', $id))->assertJsonPath('unread', 1);
    $this->actingAs($admin)->deleteJson(route('admin.notifications.destroy-read'))->assertJsonCount(1, 'items');
    $this->actingAs($admin)->postJson(route('admin.notifications.read-all'))->assertJsonPath('unread', 0);
});

test('nobody reads or changes the entries of another account', function () {
    $owner = panelAdmin();
    app(NotifyPanel::class)->handle(PanelNotificationKind::ContactReceived, 1);
    $id = $owner->notifications()->sole()->id;
    $other = panelAdmin();

    $this->actingAs($other)->getJson(route('admin.notifications.index'))->assertJsonCount(0, 'items');
    $this->actingAs($other)->postJson(route('admin.notifications.read', $id))->assertNotFound();
    $this->actingAs($other)->postJson(route('admin.notifications.read-all'))->assertOk();

    expect($owner->unreadNotifications()->count())->toBe(1);
});

test('an account without panel access is refused', function () {
    $this->actingAs(User::factory()->create())->getJson(route('admin.notifications.index'))->assertForbidden();
});

test('entries disappear with the permission, the account and after 90 days', function () {
    $admin = panelAdmin();
    app(NotifyPanel::class)->handle(PanelNotificationKind::ContactReceived, 1);

    $admin->syncRoles([]);
    expect(app(PanelNotificationRepository::class)->latest($admin->fresh()))->toBeEmpty();

    $this->travel(91)->days();
    app(PanelNotificationRepository::class)->prune();
    expect($admin->notifications()->count())->toBe(0);

    $second = panelAdmin();
    app(NotifyPanel::class)->handle(PanelNotificationKind::ContactReceived, 2);
    $second->delete();
    $this->assertDatabaseCount('notifications', 0);
});
