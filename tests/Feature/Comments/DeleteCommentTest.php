<?php

use App\Actions\Users\DeleteUser;
use App\Models\Comment;
use App\Models\User;

beforeEach(function () {
    config(['modules.comments' => true, 'fortify.require_two_factor_for_admin' => false]);
});

test('only the author or a moderator can delete', function () {
    $comment = Comment::factory()->create();

    $this->actingAs(User::factory()->create())->delete(route('comments.destroy', $comment))->assertForbidden();
    $this->actingAs(User::factory()->viewer()->create())->delete(route('comments.destroy', $comment))->assertForbidden();
    expect(Comment::query()->whereKey($comment->id)->exists())->toBeTrue();

    $this->actingAs($comment->author)->delete(route('comments.destroy', $comment))->assertRedirect();
    expect(Comment::query()->whereKey($comment->id)->exists())->toBeFalse();
});

test('deleting a replied comment leaves an empty placeholder until the last reply goes', function () {
    $root = Comment::factory()->create();
    $reply = Comment::factory()->replyTo($root)->create();

    $this->actingAs($root->author)->delete(route('comments.destroy', $root));

    $placeholder = Comment::query()->findOrFail($root->id);
    expect($placeholder->body)->toBeNull()
        ->and($placeholder->user_id)->toBeNull()
        ->and($placeholder->deleted_at)->not->toBeNull()
        ->and(Comment::query()->whereKey($reply->id)->exists())->toBeTrue();

    $this->actingAs($reply->author)->delete(route('comments.destroy', $reply));

    expect(Comment::query()->count())->toBe(0);
});

test('both account deletion paths erase the comments', function (Closure $deleteAccount) {
    $author = User::factory()->create();
    $root = Comment::factory()->for($author, 'author')->create();
    $own = Comment::factory()->for($author, 'author')->create();
    $reply = Comment::factory()->replyTo($root)->create();

    $deleteAccount($author);

    expect(Comment::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(Comment::query()->findOrFail($root->id)->body)->toBeNull()
        ->and(Comment::query()->whereKey($reply->id)->exists())->toBeTrue();
})->with([
    'self deletion' => [fn (User $author) => test()->actingAs($author)->delete(route('profile.destroy'), ['password' => 'password'])],
    'panel deletion' => [fn (User $author) => app(DeleteUser::class)->handle(User::factory()->admin()->create(), $author)],
]);
