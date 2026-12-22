<?php

use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeEntry;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveArticleDraftTool;
use App\Ai\Tools\Chat\SaveFaqDraftTool;
use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Enums\HomeSectionType;
use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\User;
use Laravel\Ai\Tools\Request;

/**
 * One message context: the author of the message, the change set of the
 * message and the language the panel shows.
 */
function writeToolsContext(User $user, string $locale = 'en'): ChatToolContext
{
    return new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), $locale);
}

/**
 * Run a write tool and read its answer.
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function saveDraft(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true, flags: JSON_THROW_ON_ERROR);
}

test('creates a page as a draft with one create entry in the set', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $output = saveDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'body_markdown' => 'Treść strony']);

    $page = Page::query()->findOrFail($output['id']);
    $translation = $page->translations()->firstOrFail();

    expect($output['status'])->toBe('saved')
        ->and($output['editUrl'])->toContain('/admin/pages/')
        ->and($translation->title)->toBe('Nowa strona')
        ->and($translation->body_markdown)->toBe('Treść strony')
        ->and($translation->status)->toBe(PublicationStatus::Draft);

    $entries = $context->set->entries()->get();
    expect($entries)->toHaveCount(1)
        ->and($entries->first()->operation)->toBe(ChangeOperation::Create)
        ->and($entries->first()->subject_id)->toBe($page->id);
});

test('leaves out a first heading that only repeats the page title', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $repeated = saveDraft(new SavePageDraftTool($context), ['title' => 'Studio', 'body_markdown' => "## studio\n\nThree people.\n\n## Team"]);
    $other = saveDraft(new SavePageDraftTool($context), ['title' => 'About', 'body_markdown' => "## Who we are\n\nThree people."]);

    expect(PageTranslation::query()->where('page_id', $repeated['id'])->value('body_markdown'))->toBe("Three people.\n\n## Team")
        ->and(PageTranslation::query()->where('page_id', $other['id'])->value('body_markdown'))->toBe("## Who we are\n\nThree people.");
});

test('updates a draft page in place with one update entry', function () {
    $user = User::factory()->editor()->create();
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->draft()->create(['locale' => 'en', 'title' => 'Stary tytuł', 'body_markdown' => 'Stara treść']);
    $context = writeToolsContext($user);

    $output = saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł', 'body_markdown' => 'Nowa treść']);

    $translation = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();
    $entries = $context->set->entries()->get();

    expect($output['id'])->toBe($page->id)
        ->and($translation->title)->toBe('Nowy tytuł')
        ->and($translation->status)->toBe(PublicationStatus::Draft)
        ->and($entries)->toHaveCount(1)
        ->and($entries->first()->operation)->toBe(ChangeOperation::Update);
});

test('changes a published page only through a working copy', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $page = Page::factory()->create();
    $live = PageTranslation::factory()->for($page)->published()->create([
        'locale' => 'en',
        'title' => 'Live page',
        'slug' => 'live-page',
        'body_markdown' => 'Old body',
    ]);

    $output = saveDraft(new SavePageDraftTool($context), [
        'id' => $page->id,
        'title' => 'New title',
        'body_markdown' => 'New body',
    ]);

    $copy = Page::query()->findOrFail($output['id']);
    $copyTranslation = PageTranslation::query()->where('page_id', $copy->id)->firstOrFail();
    $original = PageTranslation::query()->findOrFail($live->id);
    $entries = $context->set->entries()->get();

    expect($output['id'])->not->toBe($page->id)
        ->and($original->title)->toBe('Live page')
        ->and($original->body_markdown)->toBe('Old body')
        ->and($original->status)->toBe(PublicationStatus::Published)
        ->and($copyTranslation->title)->toBe('New title')
        ->and($copyTranslation->body_markdown)->toBe('New body')
        ->and($copyTranslation->status)->toBe(PublicationStatus::Draft)
        ->and($copyTranslation->slug)->not->toBe('live-page')
        ->and($entries)->toHaveCount(1)
        ->and($entries->first()->operation)->toBe(ChangeOperation::Create)
        ->and($entries->first()->subject_id)->toBe($copy->id)
        ->and($entries->first()->after['_working_copy_of'])->toBe($page->id)
        ->and($entries->first()->after['_original']['translations']['en']['title'])->toBe('Live page');
});

test('accepts the own address of a published page and keeps it live', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create([
        'locale' => 'en',
        'title' => 'Live page',
        'slug' => 'live-page',
    ]);

    $output = saveDraft(new SavePageDraftTool($context), [
        'id' => $page->id,
        'title' => 'New title',
        'slug' => 'live-page',
        'body_markdown' => 'New body',
    ]);

    $copyTranslation = PageTranslation::query()->where('page_id', $output['id'])->firstOrFail();

    expect($output['status'])->toBe('saved')
        ->and($output['id'])->not->toBe($page->id)
        ->and($copyTranslation->title)->toBe('New title')
        ->and($copyTranslation->slug)->not->toBe('live-page')
        ->and($context->set->entries()->count())->toBe(1);
});

test('refuses another address for a published page and writes nothing', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create([
        'locale' => 'en',
        'title' => 'Live page',
        'slug' => 'live-page',
    ]);

    $output = saveDraft(new SavePageDraftTool($context), [
        'id' => $page->id,
        'title' => 'New title',
        'slug' => 'another-address',
    ]);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toBe(SavePageDraftTool::SLUG_LOCKED)
        ->and($context->set->entries()->count())->toBe(0)
        ->and(Page::query()->count())->toBe(1);
});

test('undoes the working copy of a published page without a conflict', function () {
    $user = User::factory()->admin()->create();
    $context = writeToolsContext($user);
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create(['locale' => 'en', 'title' => 'Live page']);

    saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'New title']);
    $entry = $context->set->entries()->firstOrFail();

    $outcome = app(UndoChangeEntry::class)->handle($entry, $user);

    expect($outcome->conflicts)->toBe([])
        ->and($outcome->undone)->toBe([$entry->id])
        ->and(Page::withTrashed()->findOrFail($entry->subject_id)->trashed())->toBeTrue()
        ->and(Page::query()->findOrFail($page->id)->trashed())->toBeFalse();
});

test('accepts the own address of a published article and refuses another one', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $article = Article::factory()->create();
    ArticleTranslation::factory()->for($article)->published()->create(['locale' => 'en', 'title' => 'Live article', 'slug' => 'live-article']);

    $same = saveDraft(new SaveArticleDraftTool($context), ['id' => $article->id, 'title' => 'New title', 'slug' => 'live-article']);
    $other = saveDraft(new SaveArticleDraftTool($context), ['id' => $article->id, 'title' => 'New title', 'slug' => 'another-address']);

    expect($same['status'])->toBe('saved')
        ->and($other['status'])->toBe('refused')
        ->and($other['message'])->toBe(SaveArticleDraftTool::SLUG_LOCKED)
        ->and($context->set->entries()->count())->toBe(1);
});

test('creates a service and a faq as unpublished drafts', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $service = saveDraft(new SaveServiceDraftTool($context), ['name' => 'Nowa usługa', 'description' => 'Opis usługi']);
    $faq = saveDraft(new SaveFaqDraftTool($context), ['question' => 'Pytanie?', 'answer' => 'Odpowiedź.']);

    expect($service['status'])->toBe('saved')
        ->and(Service::query()->findOrFail($service['id'])->published)->toBeFalse()
        ->and($faq['status'])->toBe('saved')
        ->and(Faq::query()->findOrFail($faq['id'])->published)->toBeFalse()
        ->and($context->set->entries()->count())->toBe(2);
});

test('refuses to change a published service or faq and records nothing', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $service = Service::factory()->create(['name' => 'Live service', 'published' => true]);
    $faq = Faq::factory()->create(['question' => 'Live faq', 'published' => true]);

    $serviceOutput = saveDraft(new SaveServiceDraftTool($context), ['id' => $service->id, 'name' => 'Zmieniona']);
    $faqOutput = saveDraft(new SaveFaqDraftTool($context), ['id' => $faq->id, 'question' => 'Zmienione']);

    expect($serviceOutput['status'])->toBe('refused')
        ->and($faqOutput['status'])->toBe('refused')
        ->and(Service::query()->findOrFail($service->id)->name)->toBe('Live service')
        ->and(Faq::query()->findOrFail($faq->id)->question)->toBe('Live faq')
        ->and($context->set->entries()->count())->toBe(0);
});

test('changes a hidden service, a hidden faq and a disabled home section', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $service = Service::factory()->create(['name' => 'Hidden service', 'published' => false]);
    $faq = Faq::factory()->create(['question' => 'Hidden faq', 'published' => false]);
    $section = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => false]);

    $serviceOutput = saveDraft(new SaveServiceDraftTool($context), ['id' => $service->id, 'name' => 'Nowa nazwa']);
    $faqOutput = saveDraft(new SaveFaqDraftTool($context), ['id' => $faq->id, 'question' => 'Nowe pytanie']);
    $sectionOutput = saveDraft(new SaveHomeSectionDraftTool($context), ['id' => $section->id, 'content' => '{"title":"Nowy nagłówek"}']);

    expect($serviceOutput['status'])->toBe('saved')
        ->and(Service::query()->findOrFail($service->id)->name)->toBe('Nowa nazwa')
        ->and(Service::query()->findOrFail($service->id)->published)->toBeFalse()
        ->and($faqOutput['status'])->toBe('saved')
        ->and(Faq::query()->findOrFail($faq->id)->question)->toBe('Nowe pytanie')
        ->and($sectionOutput['status'])->toBe('saved')
        ->and(HomeSection::query()->findOrFail($section->id)->content->title)->toBe('Nowy nagłówek')
        ->and($context->set->entries()->count())->toBe(3);
});

test('refuses to change an enabled home section', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $section = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => true]);

    $output = saveDraft(new SaveHomeSectionDraftTool($context), ['id' => $section->id, 'content' => '{"title":"Nowy nagłówek"}']);

    expect($output['status'])->toBe('refused')
        ->and(HomeSection::query()->findOrFail($section->id)->content->title)->not->toBe('Nowy nagłówek')
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses a viewer and writes nothing', function () {
    $context = writeToolsContext(User::factory()->viewer()->create());

    $output = saveDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toContain('Odmowa')
        ->and(Page::query()->count())->toBe(0)
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses the entry after the fiftieth and keeps the fifty stored ones', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $page = Page::factory()->create();

    foreach (range(0, 49) as $position) {
        ChangeEntry::query()->create([
            'change_set_id' => $context->set->id,
            'position' => $position,
            'subject_type' => $page->getMorphClass(),
            'subject_id' => $page->id,
            'operation' => ChangeOperation::Create,
            'before' => null,
            'after' => [],
        ]);
    }

    $output = saveDraft(new SavePageDraftTool($context), ['title' => 'Jeszcze jedna strona']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toContain('opublikuj albo odrzuć')
        ->and($context->set->entries()->count())->toBe(50)
        ->and(Page::query()->count())->toBe(1);
});

test('reports a missing record without throwing', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $output = saveDraft(new SavePageDraftTool($context), ['id' => 999999, 'title' => 'Nowa strona']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toContain('Nie znaleziono')
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses a slug the panel rules forbid and writes nothing', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $reserved = saveDraft(new SavePageDraftTool($context), ['title' => 'Strona', 'slug' => 'api']);
    $invalid = saveDraft(new SavePageDraftTool($context), ['title' => 'Strona', 'slug' => 'Foo Bar/..']);
    $service = saveDraft(new SaveServiceDraftTool($context), ['name' => 'Usługa', 'description' => 'Opis', 'slug' => 'Foo Bar/..']);

    expect($reserved['status'])->toBe('refused')
        ->and($invalid['status'])->toBe('refused')
        ->and($service['status'])->toBe('refused')
        ->and(Page::query()->count())->toBe(0)
        ->and(Service::query()->count())->toBe(0)
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses a body with an external image and an over-long title', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $image = saveDraft(new SavePageDraftTool($context), [
        'title' => 'Strona',
        'body_markdown' => '![obraz](https://example.com/x.png)',
    ]);
    $long = saveDraft(new SavePageDraftTool($context), ['title' => str_repeat('a', 201)]);

    expect($image['status'])->toBe('refused')
        ->and($long['status'])->toBe('refused')
        ->and(Page::query()->count())->toBe(0)
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses a trashed page', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->draft()->create(['locale' => 'en', 'title' => 'W koszu']);
    $page->delete();

    $output = saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toContain('Nie znaleziono')
        ->and($context->set->entries()->count())->toBe(0);
});

test('keeps the other language of a draft page unchanged', function () {
    $context = writeToolsContext(User::factory()->editor()->create(), 'pl');
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->draft()->create(['locale' => 'en', 'title' => 'English title', 'slug' => 'english-title']);
    PageTranslation::factory()->for($page)->draft()->create(['locale' => 'pl', 'title' => 'Polski tytuł', 'slug' => 'polski-tytul']);

    $output = saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł']);

    expect($output['status'])->toBe('saved')
        ->and(PageTranslation::query()->where('page_id', $page->id)->where('locale', 'pl')->firstOrFail()->title)->toBe('Nowy tytuł')
        ->and(PageTranslation::query()->where('page_id', $page->id)->where('locale', 'en')->firstOrFail()->title)->toBe('English title');
});

test('creates an article as a draft and changes a published one through a working copy', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $created = saveDraft(new SaveArticleDraftTool($context), ['title' => 'Nowy artykuł', 'body_markdown' => 'Treść']);
    $article = Article::query()->findOrFail($created['id']);

    $published = Article::factory()->create();
    ArticleTranslation::factory()->for($published)->published()->create(['locale' => 'en', 'title' => 'Live article', 'slug' => 'live-article']);
    $copyOutput = saveDraft(new SaveArticleDraftTool($context), ['id' => $published->id, 'title' => 'New title']);
    $entries = $context->set->entries()->orderBy('position')->get();

    expect($created['status'])->toBe('saved')
        ->and($article->translations()->firstOrFail()->status)->toBe(PublicationStatus::Draft)
        ->and($copyOutput['status'])->toBe('saved')
        ->and($copyOutput['id'])->not->toBe($published->id)
        ->and(ArticleTranslation::query()->where('article_id', $published->id)->firstOrFail()->title)->toBe('Live article')
        ->and($entries)->toHaveCount(2)
        ->and($entries->last()->after['_working_copy_of'])->toBe($published->id);
});

test('refuses the fields of a home section that are not text', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $hero = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => false]);
    $contact = HomeSection::factory()->ofType(HomeSectionType::Contact)->create(['locale' => 'en', 'enabled' => false]);

    $imageId = saveDraft(new SaveHomeSectionDraftTool($context), ['id' => $hero->id, 'content' => '{"imageId":"7"}']);
    $variant = saveDraft(new SaveHomeSectionDraftTool($context), ['id' => $hero->id, 'content' => '{"variant":"split"}']);
    $formKey = saveDraft(new SaveHomeSectionDraftTool($context), ['id' => $contact->id, 'content' => '{"formKey":"contact"}']);
    $title = saveDraft(new SaveHomeSectionDraftTool($context), ['id' => $hero->id, 'content' => '{"title":"Nowy nagłówek"}']);

    expect($imageId['status'])->toBe('refused')
        ->and($variant['status'])->toBe('refused')
        ->and($formKey['status'])->toBe('refused')
        ->and($title['status'])->toBe('saved')
        ->and(HomeSection::query()->findOrFail($hero->id)->content->title)->toBe('Nowy nagłówek');
});

test('a write tool refuses to change a set that is no longer open', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $context->set->forceFill(['status' => ChangeSetStatus::Published])->save();

    $output = saveDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'body_markdown' => 'Treść']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toBe(SavePageDraftTool::CLOSED)
        ->and(ChangeEntry::query()->count())->toBe(0);
});

test('never edits a working copy that a human published in the meantime', function () {
    $context = writeToolsContext(User::factory()->editor()->create());
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create([
        'locale' => 'en',
        'title' => 'Live page',
        'slug' => 'live-page',
        'body_markdown' => 'Old body',
    ]);

    $first = saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Copy title']);

    PageTranslation::query()->where('page_id', $first['id'])->update(['status' => PublicationStatus::Published->value]);

    $second = saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Second title']);

    expect($second['id'])->not->toBe($first['id'])
        ->and(PageTranslation::query()->where('page_id', $first['id'])->value('title'))->toBe('Copy title')
        ->and(PageTranslation::query()->where('page_id', $second['id'])->value('status'))->toBe(PublicationStatus::Draft);
});

test('refuses to edit a working copy that an earlier open set holds', function () {
    $user = User::factory()->editor()->create();
    $first = writeToolsContext($user);
    $second = writeToolsContext($user);
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create(['locale' => 'en', 'title' => 'Live page', 'slug' => 'live-page']);

    $copy = saveDraft(new SavePageDraftTool($first), ['id' => $page->id, 'title' => 'Copy title']);
    $output = saveDraft(new SavePageDraftTool($second), ['id' => $copy['id'], 'title' => 'Shorter intro']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toBe(SavePageDraftTool::workingCopyElsewhereMessage($first->set->id))
        ->and($second->set->entries()->count())->toBe(0)
        ->and(PageTranslation::query()->where('page_id', $copy['id'])->value('title'))->toBe('Copy title');
});

test('refuses to edit a live page whose working copy an earlier open set holds', function () {
    $user = User::factory()->editor()->create();
    $first = writeToolsContext($user);
    $second = writeToolsContext($user);
    $article = Article::factory()->create();
    ArticleTranslation::factory()->for($article)->published()->create(['locale' => 'en', 'title' => 'Live article', 'slug' => 'live-article']);

    saveDraft(new SaveArticleDraftTool($first), ['id' => $article->id, 'title' => 'Copy title']);
    $articles = Article::query()->count();

    $output = saveDraft(new SaveArticleDraftTool($second), ['id' => $article->id, 'title' => 'Second copy']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toBe(SaveArticleDraftTool::originalHasCopyElsewhereMessage($first->set->id))
        ->and($second->set->entries()->count())->toBe(0)
        ->and(Article::query()->count())->toBe($articles);
});

test('edits a live page again once the set holding its working copy is closed', function () {
    $user = User::factory()->editor()->create();
    $first = writeToolsContext($user);
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create(['locale' => 'en', 'title' => 'Live page', 'slug' => 'live-page']);

    saveDraft(new SavePageDraftTool($first), ['id' => $page->id, 'title' => 'Copy title']);
    $first->set->forceFill(['status' => ChangeSetStatus::Discarded])->save();

    $second = writeToolsContext($user);
    $output = saveDraft(new SavePageDraftTool($second), ['id' => $page->id, 'title' => 'New copy']);

    expect($output['status'])->toBe('saved')
        ->and($second->set->entries()->sole()->after['_working_copy_of'])->toBe($page->id);
});

test('creates a contact page with a real form instead of a text body', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $output = saveDraft(new SavePageDraftTool($context), [
        'title' => 'Contact',
        'contact_form' => true,
        'form_intro' => 'Tell us what you are planning.',
    ]);

    $page = Page::query()->findOrFail($output['id']);
    $section = $page->sections()->sole();

    expect($output['status'])->toBe('saved')
        ->and($page->layout_mode)->toBe('sections')
        ->and($section->type)->toBe(HomeSectionType::Contact)
        ->and($section->enabled)->toBeTrue()
        ->and($section->content->title)->toBe('Contact')
        ->and($section->content->description)->toBe('Tell us what you are planning.');
});

test('gives a published page a form through a working copy that keeps it after publishing', function () {
    $user = User::factory()->admin()->create();
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create(['locale' => 'en', 'title' => 'Contact', 'slug' => 'contact', 'body_markdown' => 'Write to us.']);
    $context = writeToolsContext($user);

    $output = saveDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Contact', 'contact_form' => true]);

    expect($page->refresh()->layout_mode)->toBe('rich_text')
        ->and($page->sections()->count())->toBe(0);

    app(PublishChangeSet::class)->handle($context->set, $user);

    expect($output['status'])->toBe('saved')
        ->and($page->refresh()->layout_mode)->toBe('sections')
        ->and($page->sections()->sole()->type)->toBe(HomeSectionType::Contact);
});

test('refuses a text body on a page that shows sections', function () {
    $context = writeToolsContext(User::factory()->editor()->create());

    $together = saveDraft(new SavePageDraftTool($context), ['title' => 'Contact', 'contact_form' => true, 'body_markdown' => 'Write to us.']);
    $created = saveDraft(new SavePageDraftTool($context), ['title' => 'Contact', 'contact_form' => true]);
    $later = saveDraft(new SavePageDraftTool($context), ['id' => $created['id'], 'title' => 'Contact', 'body_markdown' => 'Write to us.']);

    expect($together['status'])->toBe('refused')
        ->and($later['status'])->toBe('refused')
        ->and(Page::query()->count())->toBe(1);
});
