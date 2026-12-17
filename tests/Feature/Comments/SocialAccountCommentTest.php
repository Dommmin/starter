<?php

use App\Actions\Auth\ResolveSocialUser;
use App\Enums\CommentStatus;
use App\Enums\SocialLoginOutcome;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    config(['modules.comments' => true]);
    Notification::fake();

    $article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($article)->create(['locale' => 'en', 'slug' => 'hello']);

    $remote = (new SocialiteUser)
        ->setRaw(['email_verified' => true])
        ->map(['id' => 'g-comment-1', 'name' => 'Social Reader', 'email' => 'social.reader@example.com']);

    $result = app(ResolveSocialUser::class)->handle('google', $remote);

    expect($result->outcome)->toBe(SocialLoginOutcome::Created);
    $this->reader = $result->user;
});

test('an account created through social login comments like any verified reader', function () {
    expect($this->reader->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($this->reader)
        ->from('/articles/hello')
        ->post(route('comments.store', 'hello'), ['body' => 'Signed in with Google.'])
        ->assertRedirect('/articles/hello');

    $comment = Comment::query()->sole();

    // The first comment of any account waits for moderation (ADR-026).
    expect($comment->user_id)->toBe($this->reader->id)
        ->and($comment->status)->toBe(CommentStatus::Pending);
});

test('a social account owns its comment but moderates nothing and stays out of the panel', function () {
    $comment = Comment::factory()->for($this->reader, 'author')->create();
    $foreign = Comment::factory()->create();

    expect($this->reader->can('delete', $comment))->toBeTrue()
        ->and($this->reader->can('delete', $foreign))->toBeFalse()
        ->and($this->reader->can('moderate', $foreign))->toBeFalse()
        ->and($this->reader->can('viewAny', Comment::class))->toBeFalse();

    $this->actingAs($this->reader)->get(route('admin.comments.index'))->assertForbidden();
});

test('a guest still cannot comment, so social login adds no back door', function () {
    $this->post(route('comments.store', 'hello'), ['body' => 'Anonymous'])->assertRedirect(route('login'));

    expect(Comment::query()->count())->toBe(0);
});
