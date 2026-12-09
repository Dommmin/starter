<?php

namespace App\Support\Seo;

use SensitiveParameter;

/**
 * The two parts of a Google service account key file the panel keeps. The
 * rest of the file, its token address included, is ignored, so a pasted file
 * cannot redirect the signed request anywhere else.
 */
final readonly class ServiceAccountKey
{
    private function __construct(
        public string $clientEmail,
        #[SensitiveParameter]
        public string $privateKey,
    ) {}

    /**
     * Null when the text is not a service account key with a usable RSA key.
     */
    public static function fromJson(#[SensitiveParameter] string $json): ?self
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ($data['type'] ?? null) !== 'service_account') {
            return null;
        }

        $email = $data['client_email'] ?? null;
        $key = $data['private_key'] ?? null;

        if (! is_string($email) || ! is_string($key) || strlen($email) > 255
            || preg_match('/^[a-z0-9._-]+@[a-z0-9.-]+\.gserviceaccount\.com$/', $email) !== 1) {
            return null;
        }

        $parsed = openssl_pkey_get_private($key);

        if ($parsed === false || (openssl_pkey_get_details($parsed)['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            return null;
        }

        return new self($email, $key);
    }
}
