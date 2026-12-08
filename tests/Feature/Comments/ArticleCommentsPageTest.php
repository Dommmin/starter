<?php

use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['modules.comments' => true]);

    $this->article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($this->article)->create(['locale' => 'en', 'slug' => 'hello']);
});

/**
 * @return array<string, mixed>|null
 */
function articleComments(?User $user = null, string $query = ''): ?array
{
    $request = $user === null ? test() : test()->actingAs($user);

    return $request->get('/articles/hello'.$query)->assertOk()->viewData('page')['props']['comments'];
}

test('visitors see approved comments and placeholders only', function () {
    $approved = Comment::factory()->for($this->article)->create(['body' => 'Visible']);
    Comment::factory()->replyTo($approved)->hidden()->create(['body' => 'Hidden reply']);
    Comment::factory()->for($this->article)->pending()->create(['body' => 'Waiting']);
    Comment::factory()->for($this->article)->hidden()->create(['body' => 'Hidden alone']);
    $hiddenRoot = Comment::factory()->for($this->article)->hidden()->create(['body' => 'Hidden root']);
    Comment::factory()->replyTo($hiddenRoot)->create(['body' => 'Kept reply']);

    $comments = articleComments();

    expect(array_column($comments['items'], 'state'))->toBe(['visible', 'hidden'])
        ->and($comments['items'][0]['replies'])->toBe([])
        ->and($comments['items'][1]['body'])->toBeNull()
        ->and($comments['items'][1]['authorName'])->toBeNull()
        ->and($comments['items'][1]['replies'][0]['body'])->toBe('Kept reply')
        ->and($comments['total'])->toBe(2)
        ->and(json_encode($comments))->not->toContain('Waiting', 'Hidden alone', 'Hidden root', 'Hidden reply');
});

test('the author sees their own pending comment and may delete it', function () {
    $reader = User::factory()->create();
    $comment = Comment::factory()->for($this->article)->for($reader, 'author')->pending()->create();

    $item = articleComments($reader)['items'][0];

    expect($item['state'])->toBe('pending')
        ->and($item['deleteUrl'])->toEndWith("/comments/{$comment->id}")
        ->and(articleComments(User::factory()->create())['items'])->toBe([]);
});

test('the form links follow who is looking', function () {
    config(['modules.comments' => true]);

    expect(articleComments())->toMatchArray(['canPost' => false, 'storeUrl' => null])
        ->and(articleComments()['loginUrl'])->toEndWith('/login');

    $unverified = articleComments(User::factory()->unverified()->create());
    expect($unverified['canPost'])->toBeFalse()
        ->and($unverified['verifyUrl'])->not->toBeNull()
        ->and($unverified['loginUrl'])->toBeNull();

    $verified = articleComments(User::factory()->create());
    expect($verified['canPost'])->toBeTrue()
        ->and($verified['storeUrl'])->toEndWith('/articles/hello/comments');
});

test('a closed article shows comments without a form', function () {
    Comment::factory()->for($this->article)->create();
    $this->article->update(['comments_enabled' => false]);

    $comments = articleComments(User::factory()->create());

    expect($comments['items'])->toHaveCount(1)
        ->and($comments)->toMatchArray(['open' => false, 'canPost' => false, 'storeUrl' => null, 'participantsUrl' => null]);
});

test('threads arrive in batches of twenty', function () {
    Comment::factory()->count(21)->for($this->article)->create();

    expect(articleComments())->toMatchArray(['hasMore' => true, 'total' => 21])
        ->and(articleComments()['items'])->toHaveCount(20)
        ->and(articleComments(query: '?comments=2')['items'])->toHaveCount(21)
        ->and(articleComments(query: '?comments=2')['hasMore'])->toBeFalse();
});

test('participants list only authors of visible comments and no addresses', function () {
    $author = User::factory()->create(['name' => 'Ada']);
    $waiting = User::factory()->create(['name' => 'Waiting']);
    Comment::factory()->for($this->article)->for($author, 'author')->create();
    Comment::factory()->for($this->article)->for($waiting, 'author')->pending()->create();
    $reader = User::factory()->create();

    $response = $this->actingAs($reader)->getJson(route('comments.participants', 'hello'))->assertOk();

    expect($response->json())->toBe([['id' => $author->id, 'name' => 'Ada']])
        ->and($response->getContent())->not->toContain('@')
        ->and(json_encode(articleComments($reader)))->not->toContain('@');
});

test('guests cannot read participants', function () {
    $this->getJson(route('comments.participants', 'hello'))->assertUnauthorized();
});

test('a disabled module sends no comments and hides participants', function () {
    config(['modules.comments' => false]);

    expect(articleComments())->toBeNull();

    $this->actingAs(User::factory()->create())->getJson(route('comments.participants', 'hello'))->assertNotFound();
});

test('the number of queries does not grow with the number of threads', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        articleComments();

        return count(DB::getQueryLog());
    };

    $make = function (int $threads): void {
        Comment::factory()->count($threads)->for($this->article)->create()
            ->each(fn (Comment $root) => Comment::factory()->replyTo($root)->create());
    };

    $make(3);
    articleComments();
    $few = $count();
    $make(15);

    expect($count())->toBe($few);
});

test('a reader finds their new comment beyond the first batch', function () {
    $this->travel(-1)->hours();
    Comment::factory()->count(21)->for($this->article)->create();
    $reader = User::factory()->create();
    Comment::factory()->for($this->article)->for($reader, 'author')->create(['body' => 'Old own']);
    $this->travelBack();
    Comment::factory()->for($this->article)->for($reader, 'author')->pending()->create(['body' => 'Waiting own']);
    Comment::factory()->for($this->article)->for($reader, 'author')->create(['body' => 'Fresh own']);

    $items = articleComments($reader)['items'];

    expect(array_column(array_slice($items, 20), 'body'))->toBe(['Waiting own', 'Fresh own'])
        ->and(articleComments($reader, '?comments=2')['items'])->toHaveCount(24);
});
