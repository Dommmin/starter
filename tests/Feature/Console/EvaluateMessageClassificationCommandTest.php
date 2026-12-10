<?php

use App\Ai\Agents\MessageClassificationAgent;
use App\Console\Commands\EvaluateMessageClassificationCommand;
use App\Enums\ContactMessageCategory;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;

beforeEach(function () {
    config([
        // The eval sends synthetic data only: it must not need the feature switch.
        'assistant.enabled' => false,
        'assistant.features.message_classification' => false,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
});

function evalClassificationResponse(string $category): StructuredTextResponse
{
    return new StructuredTextResponse(
        ['category' => $category],
        json_encode(['category' => $category], JSON_THROW_ON_ERROR),
        new TextUsage(80, 5),
        new Meta('anthropic', 'claude-haiku-5-5'),
    );
}

/**
 * @param  list<array<string, mixed>|string>  $rows
 */
function evalDataset(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'eval');
    file_put_contents($path, implode("\n", array_map(
        fn (array|string $row): string => is_string($row) ? $row : json_encode($row, JSON_THROW_ON_ERROR),
        $rows,
    )));

    return $path;
}

test('a fully correct run passes and reports accuracy, tokens and the model without storing anything', function () {
    MessageClassificationAgent::fake([evalClassificationResponse('lead'), evalClassificationResponse('spam')])->preventStrayPrompts();
    $dataset = evalDataset([
        ['id' => 'a', 'subject' => 'Order', 'message' => 'Quote please, call +48 600 700 800 or mail boss@company.test.', 'expected' => 'lead'],
        ['id' => 'b', 'message' => 'Cheap SEO links', 'expected' => 'spam', 'note' => 'ignored'],
    ]);

    $this->artisan('assistant:eval-classification', ['--dataset' => $dataset])
        ->expectsOutput('lead: 1/1')
        ->expectsOutput('spam: 1/1')
        ->expectsOutputToContain('Model: claude-haiku-5-5, tokens: 170,')
        ->expectsOutput('Accuracy: 2/2 (100.0%), required 90.0%.')
        ->expectsOutput('Eval passed.')
        ->assertSuccessful();

    // Same prompt as production: subject and body, contact details redacted.
    MessageClassificationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "Subject: Order\n\nMessage:\nQuote please, call [phone] or mail [email].");
    MessageClassificationAgent::assertPromptedTimes(2);

    expect(ContactMessage::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0)
        ->and(Cache::get('assistant:tokens:'.now()->format('Y-m')))->toBeNull();
});

test('accuracy below the minimum fails and lists the wrong cases', function () {
    MessageClassificationAgent::fake([evalClassificationResponse('question'), evalClassificationResponse('other')]);
    $dataset = evalDataset([
        ['id' => 'right', 'message' => 'Open on Sundays?', 'expected' => 'question'],
        ['id' => 'wrong', 'message' => 'Do you deliver?', 'expected' => 'question'],
    ]);

    $this->artisan('assistant:eval-classification', ['--dataset' => $dataset])
        ->expectsTable(['Case', 'Expected', 'Got'], [['wrong', 'question', 'other']])
        ->expectsOutput('Accuracy: 1/2 (50.0%), required 90.0%.')
        ->expectsOutput('Accuracy is below the required minimum.')
        ->assertFailed();
});

test('a lower minimum lets the same run pass', function () {
    MessageClassificationAgent::fake([evalClassificationResponse('question'), evalClassificationResponse('other')]);
    $dataset = evalDataset([
        ['id' => 'right', 'message' => 'Open on Sundays?', 'expected' => 'question'],
        ['id' => 'wrong', 'message' => 'Do you deliver?', 'expected' => 'question'],
    ]);

    $this->artisan('assistant:eval-classification', ['--dataset' => $dataset, '--min-accuracy' => '0.5'])
        ->assertSuccessful();
});

test('a lead marked as spam fails even when accuracy is high enough', function () {
    MessageClassificationAgent::fake([evalClassificationResponse('spam'), evalClassificationResponse('question')]);
    $dataset = evalDataset([
        ['id' => 'lost-lead', 'message' => 'Please send a quote.', 'expected' => 'lead'],
        ['id' => 'fine', 'message' => 'Open on Sundays?', 'expected' => 'question'],
    ]);

    $this->artisan('assistant:eval-classification', ['--dataset' => $dataset, '--min-accuracy' => '0.5'])
        ->expectsOutput('1 lead(s) marked as spam.')
        ->assertFailed();
});

test('a provider failure and an unknown category count as wrong without the provider message', function () {
    // The throwing response goes last: the fake only moves on after a call succeeds.
    MessageClassificationAgent::fake([
        evalClassificationResponse('urgent'),
        fn () => throw new ProviderOverloadedException('Overloaded: secret prompt echo'),
    ]);
    $dataset = evalDataset([
        ['id' => 'odd', 'message' => 'Do you deliver?', 'expected' => 'question'],
        ['id' => 'down', 'message' => 'Open on Sundays?', 'expected' => 'question'],
    ]);

    $this->artisan('assistant:eval-classification', ['--dataset' => $dataset])
        ->expectsTable(['Case', 'Expected', 'Got'], [
            ['odd', 'question', 'invalid output'],
            ['down', 'question', 'ProviderOverloadedException'],
        ])
        ->doesntExpectOutputToContain('secret prompt echo')
        ->assertFailed();
});

test('limit runs only the first cases', function () {
    MessageClassificationAgent::fake([evalClassificationResponse('lead')])->preventStrayPrompts();
    $dataset = evalDataset([
        ['id' => 'a', 'message' => 'Quote please.', 'expected' => 'lead'],
        ['id' => 'b', 'message' => 'Cheap SEO links', 'expected' => 'spam'],
    ]);

    $this->artisan('assistant:eval-classification', ['--dataset' => $dataset, '--limit' => '1'])
        ->expectsOutput('Accuracy: 1/1 (100.0%), required 90.0%.')
        ->assertSuccessful();
});

test('nothing is prompted without a provider key or with invalid input', function (array $config, array $options, array $rows) {
    MessageClassificationAgent::fake();
    config($config);
    $valid = [['id' => 'a', 'message' => 'Quote please.', 'expected' => 'lead']];

    $this->artisan('assistant:eval-classification', ['--dataset' => evalDataset($rows ?: $valid)] + $options)
        ->assertExitCode(EvaluateMessageClassificationCommand::INVALID);

    MessageClassificationAgent::assertNeverPrompted();
})->with([
    'no API key' => [['ai.providers.anthropic.key' => null], [], []],
    'minimum above 1' => [[], ['--min-accuracy' => '1.5'], []],
    'minimum not a number' => [[], ['--min-accuracy' => 'high'], []],
    'limit of zero' => [[], ['--limit' => '0'], []],
    'broken JSON' => [[], [], ['{"id":']],
    'unknown category' => [[], [], [['id' => 'a', 'message' => 'Hello', 'expected' => 'urgent']]],
    'missing message' => [[], [], [['id' => 'a', 'expected' => 'lead']]],
    'repeated id' => [[], [], [
        ['id' => 'a', 'message' => 'Hello', 'expected' => 'lead'],
        ['id' => 'a', 'message' => 'Hello again', 'expected' => 'lead'],
    ]],
]);

test('a missing dataset file is refused', function () {
    MessageClassificationAgent::fake();

    $this->artisan('assistant:eval-classification', ['--dataset' => sys_get_temp_dir().'/missing-eval.jsonl'])
        ->assertExitCode(EvaluateMessageClassificationCommand::INVALID);

    MessageClassificationAgent::assertNeverPrompted();
});

test('the shipped dataset is valid, covers every category and holds no real contact details', function () {
    $lines = array_filter(file(base_path(EvaluateMessageClassificationCommand::DEFAULT_DATASET), FILE_IGNORE_NEW_LINES));
    $rows = array_map(fn (string $line): array => json_decode($line, true, 8, JSON_THROW_ON_ERROR), $lines);

    $perCategory = array_count_values(array_column($rows, 'expected'));

    expect(array_column($rows, 'id'))->toHaveCount(count(array_unique(array_column($rows, 'id'))))
        ->and(array_keys($perCategory))->toEqualCanonicalizing(ContactMessageCategory::values())
        ->and(min($perCategory))->toBeGreaterThanOrEqual(8);

    foreach ($rows as $row) {
        expect($row['message'])->toBeString()->not->toBe('');
        preg_match_all('/@([\p{L}\p{N}.\-]+)/u', ($row['subject'] ?? '').' '.$row['message'], $domains);

        foreach ($domains[1] as $domain) {
            // The match may include the full stop that ends the sentence.
            expect(rtrim($domain, '.-'))->toEndWith('.test');
        }
    }
});
