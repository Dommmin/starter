<?php

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Admin\Audit\AuditChangeData;
use App\Enums\AuditAction;
use App\Models\ArticleTranslation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

test('a recorded change exposes the old and the new value', function () {
    $change = AuditChangeData::fromChange('en.title', RecordAuditEvent::change('Stara', 'Nowa'));

    expect($change->field)->toBe('en.title')
        ->and($change->old)->toBe('Stara')
        ->and($change->new)->toBe('Nowa')
        ->and($change->redacted)->toBeFalse();
});

test('scalar values become strings and booleans stay recognisable', function () {
    $number = AuditChangeData::fromChange('position', RecordAuditEvent::change(3, 12));
    $flag = AuditChangeData::fromChange('comments_enabled', RecordAuditEvent::change(false, true));

    expect($number->old)->toBe('3')
        ->and($number->new)->toBe('12')
        ->and($flag->old)->toBe('false')
        ->and($flag->new)->toBe('true')
        ->and($flag->redacted)->toBeFalse();
});

test('an empty value stays empty', function () {
    $change = AuditChangeData::fromChange('en.title', RecordAuditEvent::change(null, 'Nowa'));

    expect($change->old)->toBeNull()
        ->and($change->new)->toBe('Nowa');
});

test('a redacted field exposes no values', function () {
    $change = AuditChangeData::fromChange('en.body', RecordAuditEvent::redacted());

    expect($change->old)->toBeNull()
        ->and($change->new)->toBeNull()
        ->and($change->redacted)->toBeTrue();
});

test('array values and unknown shapes are treated as redacted', function (mixed $recorded) {
    $change = AuditChangeData::fromChange('tags', $recorded);

    expect($change->old)->toBeNull()
        ->and($change->new)->toBeNull()
        ->and($change->redacted)->toBeTrue();
})->with([
    'array value' => [RecordAuditEvent::change(['a', 'b'], ['c'])],
    'unknown shape' => [['value' => 'Secret body text']],
    'not an array' => ['Secret body text'],
]);

test('a long value is cut at a word boundary', function () {
    $long = implode(' ', array_fill(0, 40, 'slowo'));
    $change = AuditChangeData::fromChange('en.title', RecordAuditEvent::change(null, $long));
    $cut = rtrim((string) $change->new, '…');

    expect(mb_strlen((string) $change->new))->toBeLessThanOrEqual(121)
        ->and($change->new)->toEndWith('…')
        ->and(str_starts_with($long, $cut))->toBeTrue()
        ->and(mb_substr($long, mb_strlen($cut), 1))->toBe(' ');
});

test('a value of at most 120 characters stays whole', function () {
    $exact = str_repeat('a', 120);

    expect(AuditChangeData::fromChange('en.title', RecordAuditEvent::change(null, $exact))->new)->toBe($exact);
});

test('the history props carry old and new values but never redacted content', function () {
    $admin = User::factory()->admin()->create();
    $article = ArticleTranslation::factory()->create()->article;
    app(RecordAuditEvent::class)->handle(AuditAction::ArticleUpdated, $article, $admin, [
        'en.title' => RecordAuditEvent::change('Stara', 'Nowa'),
        'en.body' => RecordAuditEvent::redacted(),
        'en.sections' => RecordAuditEvent::change(['blocks' => ['Secret body text']], null),
    ]);

    $response = $this->actingAs($admin)->get(route('admin.articles.edit', $article))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page->has('recordHistory.entries.0.changes', 3));

    // The database may normalise the key order of the stored JSON, so the
    // changes are looked up by field instead of by position.
    $props = json_decode(json_encode($response->viewData('page')['props']), true);
    $entry = $props['recordHistory']['entries'][0];
    $changes = collect($entry['changes'])->keyBy('field');

    expect($entry['changedFields'])->toEqualCanonicalizing(['en.title', 'en.body', 'en.sections'])
        ->and($changes->keys()->all())->toEqualCanonicalizing(['en.title', 'en.body', 'en.sections'])
        ->and($changes['en.title'])->toEqual(['field' => 'en.title', 'old' => 'Stara', 'new' => 'Nowa', 'redacted' => false])
        ->and($changes['en.body'])->toEqual(['field' => 'en.body', 'old' => null, 'new' => null, 'redacted' => true])
        ->and($changes['en.sections'])->toEqual(['field' => 'en.sections', 'old' => null, 'new' => null, 'redacted' => true])
        ->and(json_encode($props))->not->toContain('Secret body text');
});
