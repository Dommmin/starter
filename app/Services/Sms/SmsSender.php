<?php

namespace App\Services\Sms;

use App\Models\SmsSetting;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * The one way out for text messages. Sends right away; a feature that sends
 * in response to visitors must queue the call and limit it, because every
 * message costs money. There is no retry here, so a timeout never sends the
 * same text twice.
 */
class SmsSender
{
    public const string SMSAPI_URL = 'https://api.smsapi.pl/sms.do';

    public const string MAIL_DOMAIN = 'sms.test';

    public function usesProvider(): bool
    {
        return config('sms.driver') === 'smsapi';
    }

    /**
     * @param  string  $number  digits with an optional leading `+`
     *
     * @throws SmsNotSent
     */
    public function send(string $number, string $text): void
    {
        $setting = SmsSetting::query()->find(SmsSetting::SINGLETON_ID);

        if (! $this->usesProvider()) {
            $this->sendAsMail($number, $text, $setting?->sender_name);

            return;
        }

        $token = $setting?->api_token;

        if (blank($token)) {
            throw SmsNotSent::withoutToken();
        }

        $response = Http::asForm()
            ->withToken($token)
            ->acceptJson()
            ->timeout(10)
            ->post(self::SMSAPI_URL, array_filter([
                'to' => ltrim($number, '+'),
                'message' => $text,
                'from' => $setting->sender_name,
                'format' => 'json',
                'encoding' => 'utf-8',
            ], filled(...)));

        // SMSAPI reports most errors in the body of a successful response.
        if ($response->failed() || $response->json('error') !== null) {
            throw SmsNotSent::rejected($response->json('error'), $response->status());
        }
    }

    private function sendAsMail(string $number, string $text, ?string $sender): void
    {
        $subject = 'SMS '.$number.(filled($sender) ? ' ('.$sender.')' : '');

        Mail::raw($text, function (Message $message) use ($number, $subject): void {
            $message->to(ltrim($number, '+').'@'.self::MAIL_DOMAIN)->subject($subject);
        });
    }
}
