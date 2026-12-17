<?php

use App\Models\SocialIdentity;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('a provider identity belongs to one account only', function () {
    SocialIdentity::factory()->create(['provider' => 'github', 'provider_user_id' => '4711']);

    expect(fn () => SocialIdentity::factory()->create(['provider' => 'github', 'provider_user_id' => '4711']))
        ->toThrow(QueryException::class);
});

test('an account links each provider once', function () {
    $user = User::factory()->create();
    SocialIdentity::factory()->for($user)->create(['provider' => 'google']);

    // A savepoint keeps PostgreSQL from aborting the test transaction on the violation.
    expect(fn () => DB::transaction(fn () => SocialIdentity::factory()->for($user)->create(['provider' => 'google', 'provider_user_id' => 'other'])))
        ->toThrow(QueryException::class);

    SocialIdentity::factory()->for($user)->create(['provider' => 'github']);

    expect($user->socialIdentities()->pluck('provider')->sort()->values()->all())->toBe(['github', 'google']);
});

test('deleting an account deletes its identities and nothing else', function () {
    $user = User::factory()->create();
    SocialIdentity::factory()->for($user)->create();
    $other = SocialIdentity::factory()->create();

    $user->delete();

    expect(SocialIdentity::query()->pluck('id')->all())->toBe([$other->id]);
});

test('a social identity keeps no access token', function () {
    expect(Schema::getColumnListing('social_identities'))
        ->toEqualCanonicalizing(['id', 'user_id', 'provider', 'provider_user_id', 'email', 'created_at', 'updated_at']);
});
