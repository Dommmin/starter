<?php

namespace App\Support\Permissions;

use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ContactForm;
use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Records of another section that an editor offers as a target (a page of a
 * menu item, a service of a project). The list of choices and the check of
 * the submitted value read the same query, so nothing outside the list can
 * be saved:
 *
 * - whoever may list the section chooses from every record,
 * - others choose from what visitors already see, plus the records selected
 *   now; media are public nowhere as a list, so of them only the selected
 *   one stays,
 * - contact forms are the exception: whoever may change the edited record
 *   chooses from all of them,
 * - without the right to change the edited record only the selected ones stay.
 *
 * @template TModel of Model
 */
final readonly class OfferedTargets
{
    /**
     * @param  Closure(): Builder<TModel>  $records
     * @param  (Closure(Builder<TModel>): mixed)|null  $visible  Limits the query to what visitors see; null when they see no list.
     * @param  list<int|string>  $selected
     */
    private function __construct(
        private Closure $records,
        private string $key,
        private ?Closure $visible,
        private bool $seesAll,
        private array $selected,
        private bool $editable,
    ) {}

    /**
     * @param  list<int|string>  $selected
     * @return self<PageTranslation>
     */
    public static function pages(?User $user, string $locale, array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => PageTranslation::query()->where('locale', $locale),
            'page_id',
            fn (Builder $query): Builder => $query->published(),
            $user?->can('viewAny', Page::class) ?? false,
            $selected,
            $editable,
        );
    }

    /**
     * @param  list<int|string>  $selected
     * @return self<ArticleTranslation>
     */
    public static function articles(?User $user, string $locale, array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => ArticleTranslation::query()->where('locale', $locale),
            'article_id',
            fn (Builder $query): Builder => $query->published(),
            $user?->can('viewAny', Article::class) ?? false,
            $selected,
            $editable,
        );
    }

    /**
     * @param  list<int|string>  $selected
     * @return self<Project>
     */
    public static function projects(?User $user, array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => Project::query(),
            'id',
            fn (Builder $query): Builder => $query->where('published', true),
            $user?->can('viewAny', Project::class) ?? false,
            $selected,
            $editable,
        );
    }

    /**
     * @param  list<int|string>  $selected
     * @return self<Service>
     */
    public static function services(?User $user, array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => Service::query(),
            'id',
            fn (Builder $query): Builder => $query->where('published', true),
            $user?->can('viewAny', Service::class) ?? false,
            $selected,
            $editable,
        );
    }

    /**
     * A tag has no status: visitors see the tags of published articles.
     *
     * @param  list<int|string>  $selected
     * @return self<Tag>
     */
    public static function tags(?User $user, array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => Tag::query(),
            'id',
            fn (Builder $query): Builder => $query->whereHas(
                'articles.translations',
                fn (Builder $translations): Builder => $translations->published(),
            ),
            $user?->can('viewAny', Tag::class) ?? false,
            $selected,
            $editable,
        );
    }

    /**
     * Only enabled materials are ever offered; each has a public page.
     *
     * @param  list<int|string>  $selected
     * @return self<LeadMagnet>
     */
    public static function leadMagnets(array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => LeadMagnet::query()->where('enabled', true),
            'id',
            fn (Builder $query): Builder => $query,
            true,
            $selected,
            $editable,
        );
    }

    /**
     * Every form for whoever may change the section: the built-in editor has
     * no right to list contact forms and chooses one by its name.
     *
     * @param  list<int|string>  $selected
     * @return self<ContactForm>
     */
    public static function contactForms(array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => ContactForm::query(),
            'key',
            null,
            true,
            $selected,
            $editable,
        );
    }

    /**
     * @param  list<int|string>  $selected
     * @return self<MediaAsset>
     */
    public static function media(?User $user, array $selected, bool $editable = true): self
    {
        return new self(
            fn (): Builder => MediaAsset::query(),
            'id',
            null,
            $user?->can('viewAny', MediaAsset::class) ?? false,
            $selected,
            $editable,
        );
    }

    /**
     * The records to offer.
     *
     * @return Builder<TModel>
     */
    public function query(): Builder
    {
        $query = ($this->records)();

        if ($this->editable && $this->seesAll) {
            return $query;
        }

        return $query->where(function (Builder $offered): void {
            $offered->whereIn($this->key, $this->selected);

            if ($this->editable && $this->visible !== null) {
                $offered->orWhere(function (Builder $visible): void {
                    ($this->visible)($visible);
                });
            }
        });
    }

    /**
     * Validation of a submitted target, next to the `exists` rule of the
     * field. The value selected now always passes.
     *
     * @return Closure(string, mixed, Closure): void
     */
    public function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->seesAll || ! is_scalar($value) || in_array((string) $value, array_map(strval(...), $this->selected), true)) {
                return;
            }

            if ($this->visible === null || ! $this->query()->where($this->key, $value)->exists()) {
                $fail('validation.exists')->translate();
            }
        };
    }
}
