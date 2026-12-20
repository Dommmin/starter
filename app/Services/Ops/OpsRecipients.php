<?php

namespace App\Services\Ops;

use App\Models\SiteSetting;
use Throwable;

/**
 * Who receives operator alerts and the weekly report: the addresses saved in
 * the panel, else the environment ones. The panel value is read straight from
 * the table, and a database that cannot be read falls back to the environment
 * without throwing, because the alert may be about that very database.
 */
class OpsRecipients
{
    /**
     * @return list<string>
     */
    public function alerts(): array
    {
        return $this->resolve('ops_alert_emails', 'ops.alerts.mail_to');
    }

    /**
     * @return list<string>
     */
    public function report(): array
    {
        return $this->resolve('ops_report_emails', 'ops.report.mail_to');
    }

    /**
     * @return list<string>
     */
    private function resolve(string $column, string $configKey): array
    {
        try {
            $saved = SiteSetting::query()->whereKey(SiteSetting::SINGLETON_ID)->value($column);
        } catch (Throwable) {
            $saved = null;
        }

        $addresses = self::parse($saved);

        return $addresses !== [] ? $addresses : self::parse(config($configKey));
    }

    /**
     * Valid addresses of a comma-separated list; anything else is dropped.
     *
     * @return list<string>
     */
    public static function parse(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
        ));
    }
}
