<?php

use App\Models\Comment;
use App\Models\User;

beforeEach(function () {
    config(['modules.comments' => true]);
});

test('roles grant exactly the comment permissions of the design', function () {
    $comment = Comment::factory()->create();
    $viewer = User::factory()->viewer()->create();

    expect(User::factory()->editor()->create()->can('moderate', $comment))->toBeTrue()
        ->and($viewer->can('viewAny', Comment::class))->toBeTrue()
        ->and($viewer->can('moderate', $comment))->toBeFalse()
        ->and($viewer->can('delete', $comment))->toBeFalse()
        ->and(User::factory()->create()->can('delete', $comment))->toBeFalse()
        ->and($comment->author->can('delete', $comment))->toBeTrue();
});

test('a disabled module denies every ability', function () {
    $comment = Comment::factory()->create();
    $admin = User::factory()->admin()->create();

    config(['modules.comments' => false]);

    expect($admin->can('viewAny', Comment::class))->toBeFalse()
        ->and($admin->can('moderate', $comment))->toBeFalse()
        ->and($comment->author->can('delete', $comment))->toBeFalse();
});
