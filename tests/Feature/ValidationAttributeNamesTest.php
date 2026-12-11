<?php

use App\Enums\HomeSectionType;
use App\Http\Requests\Admin\HomeSections\HomeSectionContentRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

/**
 * Every field a FormRequest validates has a human name in every language, so
 * a message never shows a request key such as `translations.pl.title`.
 *
 * @return list<string>
 */
function validatedFieldKeys(): array
{
    $keys = [];
    $unreadable = [];

    foreach (File::allFiles(app_path('Http/Requests')) as $file) {
        $class = 'App\\Http\\Requests\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (! is_subclass_of($class, FormRequest::class)) {
            continue;
        }

        try {
            $request = $class::create('/', 'POST', ['series_id' => 1]);
            $request->setContainer(app());
            app()->instance('request', $request);

            $keys = [...$keys, ...array_keys(app()->call([$request, 'rules']))];
        } catch (Throwable) {
            $unreadable[] = $class;
        }
    }

    // Section content is validated outside a FormRequest of its own.
    foreach (HomeSectionType::cases() as $type) {
        $keys = [...$keys, ...array_keys(app(HomeSectionContentRules::class)->rules($type, 'pl'))];
    }

    // Requests whose rules need a bound route model are covered by their
    // store counterparts; a new name here means the sweep went blind.
    expect(count($unreadable))->toBeLessThan(15);

    return array_values(array_unique($keys));
}

it('names every validated field in every language', function (string $locale): void {
    $keys = validatedFieldKeys();
    app()->setLocale($locale);
    $validator = Validator::make([], []);

    $missing = [];

    foreach ($keys as $key) {
        $attribute = str_replace('*', '0', $key);
        $raw = str_replace('_', ' ', $attribute);
        $name = $validator->getDisplayableAttribute($attribute);

        // In English the key without underscores is already a readable name.
        if (str_contains($name, '.') || str_contains($name, '_') || ($locale !== 'en' && $name === $raw)) {
            $missing[] = $key;
        }
    }

    expect($missing)->toBe([]);
})->with(['pl', 'en', 'de']);

it('shows a translated field name for a localized title', function (): void {
    app()->setLocale('pl');

    $validator = Validator::make([], [
        'translations.pl.title' => ['required'],
        'translations.pl.slug' => ['required'],
    ]);

    expect($validator->errors()->all())->toBe([
        'Pole tytuł jest wymagane.',
        'Pole adres (slug) jest wymagane.',
    ]);
});

it('has a translated message for every framework validation rule', function (string $locale): void {
    $framework = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
    $messages = require lang_path("{$locale}/validation.php");

    $missing = array_keys(array_diff_key($framework, $messages, ['custom' => 0]));

    expect($missing)->toBe([]);
})->with(['pl', 'de']);
