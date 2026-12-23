<?php

namespace App\Services\Security;

use App\Enums\SecurityEventType;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Ops\ClientIdentity;
use App\Services\Ops\OpsAlerter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * One JSON line per security event on the `security` log channel (ship it off
 * the host with the log agent; see docs/security/security-events.md) and, on
 * request, the same operator alert as every other critical event.
 *
 * `details` hold ids, enum values and counters only: no names, addresses,
 * tokens or exception messages.
 */
class SecurityEvents
{
    public function __construct(private readonly OpsAlerter $alerter) {}

    /**
     * A role as an event may name it: a panel role's name is free text.
     */
    public static function roleReference(?string $name, mixed $id): ?string
    {
        return match (true) {
            $name === null => null,
            UserRole::tryFrom($name) !== null => $name,
            default => 'custom:'.$id,
        };
    }

    /**
     * Written after the surrounding transaction commits: a rolled back change
     * never happened and is not reported.
     *
     * @param  array<string, int|string|null>  $details
     * @param  bool  $alert  False when the caller already raises its own alert.
     */
    public function record(SecurityEventType $type, array $details = [], ?User $actor = null, string $outcome = 'success', bool $alert = true): void
    {
        DB::afterCommit(function () use ($type, $details, $actor, $outcome, $alert): void {
            $event = $this->event($type, $details, $actor, $outcome);

            try {
                Log::channel('security')->log($type->severity() === 'critical' ? 'critical' : 'warning', 'security.'.$type->value, $event);
            } catch (Throwable $exception) {
                // A full disk must not undo the action; the alert below still goes out.
                Log::warning('security.event_not_written', ['type' => $type->value, 'exception' => $exception::class]);
            }

            if (! $alert) {
                return;
            }

            $this->alerter->critical(
                'security.'.$type->value,
                ['event_id' => $event['event_id'], 'planned' => $event['planned'], 'actor' => $event['actor']['type'], ...$details],
                dedupeKey: implode('|', array_map(strval(...), $details)),
            );
        });
    }

    /**
     * @param  array<string, int|string|null>  $details
     * @return array{schema_version: int, event_id: string, type: string, severity: string, outcome: string, occurred_at: string, application_id: string, environment: string, release_id: ?string, correlation_id: string, planned: bool, actor: array{type: string, id: ?int}, details: array<string, int|string|null>}
     */
    private function event(SecurityEventType $type, array $details, ?User $actor, string $outcome): array
    {
        $release = config('ops.release');

        return [
            'schema_version' => 1,
            'event_id' => (string) Str::ulid(),
            'type' => $type->value,
            'severity' => $type->severity(),
            'outcome' => $outcome,
            'occurred_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'),
            'application_id' => ClientIdentity::id() ?? Str::slug((string) config('app.name')),
            'environment' => (string) config('app.env'),
            'release_id' => is_string($release) && $release !== '' ? $release : null,
            'correlation_id' => $this->correlationId(),
            'planned' => $this->planned(),
            'actor' => [
                'type' => $actor !== null ? 'user' : (app()->runningInConsole() ? 'console' : 'system'),
                'id' => $actor?->id,
            ],
            'details' => $details,
        ];
    }

    /**
     * The Nginx request id when there is one (as in the other JSON logs), else
     * one id shared by the events of this process or request.
     */
    private function correlationId(): string
    {
        $requestId = $_SERVER['REQUEST_ID'] ?? null;

        if (is_string($requestId) && preg_match('/\A[a-f0-9]{32}\z/', $requestId) === 1) {
            return $requestId;
        }

        return Context::getHidden('correlation_id') ?? tap(bin2hex(random_bytes(16)), fn (string $id) => Context::addHidden('correlation_id', $id));
    }

    /**
     * An announced maintenance window only labels events; it never silences
     * them, so it cannot be used to hide a change.
     */
    private function planned(): bool
    {
        $until = config('ops.security.planned_until');

        if (! is_string($until) || $until === '') {
            return false;
        }

        try {
            return CarbonImmutable::parse($until)->isFuture();
        } catch (Throwable) {
            return false;
        }
    }
}
