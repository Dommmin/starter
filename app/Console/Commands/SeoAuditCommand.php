<?php

namespace App\Console\Commands;

use App\Actions\Seo\AuditSite;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('app:seo-audit
    {origin? : Origin to crawl, e.g. https://example.com (default: APP_URL)}
    {--max=200 : Maximum number of pages to check}
    {--json= : Also save the report as JSON to this path}')]
#[Description('Crawl the site (robots, sitemap, same-origin links) and report SEO launch blockers')]
class SeoAuditCommand extends Command
{
    public function handle(AuditSite $auditSite): int
    {
        $origin = $this->origin((string) ($this->argument('origin') ?? config('app.url')));

        if ($origin === null) {
            $this->error('The origin must be a plain http(s) origin, e.g. https://example.com.');

            return self::INVALID;
        }

        $report = $auditSite->handle($origin, max(1, (int) $this->option('max')));
        $errors = count(array_filter($report['issues'], fn (array $issue): bool => $issue['severity'] === 'error'));

        if ($report['issues'] !== []) {
            $this->table(
                ['Severity', 'Check', 'URL', 'Detail'],
                array_map(fn (array $issue): array => [$issue['severity'], $issue['check'], $issue['url'], $issue['detail']], $report['issues']),
            );
        }

        $json = $this->option('json');

        if (is_string($json) && $json !== '') {
            File::ensureDirectoryExists(dirname($json));
            File::put($json, (string) json_encode(['origin' => $origin, 'checked_at' => now()->toIso8601String(), ...$report], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        $summary = sprintf('%s: %d page(s), %d blocker(s), %d warning(s).', $origin, $report['pages'], $errors, count($report['issues']) - $errors);

        if ($errors > 0) {
            $this->error($summary);

            return self::FAILURE;
        }

        $this->info($summary);

        return self::SUCCESS;
    }

    /**
     * Scheme, host and optional port only: no credentials, path or query.
     */
    private function origin(string $value): ?string
    {
        $parts = parse_url(rtrim($value, '/'));

        if ($parts === false || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || ($parts['path'] ?? '') !== '') {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
