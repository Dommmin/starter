<?php

use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['modules.comments' => true, 'modules.reactions' => true]);

    $this->article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($this->article)->create(['locale' => 'en', 'slug' => 'hello']);
    $this->reader = User::factory()->create();
});

function react(?User $user, mixed $value, ?Comment $comment = null): TestResponse
{
    $test = $user === null ? test() : test()->actingAs($user);

    return $test->from('/articles/hello')->put(
        $comment === null ? route('reactions.article', 'hello') : route('reactions.comment', $comment->id),
        ['value' => $value],
    );
}

test('a vote is added once, changed and removed', function () {
    react($this->reader, 1)->assertRedirect('/articles/hello');
    react($this->reader, 1);

    expect(Reaction::query()->sole()->value)->toBe(1);

    react($this->reader, -1);
    expect(Reaction::query()->sole()->value)->toBe(-1);

    react($this->reader, 0);
    expect(Reaction::query()->count())->toBe(0);
});

test('an approved comment can be voted on, apart from the article', function () {
    $comment = Comment::factory()->for($this->article)->create();

    react($this->reader, 1, $comment)->assertRedirect('/articles/hello');
    react($this->reader, 1);

    expect(Reaction::query()->count())->toBe(2);
});

test('a guest and an unverified account cannot vote', function () {
    react(null, 1)->assertRedirect(route('login'));
    react(User::factory()->unverified()->create(), 1)->assertRedirect(route('verification.notice'));

    expect(Reaction::query()->count())->toBe(0);
});

test('only the values 1, -1 and 0 are accepted', function (mixed $value) {
    react($this->reader, $value)->assertSessionHasErrors('value');

    expect(Reaction::query()->count())->toBe(0);
})->with([2, -2, 'up', null]);

test('a disabled module and a draft article answer 404', function () {
    config(['modules.reactions' => false]);
    react($this->reader, 1)->assertNotFound();
    config(['modules.reactions' => true]);

    $this->article->translations()->update(['status' => 'draft', 'published_at' => null]);
    react($this->reader, 1)->assertNotFound();

    expect(Reaction::query()->count())->toBe(0);
});

test('a comment nobody can see cannot be voted on', function (Closure $comment) {
    react($this->reader, 1, $comment($this->article))->assertNotFound();

    expect(Reaction::query()->count())->toBe(0);
})->with([
    'pending' => [fn (Article $article) => Comment::factory()->for($article)->pending()->create()],
    'hidden' => [fn (Article $article) => Comment::factory()->for($article)->hidden()->create()],
    'deleted' => [fn (Article $article) => Comment::factory()->for($article)->create(['deleted_at' => now()])],
    'draft locale' => [fn (Article $article) => Comment::factory()->for($article)->create(['locale' => 'pl'])],
    'draft article' => [fn (Article $article) => Comment::factory()->create()],
]);

test('comment votes need the comments module', function () {
    $comment = Comment::factory()->for($this->article)->create();
    config(['modules.comments' => false]);

    react($this->reader, 1, $comment)->assertNotFound();

    expect(Reaction::query()->count())->toBe(0);
});

test('votes are limited per account', function () {
    foreach (range(1, 30) as $ignored) {
        react($this->reader, 1);
    }

    react($this->reader, -1)->assertTooManyRequests();

    expect(Reaction::query()->sole()->value)->toBe(1);
});
