<?php

use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A valid store/update payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function projectPayload(array $overrides = []): array
{
    return [
        'name' => 'Example name',
        'problem' => 'Example problem',
        'solution' => 'Example solution',
        'outcome' => 'Example outcome',
        'cover_media_id' => MediaAsset::factory()->withVariants()->create()->id,
        'slug' => 'example-record',
        'published' => true,
        'service_ids' => [Service::factory()->create()->id],
        ...$overrides,
    ];
}

test('guests are redirected to the login page', function () {
    $this->get(route('admin.projects.index'))->assertRedirect(route('login'));
});

test('the list exposes the typed list payload with defaults', function () {
    $editor = User::factory()->editor()->create();
    $project = Project::factory()->create();

    $this->actingAs($editor)->get(route('admin.projects.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/projects/index', false)
            ->has('items', 1)
            ->where('items.0.id', $project->id)
            ->where('pagination', ['page' => 1, 'totalPages' => 1, 'total' => 1, 'perPage' => 15])
            ->where('filters', [
                'search' => '',
                'sort' => 'created_at',
                'direction' => 'desc',
            ])
            ->where('can', ['create' => true, 'update' => true, 'delete' => false])
        );
});

test('sorting accepts only allowlisted columns', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.projects.index', ['sort' => 'created_at', 'direction' => 'asc']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/projects/index', false)
            ->where('filters.sort', 'created_at')
            ->where('filters.direction', 'asc')
        );

    $this->actingAs($admin)
        ->from(route('admin.projects.index'))
        ->get(route('admin.projects.index', ['sort' => 'not_a_column', 'direction' => 'sideways']))
        ->assertRedirect(route('admin.projects.index'))
        ->assertSessionHasErrors(['sort', 'direction']);
});

test('the create screen receives a blank form', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->get(route('admin.projects.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/projects/create', false)
            ->where('project.id', null)
            ->where('project.updatedAt', null)
            ->where('can.create', true)
        );
});

test('an editor creates a project', function () {
    $editor = User::factory()->editor()->create();

    $response = $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload());

    $project = Project::query()->sole();
    $response->assertRedirect(route('admin.projects.edit', $project))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.projects.created')]);

    expect($project?->name)->toBe('Example name')
        ->and($project?->problem)->toBe('Example problem')
        ->and($project?->solution)->toBe('Example solution')
        ->and($project?->outcome)->toBe('Example outcome')
        ->and($project?->cover_media_id)->toBeInt()
        ->and($project?->slug)->toBe('example-record')
        ->and($project?->published)->toBeTrue();
});

test('blank optional number and date inputs are stored as null', function () {
    // The request normalises blank inputs itself, independent of the global middleware.
    $this->withoutMiddleware(ConvertEmptyStringsToNull::class);
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['cover_media_id' => '']))
        ->assertSessionHasNoErrors();

    $project = Project::query()->sole();
    expect($project->cover_media_id)->toBeNull();
});

test('store validates required fields and creates nothing', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), [])
        ->assertSessionHasErrors(['name', 'slug', 'published'])
        ->assertSessionDoesntHaveErrors(['problem', 'solution', 'outcome']);

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['name' => str_repeat('a', 256)]))
        ->assertSessionHasErrors(['name']);

    expect(Project::query()->count())->toBe(0);
});

test('invalid references and documents are rejected without changing the record', function (string $field, Closure $value) {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();
    $original = $project->fresh()?->toArray();

    $this->actingAs($admin)
        ->from(route('admin.projects.edit', $project))
        ->put(route('admin.projects.update', $project), projectPayload([
            $field => $value(),
            'updated_at' => $project->updated_at?->toIso8601String(),
        ]))
        ->assertSessionHasErrors([$field]);

    $this->actingAs($admin)->post(route('admin.projects.store'), projectPayload([$field => $value()]))
        ->assertSessionHasErrors([$field]);

    expect($project->fresh()?->toArray())->toBe($original)
        ->and(Project::query()->count())->toBe(1);
})->with([
    'cover not a clean image' => ['cover_media_id', fn () => MediaAsset::factory()->create()->id],
]);

test('the services are synced on create, replaced on update and unlinked with their record', function () {
    $editor = User::factory()->editor()->create();
    [$first, $second] = Service::factory()->count(2)->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['service_ids' => [$first->id]]))
        ->assertSessionHasNoErrors();
    $project = Project::query()->sole();
    expect($project->services()->pluck('services.id')->all())->toBe([$first->id]);

    $this->actingAs($editor)->get(route('admin.projects.edit', $project))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('project.serviceIds', [$first->id])
            ->has('servicesOptions', Service::query()->count())
        );

    $this->actingAs($editor)->put(route('admin.projects.update', $project), projectPayload([
        'service_ids' => [$second->id],
        'updated_at' => $project->updated_at?->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($project->services()->pluck('services.id')->all())->toBe([$second->id]);

    $second->delete();

    expect(DB::table('project_service')->count())->toBe(0)
        ->and(Project::query()->whereKey($project->id)->exists())->toBeTrue();
});

test('unknown or repeated services ids are rejected without linking anything', function () {
    $editor = User::factory()->editor()->create();
    $related = Service::factory()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['service_ids' => [$related->id + 1000]]))
        ->assertSessionHasErrors(['service_ids.0']);
    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['service_ids' => [$related->id, $related->id]]))
        ->assertSessionHasErrors(['service_ids.0']);

    expect(Project::query()->count())->toBe(0)
        ->and(DB::table('project_service')->count())->toBe(0);
});
test('the edit screen exposes the stored values and the version for locking', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->actingAs($admin)->get(route('admin.projects.edit', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/projects/edit', false)
            ->where('project.id', $project->id)
            ->where('project.updatedAt', $project->updated_at?->toIso8601String())
            ->where('can.delete', true)
        );
});

test('an update with the current version saves the values', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->travel(5)->minutes();

    $this->actingAs($admin)->put(route('admin.projects.update', $project), projectPayload([
        'updated_at' => $project->updated_at?->toIso8601String(),
    ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.projects.edit', $project))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.projects.updated')]);

    $original = $project;
    $project = $project->fresh();
    expect($project?->updated_at?->greaterThan($original->updated_at))->toBeTrue();

    expect($project?->name)->toBe('Example name')
        ->and($project?->problem)->toBe('Example problem')
        ->and($project?->solution)->toBe('Example solution')
        ->and($project?->outcome)->toBe('Example outcome')
        ->and($project?->cover_media_id)->toBeInt()
        ->and($project?->slug)->toBe('example-record')
        ->and($project?->published)->toBeTrue();
});

test('a stale version is rejected with a conflict error and nothing changes', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();
    $original = $project->fresh()?->toArray();

    $this->actingAs($admin)
        ->from(route('admin.projects.edit', $project))
        ->put(route('admin.projects.update', $project), projectPayload([
            'updated_at' => $project->updated_at?->subMinute()->toIso8601String(),
        ]))
        ->assertRedirect(route('admin.projects.edit', $project))
        ->assertSessionHasErrors(['conflict' => __('admin.projects.conflict')]);

    expect($project->fresh()?->toArray())->toBe($original);
});

test('users without a panel role can neither open nor mutate projects', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $original = $project->fresh()?->toArray();

    $this->actingAs($user)->get(route('admin.projects.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.projects.create'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.projects.edit', $project))->assertForbidden();
    $this->actingAs($user)->post(route('admin.projects.store'), projectPayload())->assertForbidden();
    $this->actingAs($user)->put(route('admin.projects.update', $project), projectPayload([
        'updated_at' => $project->updated_at?->toIso8601String(),
    ]))->assertForbidden();
    $this->actingAs($user)->delete(route('admin.projects.destroy', $project))->assertForbidden();
    expect(Project::query()->count())->toBe(1)
        ->and($project->fresh()?->toArray())->toBe($original);
});

test('an editor cannot delete a project', function () {
    $editor = User::factory()->editor()->create();
    $project = Project::factory()->create();

    $this->actingAs($editor)->delete(route('admin.projects.destroy', $project))->assertForbidden();

    expect(Project::query()->whereKey($project->id)->exists())->toBeTrue();
});

test('an admin deletes a project', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->actingAs($admin)->delete(route('admin.projects.destroy', $project))
        ->assertRedirect(route('admin.projects.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.projects.deleted')]);

    expect(Project::query()->count())->toBe(0);
});

test('an admin deletes the selected projects and keeps the others', function () {
    $admin = User::factory()->admin()->create();
    [$first, $second, $kept] = Project::factory()->count(3)->create();

    $this->actingAs($admin)
        ->from(route('admin.projects.index'))
        ->delete(route('admin.projects.destroy-many'), ['ids' => [$first->id, $second->id, $second->id + 1000]])
        ->assertRedirect(route('admin.projects.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.projects.deletedMany', ['count' => 2])]);

    expect(Project::query()->pluck('id')->all())->toBe([$kept->id]);
});

test('a bulk delete including a project the user may not delete removes nothing', function () {
    $editor = User::factory()->editor()->create();
    $projectList = Project::factory()->count(2)->create();

    $this->actingAs($editor)
        ->delete(route('admin.projects.destroy-many'), ['ids' => $projectList->modelKeys()])
        ->assertForbidden();

    expect(Project::query()->count())->toBe(2);
});

test('a bulk delete needs a bounded list of distinct ids', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->delete(route('admin.projects.destroy-many'), [])->assertSessionHasErrors(['ids']);
    $this->actingAs($admin)->delete(route('admin.projects.destroy-many'), ['ids' => [1, 1]])->assertSessionHasErrors(['ids.0']);
    $this->actingAs($admin)->delete(route('admin.projects.destroy-many'), ['ids' => range(1, 101)])->assertSessionHasErrors(['ids']);
});

test('a blank slug is derived from the name and a malformed or taken slug is rejected', function () {
    $editor = User::factory()->editor()->create();
    Project::factory()->create(['slug' => 'taken-slug']);

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['name' => 'Spring Sale 2026', 'slug' => '']))
        ->assertSessionHasNoErrors();
    expect(Project::query()->where('slug', 'spring-sale-2026')->exists())->toBeTrue();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['slug' => 'Not A Slug']))
        ->assertSessionHasErrors(['slug']);
    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload(['slug' => 'taken-slug']))
        ->assertSessionHasErrors(['slug']);
});

/**
 * A minimal rich text document with one paragraph.
 *
 * @return array<string, mixed>
 */
function projectBody(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

test('an editor creates a project with a body and without the story fields', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload([
        'problem' => null, 'solution' => null, 'outcome' => null, 'body' => projectBody('Hello'),
    ]))->assertSessionHasNoErrors();

    $project = Project::query()->sole();
    expect($project->problem)->toBeNull()
        ->and($project->solution)->toBeNull()
        ->and($project->outcome)->toBeNull()
        ->and($project->body['content'][0]['content'][0]['text'] ?? null)->toBe('Hello');
});

test('a body outside the closed schema is rejected and nothing is stored', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload([
        'body' => ['type' => 'doc', 'content' => [['type' => 'script']]],
    ]))->assertSessionHasErrors(['body']);

    expect(Project::query()->count())->toBe(0);
});

test('an update that does not send the body keeps the stored one', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create(['body' => projectBody('Keep me')]);

    $this->actingAs($admin)->put(route('admin.projects.update', $project), projectPayload([
        'updated_at' => $project->updated_at?->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($project->fresh()?->body['content'][0]['content'][0]['text'] ?? null)->toBe('Keep me');
});

test('the edit screen exposes the body of the project and of its translations', function () {
    $editor = User::factory()->editor()->create();
    $project = Project::factory()->create(['body' => projectBody('English')]);
    ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', 'body' => projectBody('Polski')]);

    $this->actingAs($editor)->get(route('admin.projects.edit', $project))->assertInertia(fn ($page) => $page
        ->where('project.body.content.0.content.0.text', 'English')
        ->where('project.translations.0.body.content.0.content.0.text', 'Polski'));
});

test('a translation with only a body is not dropped silently: its name is required', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->actingAs($admin)->put(route('admin.projects.update', $project), projectPayload([
        'updated_at' => $project->updated_at?->toIso8601String(),
        'translations' => ['pl' => ['name' => '', 'slug' => '', 'body' => projectBody('Tylko treść')]],
    ]))->assertSessionHasErrors(['translations.pl.name']);
});
