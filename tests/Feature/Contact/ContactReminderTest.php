<?php

use App\Enums\LeadReminderDelay;
use App\Enums\LeadStatus;
use App\Enums\PanelNotificationKind;
use App\Mail\ContactReminderMail;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

/** @param array<string, mixed> $attributes */
function unanswered(array $attributes = []): ContactMessage
{
    return ContactMessage::factory()->create(['created_at' => now()->subHours(30), ...$attributes]);
}

test('an unanswered message is reminded about once, by mail and under the bell', function () {
    $admin = User::factory()->admin()->create();
    $message = unanswered(['name' => 'Ada Lovelace', 'email' => 'ada@example.test']);

    $this->artisan('contact:remind-unanswered')->assertSuccessful();
    $this->artisan('contact:remind-unanswered')->assertSuccessful();

    Mail::assertSent(ContactReminderMail::class, 1);
    Mail::assertSent(ContactReminderMail::class, function (ContactReminderMail $mail) use ($message) {
        $body = $mail->render();

        return str_contains($body, route('admin.contact.show', $message))
            && ! str_contains($body, 'Ada Lovelace')
            && ! str_contains($body, 'ada@example.test');
    });
    expect($message->refresh()->reminded_at)->not->toBeNull()
        ->and($admin->notifications()->where('type', PanelNotificationKind::ContactUnanswered->value)->count())->toBe(1);
});

test('handled, fresh and already reminded messages are left alone', function () {
    unanswered(['lead_status' => LeadStatus::InProgress]);
    unanswered(['lead_status' => LeadStatus::Replied]);
    unanswered(['lead_status' => LeadStatus::Archived]);
    unanswered(['created_at' => now()->subHours(23)]);
    unanswered(['reminded_at' => now()->subDay()]);

    $this->artisan('contact:remind-unanswered')->assertSuccessful();

    Mail::assertNothingSent();
});

test('the delay chosen in the settings is respected', function (LeadReminderDelay $delay, int $sent) {
    SiteSetting::factory()->create(['lead_reminder_hours' => $delay]);
    unanswered();

    $this->artisan('contact:remind-unanswered')->assertSuccessful();

    Mail::assertSentCount($sent);
})->with([
    'off' => [LeadReminderDelay::Off, 0],
    'one day' => [LeadReminderDelay::Day, 1],
    'two days' => [LeadReminderDelay::TwoDays, 0],
]);

test('an account without access to messages gets nothing under the bell', function () {
    $viewer = User::factory()->create();
    unanswered();

    $this->artisan('contact:remind-unanswered')->assertSuccessful();

    expect($viewer->notifications()->count())->toBe(0);
});

test('a failed mail leaves the message to be reminded about next time', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $message = unanswered();

    $this->artisan('contact:remind-unanswered')->assertFailed();

    expect($message->refresh()->reminded_at)->toBeNull();
});
