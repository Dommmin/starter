<?php

namespace App\Services\Ops;

/**
 * The Slack form of an operator alert: one `text` field in Slack's mrkdwn.
 *
 * Slack turns `<!channel>`, `<@U123>` and `<https://x|label>` into mentions and
 * links, so `&`, `<` and `>` are escaped in every value, as Slack documents.
 * Line breaks inside a value are folded away so a value cannot forge a line,
 * and the message is cut at a line boundary below Slack's text limit.
 */
final class SlackAlertFormatter
{
    private const MESSAGE_LIMIT = 3000;

    private const VALUE_LIMIT = 200;

    private const CUT_MARK = '… (cut)';

    /**
     * @param  array<string, scalar|null>  $context
     * @return array{text: string}
     */
    public static function payload(string $event, array $context, ?string $client, string $environment, ?string $release): array
    {
        $lines = [sprintf(
            ':rotating_light: *[%s][%s]* `%s`',
            self::escape($client ?? 'unknown'),
            self::escape($environment),
            self::escape($event),
        )];

        $lines[] = 'release: '.self::escape($release ?? 'unknown');

        foreach ($context as $key => $value) {
            $lines[] = self::escape((string) $key).': '.self::escape(self::limit(self::stringify($value)));
        }

        return ['text' => self::fit($lines)];
    }

    /**
     * @param  non-empty-list<string>  $lines
     */
    private static function fit(array $lines): string
    {
        $text = implode("\n", $lines);

        if (mb_strlen($text) <= self::MESSAGE_LIMIT) {
            return $text;
        }

        $room = self::MESSAGE_LIMIT - mb_strlen("\n".self::CUT_MARK);
        $kept = array_shift($lines);

        foreach ($lines as $line) {
            if (mb_strlen($kept."\n".$line) > $room) {
                break;
            }

            $kept .= "\n".$line;
        }

        return $kept."\n".self::CUT_MARK;
    }

    private static function stringify(bool|float|int|string|null $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };
    }

    private static function limit(string $value): string
    {
        return mb_strlen($value) > self::VALUE_LIMIT ? mb_substr($value, 0, self::VALUE_LIMIT).'…' : $value;
    }

    private static function escape(string $value): string
    {
        $value = (string) preg_replace('/\s+/u', ' ', $value);

        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $value);
    }
}
