<?php

namespace Database\Seeders\Demo;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\ContactFieldType;
use App\Enums\HomeSectionType;
use App\Enums\MediaStatus;
use App\Enums\MenuLocation;
use App\Enums\PublicationStatus;
use App\Models\ContactForm;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Service;
use App\Services\Localization\LocalizationConfig;
use Database\Seeders\DemoMediaSeeder;
use Illuminate\Database\Seeder;
use LogicException;
use Spatie\LaravelData\Data;

/**
 * Base of the demo sets (config('demo.seeders')): how a set writes services,
 * projects, pages, home sections, menus and images. A set adds only its
 * content. Every method is idempotent: an existing record is kept as edited.
 *
 * Content is given per language. The version in the default language of the
 * installation becomes the record, the others its translations, so one set
 * serves an English-first and a Polish-first installation.
 */
abstract class DemoSetSeeder extends Seeder
{
    /**
     * Languages the set has content in.
     *
     * @return non-empty-list<string>
     */
    abstract protected function locales(): array;

    /**
     * Images of the set: file name and size of the placeholder, alt text per
     * language. The photo is `{demo.images_path}/{set}/{file}`.
     *
     * @return array<string, array{uuid: string, file: string, width: int, height: int, color: string, alt: array<string, string>}>
     */
    protected function images(): array
    {
        return [];
    }

    /** Language stored in the record itself. */
    protected function recordLocale(): string
    {
        $default = app(LocalizationConfig::class)->getPublicDefault();

        return in_array($default, $this->locales(), true) ? $default : $this->locales()[0];
    }

    /** Link to the offer (config('demo.offer_url')) that names the set, or null without an address. */
    protected function offerUrl(string $set): ?string
    {
        $address = config('demo.offer_url');

        if (! is_string($address) || $address === '') {
            return null;
        }

        return $address.(str_contains($address, '?') ? '&' : '?').http_build_query([
            'utm_source' => 'demo',
            'utm_campaign' => $set,
        ]);
    }

    /** Create the images of the set with their variants at once. */
    protected function seedImages(string $set): void
    {
        $definitions = [];
        foreach ($this->images() as $key => $image) {
            $definitions[$key] = [
                'uuid' => $image['uuid'],
                'name' => $image['file'],
                'mime' => 'image/jpeg',
                'width' => $image['width'],
                'height' => $image['height'],
                'color' => $image['color'],
                // One alt per asset: the language of the record. Rich text carries its own.
                'alt' => $image['alt'][$this->recordLocale()],
                'status' => MediaStatus::Clean,
            ];
        }

        (new DemoMediaSeeder)->run(
            app(RecordAuditEvent::class),
            sync: true,
            definitions: $definitions,
            directory: config('demo.images_path').'/'.$set,
        );
    }

    protected function imageId(string $key): ?int
    {
        $id = MediaAsset::query()->where('uuid', $this->images()[$key]['uuid'])->value('id');

        return is_int($id) ? $id : null;
    }

    /**
     * A contact form with its fields in the given order. Recognised by its
     * key: an existing form is left as the administrator changed it.
     *
     * @param  array<string, string>  $title  Keyed by language.
     * @param  list<array{key: string, type: ContactFieldType, required: bool, label: array<string, string>, options: list<array{value: string, label: array<string, string>}>|null}>  $fields
     */
    protected function contactForm(string $key, array $title, array $fields): void
    {
        if (ContactForm::query()->where('key', $key)->exists()) {
            return;
        }

        $form = ContactForm::query()->create(['key' => $key, 'title' => $title, 'enabled' => true]);

        foreach ($fields as $position => $field) {
            $form->fields()->create([...$field, 'position' => $position]);
        }
    }

    /**
     * Published questions of one language, numbered from 1 in the given
     * order. A question already present in its language is kept as edited.
     *
     * @param  list<array{0: string, 1: string}>  $items  Question and answer, in display order.
     */
    protected function faqs(string $locale, array $items): void
    {
        foreach ($items as $index => [$question, $answer]) {
            Faq::query()->firstOrCreate(
                ['locale' => $locale, 'question' => $question],
                ['answer' => $answer, 'published' => true, 'position' => $index + 1],
            );
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $versions  Field values by language, `slug` included. `body` is rich text (RichText::doc()).
     */
    protected function service(int $position, array $versions, ?int $coverId = null): Service
    {
        $record = $versions[$this->recordLocale()] ?? throw new LogicException('A service of a demo set needs a version in the default language.');
        $service = Service::query()->firstOrCreate(['slug' => $record['slug']], [...$record, 'published' => true, 'cover_media_id' => $coverId]);

        if ($service->wasRecentlyCreated) {
            $service->forceFill(['position' => $position])->save();
        }

        foreach ($this->translationsOf($versions) as $locale => $values) {
            $service->translations()->firstOrCreate(['locale' => $locale], $values);
        }

        return $service;
    }

    /**
     * A project without a version in the default language is left out: the
     * record itself holds that language.
     *
     * @param  array<string, array<string, mixed>>  $versions  Field values by language, `slug` included.
     * @param  list<Service>  $services
     */
    protected function project(int $position, array $versions, array $services, ?int $coverId = null, bool $published = true): ?Project
    {
        $record = $versions[$this->recordLocale()] ?? null;

        if ($record === null) {
            return null;
        }

        $project = Project::query()->firstOrCreate(['slug' => $record['slug']], [
            ...$record,
            'published' => $published,
            'cover_media_id' => $coverId,
        ]);

        if ($project->wasRecentlyCreated) {
            $project->forceFill(['position' => $position])->save();
            $project->services()->sync(array_map(fn (Service $service): int => $service->id, $services));
        }

        foreach ($this->translationsOf($versions) as $locale => $values) {
            $project->translations()->firstOrCreate(['locale' => $locale], $values);
        }

        return $project;
    }

    /**
     * A published page built from sections.
     *
     * @param  array<string, array{title: string, slug: string, description: string, sections: list<array{0: HomeSectionType, 1: Data}>}>  $versions
     */
    protected function page(array $versions): Page
    {
        $existing = PageTranslation::query()->whereIn('slug', array_column($versions, 'slug'))->first();

        if ($existing !== null) {
            return $existing->page;
        }

        $page = Page::query()->create(['layout_mode' => 'sections']);

        foreach ($versions as $locale => $version) {
            $page->translations()->create([
                'locale' => $locale,
                'title' => $version['title'],
                'slug' => $version['slug'],
                'meta_description' => $version['description'],
                'body' => RichText::doc(RichText::paragraph($version['description'])),
                'status' => PublicationStatus::Published,
                'published_at' => now(),
            ]);

            foreach ($version['sections'] as $index => [$type, $content]) {
                $page->sections()->create([
                    'locale' => $locale,
                    'type' => $type,
                    'position' => $index + 1,
                    'enabled' => true,
                    'content' => $content,
                ]);
            }
        }

        return $page;
    }

    /**
     * Enabled home sections in the given order; DatabaseSeeder adds the
     * other types disabled.
     *
     * @param  list<array{0: HomeSectionType, 1: Data}>  $sections
     */
    protected function homeSections(string $locale, array $sections): void
    {
        foreach ($sections as $index => [$type, $content]) {
            HomeSection::query()->firstOrCreate(
                ['locale' => $locale, 'type' => $type],
                ['position' => $index + 1, 'enabled' => true, 'content' => $content],
            );
        }
    }

    /**
     * A menu that already has an item is left untouched (the same rule as
     * NavigationMenuSeeder).
     *
     * @param  list<array<string, mixed>>  $items
     */
    protected function menu(MenuLocation $location, string $locale, array $items): void
    {
        if (MenuItem::query()->where('location', $location->value)->where('locale', $locale)->exists()) {
            return;
        }

        foreach ($items as $index => $attributes) {
            MenuItem::query()->create([...$attributes, 'location' => $location, 'locale' => $locale, 'position' => $index + 1]);
        }
    }

    /**
     * @template TValues of array<string, mixed>
     *
     * @param  array<string, TValues>  $versions
     * @return array<string, TValues>
     */
    private function translationsOf(array $versions): array
    {
        return array_diff_key($versions, [$this->recordLocale() => true]);
    }
}
