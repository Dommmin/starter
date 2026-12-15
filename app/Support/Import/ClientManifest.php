<?php

namespace App\Support\Import;

use App\Http\Requests\Admin\Faqs\StoreFaqRequest;
use App\Http\Requests\Admin\Projects\StoreProjectRequest;
use App\Http\Requests\Admin\Services\StoreServiceRequest;
use App\Http\Requests\Admin\Settings\UpdateSiteSettingsRequest;
use App\Support\Content\CatalogTranslationInput;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class ClientManifest
{
    /** @return array{project: string, items: list<array{kind: string, key: string, values: array<string, mixed>}>} */
    public function read(string $path): array
    {
        $file = realpath($path);
        if ($file === false || ! is_file($file) || ! is_readable($file) || filesize($file) > 1048576) {
            throw ValidationException::withMessages(['manifest' => 'Expected a readable local manifest up to 1 MiB.']);
        }

        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException) {
            throw ValidationException::withMessages(['manifest' => 'Invalid YAML.']);
        }

        $key = ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/D'];
        $rules = [
            'manifest' => ['required', 'array:version,project,business,faqs,services,projects'],
            'manifest.version' => ['required', 'integer:strict', 'in:1'],
            'manifest.project' => $key,
            'manifest.business' => ['required', 'array:name,logo'],
            'manifest.business.name' => UpdateSiteSettingsRequest::siteNameRules(),
            'manifest.business.logo' => ['sometimes', 'required', 'string', 'max:255'],
            'manifest.faqs' => ['sometimes', 'array', 'list', 'max:200'],
            'manifest.faqs.*' => ['required', 'array:key,question,answer,locale,position,published'],
            'manifest.faqs.*.key' => [...$key, 'distinct:strict'],
        ];
        foreach (StoreFaqRequest::fieldRules() as $field => $fieldRules) {
            $rules['manifest.faqs.*.'.$field] = $fieldRules;
        }
        $rules += self::catalogRules($key);
        Validator::make(['manifest' => $data], $rules)->validate();
        $items = [['kind' => 'brand', 'key' => 'site', 'values' => ['site_name' => trim($data['business']['name'])]]];
        if (isset($data['business']['logo'])) {
            $items[] = ['kind' => 'logo', 'key' => 'site', 'values' => ['checksum' => $this->imageChecksum($file, $data['business']['logo'], 'business.logo')]];
        }
        foreach ($data['faqs'] ?? [] as $faq) {
            $items[] = ['kind' => 'faq', 'key' => $faq['key'], 'values' => [
                'question' => $faq['question'], 'answer' => $faq['answer'], 'locale' => $faq['locale'] ?? null,
                'position' => isset($faq['position']) ? (int) $faq['position'] : null, 'published' => (bool) $faq['published'],
            ]];
        }

        foreach ($data['services'] ?? [] as $service) {
            $items[] = ['kind' => 'service', 'key' => $service['key'], 'values' => [
                'name' => $service['name'], 'description' => $service['description'],
                'slug' => $service['slug'] ?? $service['key'], 'published' => (bool) $service['published'],
                'cover' => isset($service['cover']) ? $this->imageChecksum($file, $service['cover'], 'services.'.$service['key'].'.cover') : null,
                ...self::translationValues($service, ['name', 'description']),
            ]];
        }
        foreach ($data['projects'] ?? [] as $project) {
            $items[] = ['kind' => 'project', 'key' => $project['key'], 'values' => [
                'name' => $project['name'], 'problem' => $project['problem'], 'solution' => $project['solution'], 'outcome' => $project['outcome'],
                'slug' => $project['slug'] ?? $project['key'], 'published' => (bool) $project['published'],
                'cover' => isset($project['cover']) ? $this->imageChecksum($file, $project['cover'], 'projects.'.$project['key'].'.cover') : null,
                'services' => array_values(array_unique($project['services'] ?? [])),
                ...self::translationValues($project, ['name', 'problem', 'solution', 'outcome']),
            ]];
        }

        foreach (['service' => 'services', 'project' => 'projects'] as $kind => $block) {
            $slugs = array_column(array_filter($items, fn (array $item): bool => $item['kind'] === $kind), 'values');
            $slugs = array_column($slugs, 'slug');
            foreach (CatalogTranslationInput::locales() as $locale) {
                $slugs = [...$slugs, ...array_map(fn (array $values): string => $locale.'/'.$values['translations'][$locale]['slug'], array_filter(array_column(array_filter($items, fn (array $item): bool => $item['kind'] === $kind), 'values'), fn (array $values): bool => isset($values['translations'][$locale])))];
            }
            if (count($slugs) !== count(array_unique($slugs))) {
                throw ValidationException::withMessages(['manifest.'.$block => 'Two items resolve to the same slug (a missing slug defaults to the key).']);
            }
        }

        return ['project' => $data['project'], 'items' => $items];
    }

    /**
     * Rules of the services and projects blocks. Field rules come from the
     * admin requests, minus the slug uniqueness (a repeat import owns its
     * slugs) and the media id (the package refers to a file, not an id).
     *
     * @param  list<string>  $key
     * @return array<string, list<mixed>>
     */
    private static function catalogRules(array $key): array
    {
        $slug = ['sometimes', 'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'];
        $cover = ['sometimes', 'required', 'string', 'max:255'];
        $rules = [
            'manifest.services' => ['sometimes', 'array', 'list', 'max:100'],
            'manifest.services.*' => ['required', 'array:key,name,description,slug,published,cover,translations'],
            'manifest.services.*.key' => [...$key, 'distinct:strict'],
            'manifest.services.*.slug' => [...$slug, 'distinct:strict'],
            'manifest.services.*.cover' => $cover,
            'manifest.projects' => ['sometimes', 'array', 'list', 'max:100'],
            'manifest.projects.*' => ['required', 'array:key,name,problem,solution,outcome,slug,published,cover,services,translations'],
            'manifest.projects.*.key' => [...$key, 'distinct:strict'],
            'manifest.projects.*.slug' => [...$slug, 'distinct:strict'],
            'manifest.projects.*.cover' => $cover,
            'manifest.projects.*.services' => ['sometimes', 'array', 'list', 'max:100'],
            ...self::translationRules('manifest.services.*', ['name', 'description']),
            ...self::translationRules('manifest.projects.*', ['name', 'problem', 'solution', 'outcome']),
            'manifest.projects.*.services.*' => ['required', 'string', 'in_array:manifest.services.*.key'],
        ];
        foreach (Arr::only(StoreServiceRequest::fieldRules(), ['name', 'description', 'published']) as $field => $fieldRules) {
            $rules['manifest.services.*.'.$field] = $fieldRules;
        }
        foreach (Arr::only(StoreProjectRequest::fieldRules(), ['name', 'problem', 'solution', 'outcome', 'published']) as $field => $fieldRules) {
            $rules['manifest.projects.*.'.$field] = $fieldRules;
        }

        // Version 1 of the package keeps the three story fields required,
        // although the panel no longer does.
        foreach (['problem', 'solution', 'outcome'] as $field) {
            $rules['manifest.projects.*.'.$field] = ['required', 'string', 'max:20000'];
        }

        return $rules;
    }

    /**
     * The `translations` value of an item: null when the package has no such
     * field, which leaves the stored translations alone (a missing record is
     * not consent to delete); `translations: {}` removes them.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $fields
     * @return array{translations: array<string, array<string, string>>|null}
     */
    private static function translationValues(array $item, array $fields): array
    {
        return ['translations' => array_key_exists('translations', $item) ? self::translations($item, $fields) : null];
    }

    /**
     * Translations of an item in the stored shape: by language code, with
     * the text fields and a slug (a missing one defaults to the item key).
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $fields
     * @return array<string, array<string, string>>
     */
    private static function translations(array $item, array $fields): array
    {
        $translations = [];

        foreach ($item['translations'] ?? [] as $locale => $entry) {
            $translations[$locale] = [];
            foreach ($fields as $field) {
                $translations[$locale][$field] = $entry[$field];
            }
            $translations[$locale]['slug'] = $entry['slug'] ?? $item['key'];
        }
        ksort($translations);

        return $translations;
    }

    /**
     * Rules of the optional `translations` map of a services/projects item:
     * only public languages other than the default one, with the same text
     * rules as the admin form.
     *
     * @param  list<string>  $fields
     * @return array<string, list<mixed>>
     */
    private static function translationRules(string $prefix, array $fields): array
    {
        $locales = CatalogTranslationInput::locales();
        $fieldRules = $prefix === 'manifest.services.*' ? StoreServiceRequest::fieldRules() : StoreProjectRequest::fieldRules();
        $rules = [$prefix.'.translations' => $locales === [] ? ['sometimes', 'array', 'max:0'] : ['sometimes', 'array:'.implode(',', $locales)]];

        foreach ($locales as $locale) {
            $base = $prefix.'.translations.'.$locale;
            $rules[$base] = ['sometimes', 'required', 'array:'.implode(',', [...$fields, 'slug'])];
            foreach ($fields as $field) {
                $rules[$base.'.'.$field] = ['sometimes', 'required', ...array_filter($fieldRules[$field], 'is_string')];
            }
            $rules[$base.'.slug'] = ['sometimes', 'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'];
        }

        return $rules;
    }

    /**
     * SHA-256 of an image that lives inside the package. The file must be a
     * readable image within the upload limit and must not leave the package
     * through an absolute path, a drive, a backslash or a symlink.
     */
    private function imageChecksum(string $manifestFile, string $relative, string $field): string
    {
        $root = dirname($manifestFile).DIRECTORY_SEPARATOR;
        $asset = realpath($root.$relative);
        if (str_starts_with($relative, '/') || str_contains($relative, ':') || str_contains($relative, '\\') || $asset === false || ! str_starts_with($asset, $root) || ! is_file($asset) || ! is_readable($asset) || filesize($asset) > (int) config('media.max_upload_kb') * 1024) {
            throw ValidationException::withMessages([$field => 'Expected an image inside the package.']);
        }

        return hash_file('sha256', $asset) ?: throw ValidationException::withMessages([$field => 'Expected an image inside the package.']);
    }
}
