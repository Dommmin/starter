<?php

use App\Actions\Comments\NotifyAboutComment;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\CommentAwaitingModeration;
use App\Notifications\CommentMentioned;
use App\Notifications\CommentReplied;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['modules.comments' => true]);
    Notification::fake();

    $this->article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($this->article)->create(['locale' => 'en', 'slug' => 'hello']);
    $this->root = Comment::factory()->for($this->article)->create();
    $this->reader = User::factory()->create();
    Comment::factory()->for($this->article)->for($this->reader, 'author')->create();
});

function replyAs(User $user, Comment $to, array $mentions = []): void
{
    test()->actingAs($user)->post(route('comments.store', 'hello'), [
        'body' => 'Reply '.fake()->uuid(),
        'parent_id' => $to->id,
        'mentions' => $mentions,
    ])->assertSessionHasNoErrors();
}

test('a reply notifies the thread author once even when also mentioned', function () {
    replyAs($this->reader, $this->root, [$this->root->user_id]);

    Notification::assertSentToTimes($this->root->author, CommentReplied::class, 1);
    Notification::assertNotSentTo($this->root->author, CommentMentioned::class);
});

test('a mentioned participant is notified', function () {
    $other = Comment::factory()->for($this->article)->create()->author;

    replyAs($this->reader, $this->root, [$other->id]);

    Notification::assertSentTo($other, CommentMentioned::class);
});

test('nobody is notified about their own comment or after opting out', function () {
    replyAs($this->root->author, $this->root);
    Notification::assertNothingSentTo($this->root->author);

    $this->root->author->update(['comment_notifications' => false]);
    replyAs($this->reader, $this->root);

    Notification::assertNothingSentTo($this->root->author);
});

test('a pending comment notifies moderators and no reader', function () {
    $moderator = User::factory()->editor()->create();
    $viewer = User::factory()->viewer()->create();

    replyAs(User::factory()->create(), $this->root);

    Notification::assertSentTo($moderator, CommentAwaitingModeration::class);
    Notification::assertNothingSentTo($viewer);
    Notification::assertNothingSentTo($this->root->author);
});

test('the same comment sent twice mails once', function () {
    $data = ['body' => 'Same words', 'parent_id' => $this->root->id];

    $this->actingAs($this->reader)->post(route('comments.store', 'hello'), $data);
    $this->actingAs($this->reader)->post(route('comments.store', 'hello'), $data);

    Notification::assertSentToTimes($this->root->author, CommentReplied::class, 1);
});

test('the reader mail links to the article, escapes the name and is dropped for a removed comment', function () {
    $this->reader->update(['name' => '[Click](https://spam.example)']);
    replyAs($this->reader, $this->root);
    $reply = Comment::query()->latest('id')->first();

    Notification::assertSentTo($this->root->author, CommentReplied::class, function (CommentReplied $notification) use ($reply) {
        $mail = $notification->toMail($this->root->author);
        $before = $notification->shouldSend($this->root->author, 'mail');
        $reply->delete();

        return str_ends_with((string) $mail->actionUrl, '/articles/hello')
            && ! str_contains(implode(' ', $mail->introLines), '](')
            && $before
            && ! $notification->shouldSend($this->root->author, 'mail');
    });
});

test('an unpublished article sends no reader mail', function () {
    $this->article->translations()->update(['status' => 'draft', 'published_at' => null]);
    $reply = Comment::factory()->replyTo($this->root)->create();

    app(NotifyAboutComment::class)->published($reply);

    Notification::assertNothingSent();
});

test('the profile stores the opt out only while the module is on', function () {
    $this->actingAs($this->reader)->patch(route('profile.update'), [
        'name' => $this->reader->name, 'email' => $this->reader->email, 'comment_notifications' => false,
    ])->assertSessionHasNoErrors();
    expect($this->reader->fresh()->comment_notifications)->toBeFalse();

    config(['modules.comments' => false]);
    $this->actingAs($this->reader)->patch(route('profile.update'), [
        'name' => $this->reader->name, 'email' => $this->reader->email, 'comment_notifications' => true,
    ]);
    expect($this->reader->fresh()->comment_notifications)->toBeFalse();
});

test('moderators are not mailed again while one account keeps filling the queue', function () {
    $moderator = User::factory()->editor()->create();
    $newcomer = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        replyAs($newcomer, $this->root);
    }

    expect(Comment::query()->where('user_id', $newcomer->id)->count())->toBe(5);
    Notification::assertSentToTimes($moderator, CommentAwaitingModeration::class, 3);
});
