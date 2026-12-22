<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Services\CreateService;
use App\Actions\Services\UpdateService;
use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\Services\StoreServiceRequest;
use App\Models\Service;
use App\Services\ChangeLog\ChangeRecorder;
use App\Support\Content\CatalogTranslationInput;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Saves the texts of one service in the change set of the message. A new
 * service is created unpublished; an existing one is only changed while it
 * is unpublished, because a published service has no working copy.
 */
final class SaveServiceDraftTool implements Tool
{
    use RespondsWithChatResult, ValidatesChatInput;

    public const string NAME_REQUIRED = 'Nazwa i opis usługi są wymagane.';

    public const string PUBLISHED = 'Odmowa: usługa jest opublikowana. Ukryj ją albo zmień ją ręcznie.';

    public const string SLUG_TAKEN = 'Podany slug jest już zajęty.';

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves the texts of one service. Without an id a new unpublished service is created; '
            .'with an id an unpublished service is changed. A published service is refused: hide it first or edit it by hand.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $arguments = $request->all();
        $id = isset($arguments['id']) && $arguments['id'] !== '' ? (int) $arguments['id'] : null;

        try {
            return $id === null ? $this->create($arguments) : $this->change($id, $arguments);
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
        } catch (ChangeSetClosed) {
            return $this->refused(self::CLOSED);
        } catch (ValidationException $exception) {
            return $this->refused($exception->validator->errors()->first());
        }
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()
                ->description('Id of the service to change; leave it out to create a new unpublished service.'),
            'name' => $schema->string()
                ->description('Name of the service.')
                ->required(),
            'description' => $schema->string()
                ->description('Short description of the service.')
                ->required(),
            'slug' => $schema->string()
                ->description('Address of the service; derived from the name when left out.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function create(array $arguments): string
    {
        if (($denied = $this->context->authorize('create', Service::class)) !== null) {
            return $this->refused($denied);
        }

        $name = $this->text($arguments, 'name');
        $description = $this->text($arguments, 'description');

        if ($name === null || $description === null) {
            return $this->refused(self::NAME_REQUIRED);
        }

        $slug = $this->freeSlug($arguments, $name, null, fn (string $slug): bool => $this->slugIsFree($slug), 'usluga');

        if ($slug === null) {
            return $this->refused(self::SLUG_TAKEN);
        }

        $input = [
            'name' => $name,
            'description' => $description,
            'slug' => $slug,
            'published' => false,
            'body' => null,
            'cover_media_id' => null,
            'seo_title' => null,
            'seo_description' => null,
            'noindex' => false,
            'og_image_media_id' => null,
        ];

        if (($error = $this->firstError($input, StoreServiceRequest::fieldRules(null))) !== null) {
            return $this->refused($error);
        }

        if (($error = $this->translationSlugError(null, $slug)) !== null) {
            return $this->refused($error);
        }

        $service = app(ChangeRecorder::class)->create($this->context->set, fn (): Service => app(CreateService::class)->handle(
            $input,
            null,
            $this->context->user,
        ));

        return $this->saved($service, 'admin.services.edit', $this->withUnverifiedWarning($this->context, 'Zapisano nową, nieopublikowaną usługę.', $arguments));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function change(int $id, array $arguments): string
    {
        $service = Service::query()->find($id);

        if ($service === null) {
            return $this->refused(self::NOT_FOUND);
        }

        if (($denied = $this->context->authorize('update', $service)) !== null) {
            return $this->refused($denied);
        }

        if ($service->published) {
            return $this->refused(self::PUBLISHED);
        }

        $existing = $this->storedText($service);

        $name = $this->text($arguments, 'name');
        $description = $this->text($arguments, 'description');
        $requested = trim((string) ($arguments['slug'] ?? ''));

        if ($name === null && $description === null && $requested === '') {
            return $this->refused(self::NAME_REQUIRED);
        }

        $slug = $requested === ''
            ? $service->slug
            : $this->freeSlug($arguments, (string) ($name ?? $service->name), $service->slug, fn (string $slug): bool => $this->slugIsFree($slug), 'usluga');

        if ($slug === null) {
            return $this->refused(self::SLUG_TAKEN);
        }

        // Everything the form validates is sent back, so a stored value is
        // never dropped and the rules see the whole record.
        $input = [
            'name' => $name ?? $service->name,
            'description' => $description ?? $service->description,
            'slug' => $slug,
            'published' => false,
            'body' => $service->body,
            'cover_media_id' => $service->cover_media_id,
            'seo_title' => $service->seo_title,
            'seo_description' => $service->seo_description,
            'noindex' => $service->noindex,
            'og_image_media_id' => $service->og_image_media_id,
        ];

        if (($error = $this->firstError($input, StoreServiceRequest::fieldRules($service))) !== null) {
            return $this->refused($error);
        }

        if (($error = $this->translationSlugError($service, $slug)) !== null) {
            return $this->refused($error);
        }

        app(ChangeRecorder::class)->update($this->context->set, $service, fn (): Service => app(UpdateService::class)->handle(
            $service,
            $input,
            $this->version($service),
            null,
            $this->context->user,
        ));

        return $this->saved($service, 'admin.services.edit', $this->withUnverifiedWarning($this->context, 'Zapisano zmiany nieopublikowanej usługi.', $arguments, $existing));
    }

    /**
     * The slug of the record must also be free among the other-language
     * versions of the message language; the rules are the ones of the form.
     */
    private function translationSlugError(?Service $service, string $slug): ?string
    {
        if (! in_array($this->context->locale, CatalogTranslationInput::locales(), true)) {
            return null;
        }

        return $this->firstError(
            ['translations' => [$this->context->locale => ['slug' => $slug]]],
            StoreServiceRequest::translationRules($service),
        );
    }

    private function slugIsFree(string $slug): bool
    {
        return ! Service::query()->where('slug', $slug)->exists();
    }
}
