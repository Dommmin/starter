<?php

use App\Actions\Comments\DeleteComment;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    config(['modules.comments' => true, 'modules.reactions' => true]);

    $this->article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($this->article)->create(['locale' => 'en', 'slug' => 'hello']);
    $this->reader = User::factory()->create();
});

test('a guest sees counts and where to sign in, never who voted', function () {
    Reaction::factory()->on($this->article)->count(2)->create();
    Reaction::factory()->on($this->article)->dislike()->create();

    $this->get('/articles/hello')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reactions', [
            'likes' => 2,
            'dislikes' => 1,
            'mine' => 0,
            'url' => null,
            'signInUrl' => route('login'),
        ]));
});

test('a verified reader sees the own vote and can change it', function () {
    $comment = Comment::factory()->for($this->article)->create();
    Reaction::factory()->on($comment)->dislike()->create(['user_id' => $this->reader->id]);

    $this->actingAs($this->reader)->get('/articles/hello')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reactions.url', route('reactions.article', 'hello'))
        ->where('reactions.signInUrl', null)
        ->where('comments.items.0.reactions.mine', -1)
        ->where('comments.items.0.reactions.dislikes', 1)
        ->where('comments.items.0.reactions.url', route('reactions.comment', $comment->id)));
});

test('a pending comment carries no vote buttons', function () {
    Comment::factory()->for($this->article)->for($this->reader, 'author')->pending()->create();

    $this->actingAs($this->reader)->get('/articles/hello')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('comments.items.0.reactions', null));
});

test('a disabled module leaves no vote props', function () {
    Comment::factory()->for($this->article)->create();
    config(['modules.reactions' => false]);

    $this->get('/articles/hello')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reactions', null)
        ->where('comments.items.0.reactions', null));
});

test('a long discussion loads the votes in a fixed number of queries', function () {
    Comment::factory()->for($this->article)->count(8)->create()
        ->each(fn (Comment $comment) => Reaction::factory()->on($comment)->create());

    DB::enableQueryLog();
    $this->actingAs($this->reader)->get('/articles/hello')->assertOk();

    $queries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'reactions'));

    // Counts and own votes, once for the article and once for all comments.
    expect($queries)->toHaveCount(4);
});

test('votes go with a removed comment, also when it stays as a placeholder', function () {
    $root = Comment::factory()->for($this->article)->create();
    $reply = Comment::factory()->replyTo($root)->create();
    Reaction::factory()->on($root)->create();
    Reaction::factory()->on($reply)->create();

    app(DeleteComment::class)->handle($root);
    expect(Reaction::query()->pluck('reactable_id')->all())->toBe([$reply->id]);

    app(DeleteComment::class)->handle($reply);
    expect(Reaction::query()->count())->toBe(0);
});

test('a force deleted article takes its votes and those of its comments', function () {
    $comment = Comment::factory()->for($this->article)->create();
    Reaction::factory()->on($this->article)->create();
    Reaction::factory()->on($comment)->create();
    $other = Reaction::factory()->create();

    $this->article->delete();
    expect(Reaction::query()->count())->toBe(3);

    $this->article->forceDelete();
    expect(Reaction::query()->pluck('id')->all())->toBe([$other->id]);
});

test('a deleted account takes its votes with it', function () {
    Reaction::factory()->on($this->article)->create(['user_id' => $this->reader->id]);

    $this->reader->delete();

    expect(Reaction::query()->count())->toBe(0);
});

test('an article in the trash cannot be voted on', function () {
    $this->article->delete();

    $this->actingAs($this->reader)->put(route('reactions.article', 'hello'), ['value' => 1])->assertNotFound();

    expect(Reaction::query()->count())->toBe(0);
});
