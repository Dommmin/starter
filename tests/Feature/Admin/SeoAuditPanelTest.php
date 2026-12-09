<?php

use App\Jobs\RunSeoAudit;
use App\Models\User;
use App\Services\Seo\SeoAuditStore;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

test('an editor queues an audit and sees it running', function () {
    Queue::fake();
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.quality.audit'))
        ->assertRedirect(route('admin.quality.index'));

    Queue::assertPushed(RunSeoAudit::class);
    $this->actingAs($editor)->get(route('admin.quality.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('audit.status', 'running')
            ->where('canRunAudit', true)
        );
});

test('a viewer reads the report but cannot start an audit', function () {
    Queue::fake();
    $viewer = User::factory()->viewer()->create();

    $this->actingAs($viewer)->post(route('admin.quality.audit'))->assertForbidden();

    Queue::assertNothingPushed();
    $this->actingAs($viewer)->get(route('admin.quality.index'))
        ->assertInertia(fn (Assert $page) => $page->where('audit', null)->where('canRunAudit', false));
});

test('the job crawls only the application address and keeps errors first', function () {
    config(['app.url' => 'https://site.test']);
    Http::fake(['*' => Http::response('', 404)]);

    app()->call([new RunSeoAudit, 'handle']);

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://site.test/'));
    Http::assertNotSent(fn ($request) => ! str_starts_with($request->url(), 'https://site.test'));
    $report = app(SeoAuditStore::class)->latest();
    expect($report->status->value)->toBe('finished')
        ->and($report->total)->toBeGreaterThan(0)
        ->and($report->issues[0]->severity)->toBe('error');
});

test('a failed or lost run is reported as failed', function () {
    (new RunSeoAudit)->failed();
    expect(app(SeoAuditStore::class)->latest()->status->value)->toBe('failed');

    app(SeoAuditStore::class)->markRunning();
    $this->travel(11)->minutes();
    expect(app(SeoAuditStore::class)->latest()->status->value)->toBe('failed');
});
