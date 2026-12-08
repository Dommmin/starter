<?php

use App\Actions\Content\DuplicateArticle;
use App\Enums\CommentStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\CommentAwaitingModeration;
use App\Notifications\CommentReplied;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['modules.comments' => true, 'fortify.require_two_factor_for_admin' => false]);
    Notification::fake();

    $this->article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($this->article)->create(['locale' => 'en', 'slug' => 'hello', 'title' => 'Hello']);
    $this->root = Comment::factory()->for($this->article)->create();
    $this->waiting = Comment::factory()->replyTo($this->root)->pending()->create(['body' => 'Waiting words']);
});

test('the list shows pending comments by default and filters by status', function () {
    $this->actingAs(User::factory()->editor()->create())->get(route('admin.comments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/comments/index')
            ->has('items', 1)
            ->where('items.0.body', 'Waiting words')
            ->where('items.0.articleTitle', 'Hello')
            ->where('can.moderate', true));

    $this->get(route('admin.comments.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->has('items', 2));
});

test('a viewer lists but cannot moderate and a reader has no panel', function () {
    $this->actingAs(User::factory()->viewer()->create());
    $this->get(route('admin.comments.index'))->assertOk();
    $this->patch(route('admin.comments.approve', $this->waiting))->assertForbidden();
    $this->patch(route('admin.comments.hide', $this->waiting))->assertForbidden();
    $this->delete(route('admin.comments.destroy', $this->waiting))->assertForbidden();

    $this->actingAs($this->waiting->author)->get(route('admin.comments.index'))->assertForbidden();
    $this->patch(route('admin.comments.approve', $this->waiting))->assertForbidden();

    expect($this->waiting->fresh()->status)->toBe(CommentStatus::Pending);
    Notification::assertNothingSent();
});

test('approving publishes, notifies and records an audit entry without the text', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->patch(route('admin.comments.approve', $this->waiting))->assertRedirect();
    $this->patch(route('admin.comments.approve', $this->waiting))->assertRedirect();

    expect($this->waiting->fresh()->status)->toBe(CommentStatus::Approved)
        ->and(AuditLog::query()->where('action', 'comment.approved')->count())->toBe(1)
        ->and(AuditLog::query()->get()->toJson())->not->toContain('Waiting words');
    Notification::assertSentToTimes($this->root->author, CommentReplied::class, 1);
});

test('hiding then restoring sends no second mail', function () {
    $this->root->update(['status' => CommentStatus::Approved]);
    $reply = Comment::factory()->replyTo($this->root)->create();
    $this->actingAs(User::factory()->editor()->create());

    $this->patch(route('admin.comments.hide', $reply));
    expect($reply->fresh()->status)->toBe(CommentStatus::Hidden);
    $this->patch(route('admin.comments.approve', $reply));

    expect($reply->fresh()->status)->toBe(CommentStatus::Approved);
    Notification::assertNothingSent();
});

test('a moderator deletes a comment', function () {
    $this->actingAs(User::factory()->editor()->create())
        ->delete(route('admin.comments.destroy', $this->waiting))->assertRedirect();

    expect(Comment::query()->whereKey($this->waiting->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'comment.deleted')->exists())->toBeTrue();
});

test('queued mails are dropped once the comment changed state', function () {
    $mail = new CommentReplied($this->waiting, '/x');
    $queue = new CommentAwaitingModeration($this->waiting, '/x');
    $reader = $this->root->author;

    expect($queue->shouldSend($reader, 'mail'))->toBeTrue()
        ->and($mail->shouldSend($reader, 'mail'))->toBeFalse();

    $this->waiting->update(['status' => CommentStatus::Hidden]);

    expect($queue->shouldSend($reader, 'mail'))->toBeFalse()
        ->and($mail->shouldSend($reader, 'mail'))->toBeFalse();
});

test('a disabled module is not part of the panel', function () {
    config(['modules.comments' => false]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.comments.index'))->assertNotFound();
    $this->patch(route('admin.comments.approve', $this->waiting))->assertNotFound();

    expect($this->waiting->fresh()->status)->toBe(CommentStatus::Pending);
});

test('the users list filters accounts by role', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'none']))
        ->assertInertia(fn (Assert $page) => $page->where('pagination.total', User::query()->doesntHave('roles')->count()));
    $this->get(route('admin.users.index', ['role' => 'admin']))
        ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1));
});

test('an article saves the comments switch and a copy keeps it', function () {
    $editor = User::factory()->editor()->create();
    $translation = $this->article->translations()->first();

    $this->actingAs($editor)->put(route('admin.articles.update', $this->article), [
        'updated_at' => $this->article->fresh()->updated_at->toIso8601String(),
        'comments_enabled' => false,
        'translations' => ['en' => [
            'title' => $translation->title,
            'slug' => $translation->slug,
            'body' => $translation->body,
            'status' => 'draft',
        ]],
    ])->assertSessionHasNoErrors();

    expect($this->article->fresh()->comments_enabled)->toBeFalse()
        ->and(app(DuplicateArticle::class)->handle($this->article->fresh(), $editor)->comments_enabled)->toBeFalse();
});

test('comments of a trashed article leave the panel usable', function () {
    $this->article->delete();
    $this->actingAs(User::factory()->editor()->create());

    $this->get(route('admin.comments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('items', 0));
    $this->patch(route('admin.comments.approve', $this->waiting))->assertRedirect();

    expect($this->waiting->fresh()->status)->toBe(CommentStatus::Approved);
    Notification::assertNothingSent();
});
