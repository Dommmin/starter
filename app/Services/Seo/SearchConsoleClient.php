<?php

namespace App\Services\Seo;

use App\Enums\SearchReportError;
use App\Models\SearchConsoleSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Read-only calls to the Search Console API as the stored service account
 * (OAuth 2.0 JWT bearer grant, signed here, no vendor SDK). Both addresses
 * are fixed; the access token is used for one report and never stored.
 */
class SearchConsoleClient
{
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string API_URL = 'https://www.googleapis.com/webmasters/v3/sites/';

    private const string SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    /**
     * @throws SearchConsoleException
     */
    public function token(SearchConsoleSetting $setting): string
    {
        $assertion = $this->assertion($setting);

        try {
            $response = Http::asForm()->timeout(8)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
        } catch (ConnectionException) {
            throw new SearchConsoleException(SearchReportError::Unavailable);
        }

        $token = $response->json('access_token');

        if ($response->successful() && is_string($token)) {
            return $token;
        }

        throw new SearchConsoleException(
            $response->clientError() ? SearchReportError::Credentials : SearchReportError::Unavailable,
        );
    }

    /**
     * Rows of the search analytics report, best first.
     *
     * @param  array<string, mixed>  $query
     * @return list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>
     *
     * @throws SearchConsoleException
     */
    public function rows(SearchConsoleSetting $setting, string $token, array $query): array
    {
        try {
            $response = Http::withToken($token)->timeout(8)->post(
                self::API_URL.rawurlencode($setting->site_url).'/searchAnalytics/query',
                $query,
            );
        } catch (ConnectionException) {
            throw new SearchConsoleException(SearchReportError::Unavailable);
        }

        if (! $response->successful()) {
            throw new SearchConsoleException(match ($response->status()) {
                401 => SearchReportError::Credentials,
                403, 404 => SearchReportError::Access,
                default => SearchReportError::Unavailable,
            });
        }

        $result = [];

        foreach ((array) $response->json('rows', []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $result[] = [
                'key' => (string) ($row['keys'][0] ?? ''),
                'clicks' => (int) ($row['clicks'] ?? 0),
                'impressions' => (int) ($row['impressions'] ?? 0),
                'ctr' => (float) ($row['ctr'] ?? 0),
                'position' => (float) ($row['position'] ?? 0),
            ];
        }

        return $result;
    }

    private function assertion(SearchConsoleSetting $setting): string
    {
        $now = now()->getTimestamp();
        $payload = $this->encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$this->encode([
            'iss' => $setting->client_email,
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 600,
        ]);

        $key = openssl_pkey_get_private($setting->private_key);

        if ($key === false || ! openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new SearchConsoleException(SearchReportError::Credentials);
        }

        return $payload.'.'.$this->base64($signature);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function encode(array $data): string
    {
        return $this->base64(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
