<?php

use App\Services\Ops\SlackAlertFormatter;

test('the slack payload is a single text field with the client, environment, event, context and release', function () {
    $payload = SlackAlertFormatter::payload(
        'ops.queue.job_failed',
        ['job' => 'App\Jobs\X', 'attempts' => 3, 'final' => true, 'reason' => null],
        'acme',
        'production',
        '20261218T101500Z',
    );

    expect(array_keys($payload))->toBe(['text'])
        ->and($payload['text'])->toStartWith(':rotating_light: *[acme][production]* `ops.queue.job_failed`')
        ->and($payload['text'])->toContain("job: App\\Jobs\\X\n")
        ->toContain("attempts: 3\n")
        ->toContain("final: true\n")
        ->toContain('reason: null')
        ->toContain("release: 20261218T101500Z\n");
});

test('a missing client and release are named instead of left blank', function () {
    $payload = SlackAlertFormatter::payload('ops.backup.failed', [], null, 'staging', null);

    expect($payload['text'])->toStartWith(':rotating_light: *[unknown][staging]* `ops.backup.failed`')
        ->toContain('release: unknown');
});

test('the slack text escapes & < > in every value so nobody is mentioned or linked', function () {
    $payload = SlackAlertFormatter::payload(
        'ops.<!channel>',
        ['note' => '<!channel> <!here> <https://evil.test|click> & <@U123>', '<!everyone>' => 'x'],
        'acme',
        '<prod>',
        '<!here>',
    );

    expect($payload['text'])
        ->not->toContain('<')
        ->not->toContain('>')
        ->toContain('&lt;!channel&gt;')
        ->toContain('&lt;https://evil.test|click&gt; &amp; &lt;@U123&gt;');
});

test('a line break in a value cannot start a new line of the message', function () {
    $payload = SlackAlertFormatter::payload('ops.x', ['note' => "first\nsecond: forged\r\n*bold*"], 'acme', 'production', null);

    expect($payload['text'])->toContain('note: first second: forged *bold*');
});

test('the slack text is cut to 3000 characters at a line boundary and says so', function () {
    $context = [];
    foreach (range(1, 80) as $i) {
        $context['key'.$i] = str_repeat('<&>', 100);
    }

    $text = SlackAlertFormatter::payload('ops.x', $context, 'acme', 'production', null)['text'];

    expect(mb_strlen($text))->toBeLessThanOrEqual(3000)
        ->and($text)->toEndWith('… (cut)')
        ->and($text)->not->toMatch('/&[a-z]*\z/')
        ->and($text)->toContain('key1: ');
});

test('one very long value is shortened before it fills the message', function () {
    $text = SlackAlertFormatter::payload('ops.x', ['long' => str_repeat('a', 5000), 'after' => 'kept'], 'acme', 'production', null)['text'];

    expect(mb_strlen($text))->toBeLessThanOrEqual(3000)
        ->and($text)->toContain('after: kept')
        ->and($text)->toContain('long: '.str_repeat('a', 200).'…');
});
