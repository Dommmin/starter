<?php

use App\Enums\CommentStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['modules.comments' => true]);
    Notification::fake();

    $this->article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($this->article)->create(['locale' => 'en', 'slug' => 'hello']);
    $this->reader = User::factory()->create();
});

/**
 * @param  array<string, mixed>  $data
 */
function postComment(User $user, array $data = []): TestResponse
{
    return test()->actingAs($user)
        ->from('/articles/hello')
        ->post(route('comments.store', 'hello'), ['body' => 'A fine article.', ...$data]);
}

test('a guest and an unverified account cannot post', function () {
    $this->post(route('comments.store', 'hello'), ['body' => 'Hi'])->assertRedirect(route('login'));
    postComment(User::factory()->unverified()->create())->assertRedirect(route('verification.notice'));

    expect(Comment::query()->count())->toBe(0);
});

test('a disabled module, a closed article and a draft translation refuse the comment', function () {
    config(['modules.comments' => false]);
    postComment($this->reader)->assertNotFound();
    config(['modules.comments' => true]);

    $this->article->update(['comments_enabled' => false]);
    postComment($this->reader)->assertForbidden();
    $this->article->update(['comments_enabled' => true]);

    $this->article->translations()->update(['status' => 'draft', 'published_at' => null]);
    postComment($this->reader)->assertNotFound();

    expect(Comment::query()->count())->toBe(0);
});

test('a first comment waits and a trusted account publishes at once', function () {
    postComment($this->reader)->assertRedirect('/articles/hello');
    $first = Comment::query()->sole();
    expect($first->status)->toBe(CommentStatus::Pending);

    $first->update(['status' => CommentStatus::Approved]);
    postComment($this->reader, ['body' => 'Another thought.']);

    expect(Comment::query()->latest('id')->first()->status)->toBe(CommentStatus::Approved);
});

test('a hidden comment sends the account back to the queue', function () {
    Comment::factory()->for($this->reader, 'author')->create();
    Comment::factory()->for($this->reader, 'author')->hidden()->create();

    postComment($this->reader);

    expect(Comment::query()->latest('id')->first()->status)->toBe(CommentStatus::Pending);
});

test('a moderator publishes at once', function () {
    postComment(User::factory()->editor()->create());

    expect(Comment::query()->sole()->status)->toBe(CommentStatus::Approved);
});

test('a reply to a reply joins the same thread', function () {
    $root = Comment::factory()->for($this->article)->create();
    $reply = Comment::factory()->replyTo($root)->create();

    postComment($this->reader, ['parent_id' => $reply->id]);

    expect(Comment::query()->latest('id')->first()->parent_id)->toBe($root->id);
});

test('a parent that is not an approved comment of this discussion is rejected', function (Closure $parent) {
    $id = $parent($this->article)->id;

    postComment($this->reader, ['parent_id' => $id])->assertSessionHasErrors('parent_id');

    expect(Comment::query()->count())->toBe(1);
})->with([
    'another article' => [fn (Article $article) => Comment::factory()->create()],
    'another locale' => [fn (Article $article) => Comment::factory()->for($article)->create(['locale' => 'pl'])],
    'hidden' => [fn (Article $article) => Comment::factory()->for($article)->hidden()->create()],
    'pending' => [fn (Article $article) => Comment::factory()->for($article)->pending()->create()],
    'deleted' => [fn (Article $article) => Comment::factory()->for($article)->create(['deleted_at' => now()])],
]);

test('the same body twice within a minute is stored once', function () {
    postComment($this->reader);
    postComment($this->reader)->assertSessionHasNoErrors();

    expect(Comment::query()->count())->toBe(1);

    $this->travel(2)->minutes();
    postComment($this->reader);

    expect(Comment::query()->count())->toBe(2);
});

test('blank and control-only bodies are rejected', function (string $body) {
    postComment($this->reader, ['body' => $body])->assertSessionHasErrors('body');

    expect(Comment::query()->count())->toBe(0);
})->with(['spaces' => "  \n  ", 'control characters' => "\x01\x02", 'zero width' => "\u{200B}\u{200B}", 'too long' => str_repeat('a', 2001)]);

test('2000 multibyte characters and newlines survive', function () {
    $body = str_repeat('ż', 1990)."\r\nsecond\n😀";

    postComment($this->reader, ['body' => $body])->assertSessionHasNoErrors();

    expect(Comment::query()->sole()->body)->toBe(str_repeat('ż', 1990)."\nsecond\n😀");
});

test('mentions outside the discussion are dropped', function () {
    $participant = Comment::factory()->for($this->article)->create()->author;
    $stranger = User::factory()->create();

    postComment($this->reader, ['mentions' => [$participant->id, $stranger->id, $this->reader->id]])
        ->assertSessionHasNoErrors();

    expect(Comment::query()->latest('id')->first()->mentions()->pluck('users.id')->all())->toBe([$participant->id]);
});

test('the honeypot stores nothing', function () {
    postComment($this->reader, ['website' => 'https://spam.example'])->assertRedirect('/articles/hello');

    expect(Comment::query()->count())->toBe(0);
});

test('posting is rate limited per account', function () {
    foreach (range(1, 5) as $number) {
        postComment($this->reader, ['body' => "Comment {$number}"]);
    }

    postComment($this->reader, ['body' => 'Too many'])->assertTooManyRequests();

    expect(Comment::query()->count())->toBe(5);
});

test('answering a reply mentions its author', function () {
    $root = Comment::factory()->for($this->article)->create();
    $reply = Comment::factory()->replyTo($root)->create();

    postComment($this->reader, ['parent_id' => $reply->id]);

    expect(Comment::query()->latest('id')->first()->mentions()->pluck('users.id')->all())->toBe([$reply->user_id]);
});

test('an author cannot delete a hidden comment to get back out of the queue', function () {
    $hidden = Comment::factory()->for($this->article)->for($this->reader, 'author')->hidden()->create();

    $this->actingAs($this->reader)->delete(route('comments.destroy', $hidden))->assertForbidden();

    expect($hidden->fresh()->user_id)->toBe($this->reader->id);
});

test('a moderator deleting from the article is recorded, an author is not', function () {
    $own = Comment::factory()->for($this->article)->for($this->reader, 'author')->create();
    $other = Comment::factory()->for($this->article)->create();

    $this->actingAs($this->reader)->delete(route('comments.destroy', $own))->assertRedirect();
    expect(AuditLog::query()->where('action', 'comment.deleted')->count())->toBe(0);

    $this->actingAs(User::factory()->editor()->create())->delete(route('comments.destroy', $other))->assertRedirect();

    expect(AuditLog::query()->where('action', 'comment.deleted')->count())->toBe(1)
        ->and(Comment::query()->count())->toBe(0);
});

test('the same words in two threads are two comments', function () {
    [$first, $second] = Comment::factory()->count(2)->for($this->article)->create();

    postComment($this->reader, ['body' => 'Thank you!', 'parent_id' => $first->id]);
    postComment($this->reader, ['body' => 'Thank you!', 'parent_id' => $second->id]);
    postComment($this->reader, ['body' => 'Thank you!', 'parent_id' => $second->id]);

    expect(Comment::query()->where('user_id', $this->reader->id)->orderBy('id')->pluck('parent_id')->all())
        ->toBe([$first->id, $second->id]);
});

test('one account has an hourly ceiling', function () {
    foreach (range(1, 30) as $number) {
        postComment($this->reader, ['body' => "Comment {$number}"]);
        $this->travel(13)->seconds();
    }

    postComment($this->reader, ['body' => 'One too many'])->assertTooManyRequests();

    expect(Comment::query()->count())->toBe(30);
});
