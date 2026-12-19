<?php

use App\Services\Ops\ClientIdentity;

test('the client id is a short lowercase slug or nothing', function (?string $value, ?string $expected) {
    config(['ops.client_id' => $value]);

    expect(ClientIdentity::id())->toBe($expected);
})->with([
    'plain slug' => ['acme', 'acme'],
    'digits and dashes' => ['acme-2', 'acme-2'],
    'longest allowed' => [str_repeat('a', 40), str_repeat('a', 40)],
    'unset' => [null, null],
    'empty' => ['', null],
    'too long' => [str_repeat('a', 41), null],
    'space' => ['ac me', null],
    'new line' => ["acme\nbcc: x", null],
    'bracket that would close a mail subject tag' => ['acme]', null],
    'uppercase' => ['Acme', null],
    'leading dash' => ['-acme', null],
]);

test('the tags name the client and the starter version', function () {
    config(['ops.client_id' => 'acme']);
    $version = trim((string) file_get_contents(base_path('STARTER_VERSION')));

    expect(ClientIdentity::tags())->toBe(['client' => 'acme', 'starter_version' => $version]);
});

test('the tags leave out the client when no valid id is set', function () {
    config(['ops.client_id' => "bad id\n"]);

    expect(ClientIdentity::tags())->not->toHaveKey('client')
        ->and(ClientIdentity::tags())->toHaveKey('starter_version');
});

test('the release comes from the explicit value, then from the RELEASE file, and is null without both', function () {
    $file = tempnam(sys_get_temp_dir(), 'release');
    file_put_contents($file, "20261218T101500Z\n");

    try {
        expect(ClientIdentity::release('abc123', $file))->toBe('abc123')
            ->and(ClientIdentity::release(null, $file))->toBe('20261218T101500Z')
            ->and(ClientIdentity::release('', $file))->toBe('20261218T101500Z')
            ->and(ClientIdentity::release(null, $file.'.missing'))->toBeNull();
    } finally {
        @unlink($file);
    }
});

test('a release name that is not a plain identifier is dropped', function (string $name) {
    $file = tempnam(sys_get_temp_dir(), 'release');
    file_put_contents($file, "fallback-1\n");

    try {
        expect(ClientIdentity::release($name, $file))->toBe('fallback-1');
    } finally {
        @unlink($file);
    }
})->with([
    'space' => ['a b'],
    'new line' => ["a\nb"],
    'slash' => ['a/b'],
    'too long' => [str_repeat('a', 129)],
]);
