<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\SmsSetting;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const SYNTHETIC_SMS_TOKEN = 'synthetic-sms-token';

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'sms.driver' => 'smsapi', 'mail.default' => 'array']);
    Http::preventStrayRequests();
});

function smsAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    return $admin;
}

test('an administrator saves the token, stored encrypted and audited without its value', function () {
    $admin = smsAdmin();

    $this->put(route('admin.system.sms.update'), ['api_token' => SYNTHETIC_SMS_TOKEN, 'sender_name' => 'Studio'])
        ->assertRedirect(route('admin.system.index'))
        ->assertSessionHasNoErrors();

    $setting = SmsSetting::query()->sole();
    expect($setting->api_token)->toBe(SYNTHETIC_SMS_TOKEN)
        ->and($setting->updated_by)->toBe($admin->id)
        ->and(DB::table('sms_settings')->value('api_token'))->not->toContain(SYNTHETIC_SMS_TOKEN);

    $audit = AuditLog::query()->sole();
    expect($audit->action)->toBe(AuditAction::SmsSettingsUpdated)
        ->and(json_encode($audit->changes))->not->toContain(SYNTHETIC_SMS_TOKEN);
});

test('an empty token keeps the stored one, and one is required while none is stored', function () {
    smsAdmin();

    $this->put(route('admin.system.sms.update'), ['api_token' => '', 'sender_name' => 'Studio'])
        ->assertSessionHasErrors('api_token');
    expect(SmsSetting::query()->exists())->toBeFalse();

    SmsSetting::factory()->create();

    $this->put(route('admin.system.sms.update'), ['api_token' => '', 'sender_name' => 'Studio'])
        ->assertSessionHasNoErrors();

    expect(SmsSetting::query()->sole()->api_token)->toBe(SYNTHETIC_SMS_TOKEN);
});

test('removing clears the token and the sender name', function () {
    SmsSetting::factory()->create(['sender_name' => 'Studio']);
    smsAdmin();

    $this->delete(route('admin.system.sms.destroy'))->assertRedirect(route('admin.system.index'));

    $setting = SmsSetting::query()->sole();
    expect($setting->api_token)->toBeNull()->and($setting->sender_name)->toBeNull();
});

test('an editor cannot change the access or send a test message', function () {
    Http::fake();
    SmsSetting::factory()->create();
    $this->actingAs(User::factory()->editor()->create())->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('admin.system.sms.update'), ['api_token' => 'another-token'])->assertForbidden();
    $this->delete(route('admin.system.sms.destroy'))->assertForbidden();
    $this->post(route('admin.system.sms.test'), ['phone' => '+48500000000'])->assertForbidden();

    expect(SmsSetting::query()->sole()->api_token)->toBe(SYNTHETIC_SMS_TOKEN);
    Http::assertNotSent(fn (Request $request): bool => $request->url() === SmsSender::SMSAPI_URL);
});

test('the test message goes to SMSAPI with the stored token and sender', function () {
    Http::fake([SmsSender::SMSAPI_URL => Http::response(['count' => 1, 'list' => []])]);
    SmsSetting::factory()->create(['sender_name' => 'Studio']);
    smsAdmin();

    $this->post(route('admin.system.sms.test'), ['phone' => '+48 500 000-000'])
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.SYNTHETIC_SMS_TOKEN)
        && $request['to'] === '48500000000'
        && $request['from'] === 'Studio');
});

test('a rejection in the response body is reported at the number field', function () {
    Http::fake([SmsSender::SMSAPI_URL => Http::response(['error' => 101, 'message' => 'Authorization failed'])]);
    SmsSetting::factory()->create();
    smsAdmin();

    $this->post(route('admin.system.sms.test'), ['phone' => '+48500000000'])
        ->assertSessionHasErrors(['phone' => __('admin.sms.testFailed', ['code' => 101])]);
});

test('the mail driver captures the message without calling SMSAPI or needing a token', function () {
    config(['sms.driver' => 'mail']);
    Http::fake();

    app(SmsSender::class)->send('+48500000000', 'Hello');

    Http::assertNothingSent();
    $message = app('mailer')->getSymfonyTransport()->messages()->sole();
    expect($message->getOriginalMessage()->getTo()[0]->getAddress())->toBe('48500000000@sms.test')
        ->and($message->getOriginalMessage()->getTextBody())->toBe('Hello');
});
