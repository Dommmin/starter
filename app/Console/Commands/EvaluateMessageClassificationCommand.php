<?php

namespace App\Console\Commands;

use App\Ai\Agents\MessageClassificationAgent;
use App\Enums\ContactMessageCategory;
use App\Jobs\ClassifyContactMessage;
use App\Models\ContactMessage;
use App\Support\Assistant\AiCredentials;
use App\Support\Privacy\ContactDetailsRedactor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use JsonException;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Eval of the contact message classification: runs a labelled dataset of
 * synthetic messages through the real agent and prompt builder and reports
 * accuracy, token usage and latency. Run it by hand after a change of the
 * agent instructions, the model or the redaction; it calls the AI provider
 * and is not part of the test suite.
 *
 * The dataset is synthetic, so the run needs only a provider key, not the
 * `message_classification` feature switch. It bypasses the monthly budget,
 * the daily limit and the audit log: nothing is stored.
 *
 * Fails when accuracy is below `--min-accuracy` or when any lead is marked
 * as spam, the one confusion that loses a customer.
 */
#[Signature('assistant:eval-classification
    {--dataset= : Path of a JSONL dataset (default: tests/Evals/message-classification.jsonl)}
    {--min-accuracy=0.9 : Lowest share of correct categories that still passes (0-1)}
    {--limit= : Run only the first N cases}')]
#[Description('Run the labelled dataset through the contact message classification agent and report accuracy')]
class EvaluateMessageClassificationCommand extends Command
{
    public const string DEFAULT_DATASET = 'tests/Evals/message-classification.jsonl';

    /**
     * Execute the console command.
     */
    public function handle(AiCredentials $credentials, ContactDetailsRedactor $redactor): int
    {
        $minAccuracy = $this->option('min-accuracy');

        if (! is_numeric($minAccuracy) || (float) $minAccuracy < 0 || (float) $minAccuracy > 1) {
            $this->error('--min-accuracy must be a number between 0 and 1.');

            return self::INVALID;
        }

        $dataset = $this->option('dataset');
        $path = is_string($dataset) && $dataset !== '' ? $dataset : base_path(self::DEFAULT_DATASET);
        $cases = $this->loadCases($path);

        if ($cases === null) {
            return self::INVALID;
        }

        $limit = $this->option('limit');

        if ($limit !== null) {
            if (! is_numeric($limit) || (int) $limit < 1) {
                $this->error('--limit must be a positive integer.');

                return self::INVALID;
            }

            $cases = array_slice($cases, 0, (int) $limit);
        }

        $credentials->apply();

        if (! $credentials->isUsable()) {
            $this->error('The default AI provider is not configured (panel settings or environment key).');

            return self::INVALID;
        }

        $correct = 0;
        $tokens = 0;
        $milliseconds = 0.0;
        $leadsMarkedSpam = 0;
        $model = null;
        $failures = [];
        /** @var array<string, array{total: int, correct: int}> $perCategory */
        $perCategory = [];

        foreach ($cases as $case) {
            $expected = $case['expected'];
            $perCategory[$expected->value] ??= ['total' => 0, 'correct' => 0];
            $perCategory[$expected->value]['total']++;

            $prompt = ClassifyContactMessage::prompt(new ContactMessage([
                'message' => $case['message'],
                'fields' => $case['subject'] !== null ? ['subject' => $case['subject']] : null,
            ]), $redactor);

            $actual = null;
            $error = null;
            $startedAt = hrtime(true);

            try {
                $response = (new MessageClassificationAgent)->prompt($prompt, [], timeout: (int) config('assistant.timeout'));

                if ($response instanceof StructuredAgentResponse) {
                    $tokens += $response->usage->inputTokens + $response->usage->outputTokens;
                    $model ??= $response->meta->model;
                    $category = $response->structured['category'] ?? null;
                    $actual = is_string($category) ? ContactMessageCategory::tryFrom($category) : null;
                }
            } catch (AiException $exception) {
                // Class only: the provider message may echo the prompt.
                $error = class_basename($exception);
            }

            $milliseconds += (hrtime(true) - $startedAt) / 1_000_000;

            if ($actual === $expected) {
                $correct++;
                $perCategory[$expected->value]['correct']++;

                continue;
            }

            if ($expected === ContactMessageCategory::Lead && $actual === ContactMessageCategory::Spam) {
                $leadsMarkedSpam++;
            }

            $failures[] = [$case['id'], $expected->value, $actual !== null ? $actual->value : ($error ?? 'invalid output')];
        }

        $total = count($cases);
        $accuracy = $correct / $total;

        if ($failures !== []) {
            $this->table(['Case', 'Expected', 'Got'], $failures);
        }

        foreach ($perCategory as $category => $count) {
            $this->line(sprintf('%s: %d/%d', $category, $count['correct'], $count['total']));
        }

        $this->line(sprintf('Model: %s, tokens: %d, average latency: %d ms.', $model ?? 'unknown', $tokens, (int) round($milliseconds / $total)));
        $this->line(sprintf('Accuracy: %d/%d (%.1f%%), required %.1f%%.', $correct, $total, $accuracy * 100, (float) $minAccuracy * 100));

        if ($leadsMarkedSpam > 0) {
            $this->error(sprintf('%d lead(s) marked as spam.', $leadsMarkedSpam));

            return self::FAILURE;
        }

        if ($accuracy < (float) $minAccuracy) {
            $this->error('Accuracy is below the required minimum.');

            return self::FAILURE;
        }

        $this->info('Eval passed.');

        return self::SUCCESS;
    }

    /**
     * Read the dataset: one JSON object per line with `id`, `message`,
     * `expected` and an optional `subject`; other keys (such as `note`) are
     * ignored. Returns null after printing the first problem found.
     *
     * @return non-empty-list<array{id: string, subject: string|null, message: string, expected: ContactMessageCategory}>|null
     */
    private function loadCases(string $path): ?array
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Dataset not found: {$path}");

            return null;
        }

        $cases = [];
        $ids = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            $number = $index + 1;

            try {
                $row = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $this->error("Dataset line {$number} is not valid JSON.");

                return null;
            }

            $id = is_array($row) ? ($row['id'] ?? null) : null;
            $message = is_array($row) ? ($row['message'] ?? null) : null;
            $subject = is_array($row) ? ($row['subject'] ?? null) : null;
            $expected = is_array($row) && is_string($row['expected'] ?? null)
                ? ContactMessageCategory::tryFrom($row['expected'])
                : null;

            if (! is_string($id) || $id === '' || ! is_string($message) || $message === ''
                || $expected === null || ($subject !== null && ! is_string($subject))) {
                $this->error("Dataset line {$number} needs a string id, a message, an optional string subject and a known expected category.");

                return null;
            }

            if (isset($ids[$id])) {
                $this->error("Dataset line {$number} repeats the id {$id}.");

                return null;
            }

            $ids[$id] = true;
            $cases[] = ['id' => $id, 'subject' => $subject, 'message' => $message, 'expected' => $expected];
        }

        if ($cases === []) {
            $this->error('The dataset has no cases.');

            return null;
        }

        return $cases;
    }
}
