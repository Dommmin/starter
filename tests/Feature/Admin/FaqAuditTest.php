<?php

use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\User;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A valid store payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function faqAuditPayload(array $overrides = []): array
{
    return [
        'question' => 'Ile trwa dostawa?',
        'answer' => 'Dwa dni.',
        'published' => true,
        ...$overrides,
    ];
}

test('faq create audits faq.created with the question and a redacted answer', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.faqs.store'), faqAuditPayload())
        ->assertSessionHasNoErrors();

    $faq = Faq::query()->sole();

    $this->assertDatabaseHas('audit_logs', ['action' => 'faq.created', 'subject_id' => $faq->id]);

    $entry = AuditLog::query()->where('action', 'faq.created')->sole();

    expect($entry->actor_id)->toBe($editor->id)
        ->and($entry->subject_type)->toBe($faq->getMorphClass())
        ->and($entry->changes['question']['new'])->toBe('Ile trwa dostawa?')
        ->and($entry->changes['published']['new'])->toBeTrue()
        ->and($entry->changes['answer'])->toBe(['redacted' => true])
        ->and(json_encode($entry->changes))->not->toContain('Dwa dni.');
});

test('faq update audits only changed fields', function () {
    $admin = User::factory()->admin()->create();
    $faq = Faq::factory()->create([
        'question' => 'Stare pytanie?',
        'answer' => 'Dwa dni.',
        'published' => false,
    ]);

    $this->actingAs($admin)->put(route('admin.faqs.update', $faq), [
        'question' => 'Ile trwa dostawa?',
        'answer' => 'Dwa dni.',
        'published' => false,
        'updated_at' => $faq->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $entry = AuditLog::query()->where('action', 'faq.updated')->sole();

    expect($entry->actor_id)->toBe($admin->id)
        ->and($entry->subject_id)->toBe($faq->id)
        ->and(array_keys($entry->changes))->toBe(['question'])
        ->and($entry->changes['question'])->toEqual(['old' => 'Stare pytanie?', 'new' => 'Ile trwa dostawa?']);
});

test('a changed faq answer is audited as redacted without its content', function () {
    $admin = User::factory()->admin()->create();
    $faq = Faq::factory()->create([
        'question' => 'Ile trwa dostawa?',
        'answer' => 'Dwa dni.',
        'published' => true,
    ]);

    $this->actingAs($admin)->put(route('admin.faqs.update', $faq), [
        'question' => 'Ile trwa dostawa?',
        'answer' => 'Secret new answer',
        'published' => true,
        'updated_at' => $faq->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $entry = AuditLog::query()->where('action', 'faq.updated')->sole();

    expect(array_keys($entry->changes))->toBe(['answer'])
        ->and($entry->changes['answer'])->toBe(['redacted' => true])
        ->and(json_encode($entry->changes))->not->toContain('Secret new answer');
});

test('faq destroy audits faq.deleted', function () {
    $admin = User::factory()->admin()->create();
    $faq = Faq::factory()->create(['question' => 'Ile trwa dostawa?']);

    $this->actingAs($admin)->delete(route('admin.faqs.destroy', $faq))
        ->assertRedirect(route('admin.faqs.index'));

    $entry = AuditLog::query()->where('action', 'faq.deleted')->sole();

    expect($entry->actor_id)->toBe($admin->id)
        ->and($entry->subject_id)->toBe($faq->id)
        ->and($entry->changes['question'])->toEqual(['old' => 'Ile trwa dostawa?', 'new' => null]);
});

test('failed optimistic lock writes no audit entry', function () {
    $admin = User::factory()->admin()->create();
    $faq = Faq::factory()->create(['question' => 'Stare pytanie?']);

    $this->actingAs($admin)
        ->from(route('admin.faqs.edit', $faq))
        ->put(route('admin.faqs.update', $faq), faqAuditPayload([
            'updated_at' => $faq->updated_at?->subMinute()->toIso8601String(),
        ]))
        ->assertSessionHasErrors('conflict');

    expect(AuditLog::query()->count())->toBe(0);
});
