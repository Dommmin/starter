<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Services\CreateService;
use App\Actions\Services\UpdateService;
use App\Exceptions\ChangeSetFull;
use App\Models\Service;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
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
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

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

        $slug = $this->freeSlug($arguments, $name, null);

        if ($slug === null) {
            return $this->refused(self::SLUG_TAKEN);
        }

        $service = app(ChangeRecorder::class)->create($this->context->set, fn (): Service => app(CreateService::class)->handle(
            ['name' => $name, 'description' => $description, 'slug' => $slug, 'published' => false],
            null,
            $this->context->user,
        ));

        return $this->saved($service, 'Zapisano nową, nieopublikowaną usługę.');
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

        $attributes = [];

        if (($name = $this->text($arguments, 'name')) !== null) {
            $attributes['name'] = $name;
        }

        if (($description = $this->text($arguments, 'description')) !== null) {
            $attributes['description'] = $description;
        }

        if (trim((string) ($arguments['slug'] ?? '')) !== '') {
            $slug = $this->freeSlug($arguments, (string) ($attributes['name'] ?? $service->name), $service->slug);

            if ($slug === null) {
                return $this->refused(self::SLUG_TAKEN);
            }

            $attributes['slug'] = $slug;
        }

        if ($attributes === []) {
            return $this->refused(self::NAME_REQUIRED);
        }

        app(ChangeRecorder::class)->update($this->context->set, $service, fn (): Service => app(UpdateService::class)->handle(
            $service,
            $attributes,
            $this->version($service),
            null,
            $this->context->user,
        ));

        return $this->saved($service, 'Zapisano zmiany nieopublikowanej usługi.');
    }

    /**
     * The slug to store: the requested one when it is free, otherwise one
     * derived from the name, with a number added while it is taken.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function freeSlug(array $arguments, string $name, ?string $stored): ?string
    {
        $requested = trim((string) ($arguments['slug'] ?? ''));

        if ($requested !== '') {
            return $this->slugIsFree($requested, $stored) ? $requested : null;
        }

        $base = $stored ?? (Str::slug($name) ?: 'usluga');

        if ($this->slugIsFree($base, $stored)) {
            return $base;
        }

        foreach (range(2, 50) as $number) {
            if ($this->slugIsFree("{$base}-{$number}", $stored)) {
                return "{$base}-{$number}";
            }
        }

        return null;
    }

    private function slugIsFree(string $slug, ?string $stored): bool
    {
        if ($slug === $stored) {
            return true;
        }

        return ! Service::query()->where('slug', $slug)->exists();
    }

    private function version(Service $service): string
    {
        return $service->updated_at?->toDateTimeString() ?? now()->toDateTimeString();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function text(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function saved(Service $service, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $service->id,
            'editUrl' => route('admin.services.edit', $service),
            'message' => $message,
        ]);
    }

    private function refused(string $message): string
    {
        return $this->encode([
            'status' => 'refused',
            'id' => null,
            'editUrl' => null,
            'message' => $message,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
