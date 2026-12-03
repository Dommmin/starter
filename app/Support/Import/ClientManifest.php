<?php

namespace App\Support\Import;

use App\Http\Requests\Admin\Faqs\StoreFaqRequest;
use App\Http\Requests\Admin\Settings\UpdateSiteSettingsRequest;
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
            'manifest' => ['required', 'array:version,project,business,faqs'],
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
        Validator::make(['manifest' => $data], $rules)->validate();
        $items = [['kind' => 'brand', 'key' => 'site', 'values' => ['site_name' => trim($data['business']['name'])]]];
        if (isset($data['business']['logo'])) {
            $relative = $data['business']['logo'];
            $root = dirname($file).DIRECTORY_SEPARATOR;
            $asset = realpath($root.$relative);
            if (str_starts_with($relative, '/') || str_contains($relative, ':') || str_contains($relative, '\\') || $asset === false || ! str_starts_with($asset, $root) || ! is_file($asset) || ! is_readable($asset) || filesize($asset) > (int) config('media.max_upload_kb') * 1024) {
                throw ValidationException::withMessages(['business.logo' => 'Expected an image inside the package.']);
            }
            $items[] = ['kind' => 'logo', 'key' => 'site', 'values' => ['checksum' => hash_file('sha256', $asset)]];
        }
        foreach ($data['faqs'] ?? [] as $faq) {
            $items[] = ['kind' => 'faq', 'key' => $faq['key'], 'values' => [
                'question' => $faq['question'], 'answer' => $faq['answer'], 'locale' => $faq['locale'] ?? null,
                'position' => isset($faq['position']) ? (int) $faq['position'] : null, 'published' => (bool) $faq['published'],
            ]];
        }

        return ['project' => $data['project'], 'items' => $items];
    }
}
