<?php

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config(['modules.article_api' => true, 'fortify.require_two_factor_for_admin' => true]);
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

function tokenOwner(UserRole $role = UserRole::Editor, array $attributes = []): User
{
    $user = User::factory()->create($attributes + ['two_factor_confirmed_at' => now()]);
    $user->assignRole($role->value);

    return $user;
}

it('shows the token once and lists it without the secret', function (): void {
    $user = tokenOwner();

    $this->actingAs($user)
        ->post(route('api-tokens.store'), ['name' => 'Laptop', 'days' => 30, 'publish' => false])
        ->assertRedirect(route('api-tokens.index'))
        ->assertInertiaFlash('apiToken');

    expect($user->tokens()->sole()->abilities)->toBe(['articles:write'])
        ->and(AuditLog::query()->where('action', AuditAction::ApiTokenIssued)->count())->toBe(1);

    $this->actingAs($user)->get(route('api-tokens.index'))->assertInertia(
        fn (Assert $page) => $page->component('settings/api-tokens')
            ->where('tokens.0.name', 'Laptop')
            ->where('tokens.0.canPublish', false)
            ->where('canIssue', true)
            ->missing('tokens.0.token'),
    );
});

it('refuses to issue a token', function (Closure $user): void {
    $this->actingAs($user())
        ->post(route('api-tokens.store'), ['name' => 'x', 'days' => 30, 'publish' => false])
        ->assertForbidden();

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'viewer' => [fn () => tokenOwner(UserRole::Viewer)],
    'without two-factor' => [fn () => tokenOwner(attributes: ['two_factor_confirmed_at' => null])],
]);

it('asks for the password before the screen', function (): void {
    $this->withSession(['auth.password_confirmed_at' => 0])
        ->actingAs(tokenOwner())
        ->get(route('api-tokens.index'))
        ->assertRedirect(route('password.confirm'));
});

it('revokes only the tokens of the signed-in account', function (): void {
    $user = tokenOwner();
    $own = $user->createToken('own')->accessToken;
    $other = tokenOwner()->createToken('other')->accessToken;

    $this->actingAs($user)->delete(route('api-tokens.destroy', $other->getKey()))->assertNotFound();
    $this->actingAs($user)->delete(route('api-tokens.destroy', $own->getKey()))->assertRedirect();

    expect(PersonalAccessToken::query()->pluck('name')->all())->toBe(['other'])
        ->and(AuditLog::query()->where('action', AuditAction::ApiTokenRevoked)->count())->toBe(1);
});

it('has no screen while the module is off', function (): void {
    config(['modules.article_api' => false]);

    $this->actingAs(tokenOwner())->get(route('api-tokens.index'))->assertNotFound();
});
