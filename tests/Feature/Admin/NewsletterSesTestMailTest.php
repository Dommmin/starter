<?php

use App\Models\NewsletterSetting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * A transport that keeps the messages instead of connecting to SES.
 *
 * @return TransportInterface&object{messages: list<Email>}
 */
function recordingSmtpTransport(): TransportInterface
{
    return new class implements TransportInterface
    {
        /** @var list<Email> */
        public array $messages = [];

        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            if ($message instanceof Email) {
                $this->messages[] = $message;
            }

            return null;
        }

        public function __toString(): string
        {
            return 'recording';
        }
    };
}

/**
 * A transport that refuses the credentials the way SES does.
 */
function failingSmtpTransport(string $message): TransportInterface
{
    return new class($message) implements TransportInterface
    {
        public function __construct(private readonly string $failure) {}

        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            throw new TransportException($this->failure);
        }

        public function __toString(): string
        {
            return 'failing';
        }
    };
}

beforeEach(function () {
    config(['modules.newsletter' => true, 'fortify.require_two_factor_for_admin' => false]);

    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->transport = recordingSmtpTransport();
    $this->mailerConfig = null;

    Mail::extend('smtp', function (array $config): TransportInterface {
        $this->mailerConfig = $config;

        return $this->transport;
    });
});

test('a test mail uses the typed values without saving them', function () {
    $this->post(route('admin.newsletter.settings.test'), [
        'ses_region' => 'eu-west-1',
        'ses_smtp_username' => 'AKIATESTUSER',
        'ses_smtp_password' => 'test-smtp-password',
        'from_name' => 'Newsletter',
        'from_address' => 'news@example.test',
    ])->assertSessionHasNoErrors();

    expect(config('mail.mailers.newsletter-ses-test.host'))->toBe('email-smtp.eu-west-1.amazonaws.com')
        ->and($this->mailerConfig['host'])->toBe('email-smtp.eu-west-1.amazonaws.com')
        ->and($this->mailerConfig['username'])->toBe('AKIATESTUSER')
        ->and($this->mailerConfig['password'])->toBe('test-smtp-password')
        ->and($this->transport->messages)->toHaveCount(1);

    $message = $this->transport->messages[0];

    expect($message->getTo()[0]->getAddress())->toBe($this->admin->email)
        ->and($message->getFrom()[0]->getAddress())->toBe('news@example.test')
        ->and($message->getFrom()[0]->getName())->toBe('Newsletter')
        ->and(NewsletterSetting::query()->count())->toBe(0);
});

test('the SMTP error is shown without secrets', function () {
    Mail::extend('smtp', fn (): TransportInterface => failingSmtpTransport(
        'Failed to authenticate on SMTP server with username "AKIATESTUSER" using password "test-smtp-password".',
    ));

    $this->post(route('admin.newsletter.settings.test'), [
        'ses_region' => 'eu-central-1',
        'ses_smtp_username' => 'AKIATESTUSER',
        'ses_smtp_password' => 'test-smtp-password',
    ])->assertSessionHasErrors('ses_test');

    $error = session('errors')->first('ses_test');

    expect($error)->toContain('***')
        ->not->toContain('AKIATESTUSER', 'test-smtp-password')
        ->and(NewsletterSetting::query()->count())->toBe(0);
});

test('stored secrets fill empty fields', function () {
    NewsletterSetting::factory()->create([
        'ses_smtp_username' => 'AKIASTOREDUSER',
        'ses_smtp_password' => 'stored-smtp-password',
    ]);

    $this->post(route('admin.newsletter.settings.test'), [
        'ses_region' => 'eu-central-1',
        'ses_smtp_username' => '',
        'ses_smtp_password' => '',
    ])->assertSessionHasNoErrors();

    expect($this->mailerConfig['username'])->toBe('AKIASTOREDUSER')
        ->and($this->mailerConfig['password'])->toBe('stored-smtp-password')
        ->and($this->transport->messages)->toHaveCount(1)
        ->and($this->transport->messages[0]->getFrom()[0]->getAddress())->toBe(config('mail.from.address'));
});

test('editors cannot send a test', function () {
    $this->actingAs(User::factory()->editor()->create())->withSession(['auth.password_confirmed_at' => time()]);

    $this->post(route('admin.newsletter.settings.test'), [
        'ses_region' => 'eu-central-1',
        'ses_smtp_username' => 'AKIATESTUSER',
        'ses_smtp_password' => 'test-smtp-password',
    ])->assertForbidden();

    expect($this->transport->messages)->toBe([])
        ->and(NewsletterSetting::query()->count())->toBe(0);
});
