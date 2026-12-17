# PR 6 — treść realizacji i opcjonalne pola problem / rozwiązanie / rezultat

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), sekcja „Treść realizacji (PR 6, D2)".

**Zgoda na migrację:** decyzja D2 zaakceptowana przez właściciela 15 grudnia 2026 — dokładnie w zakresie opisanym w części A, krok A2. Każda inna zmiana schematu wymaga nowej zgody.

Kod w tym planie to wzorzec napisany na podstawie odczytu repozytorium. **Nie był uruchamiany.** Każdy krok zaczyna się od testu.

## Problem

- Formularz realizacji wymaga trzech pól: problem, rozwiązanie, rezultat ([StoreProjectRequest](../../../app/Http/Requests/Admin/Projects/StoreProjectRequest.php), reguły `required`). Nie każda branża opisuje pracę w ten sposób.
- Realizacja nie ma treści: [kontroler](../../../app/Http/Controllers/Content/PublicProjectController.php) zawsze zwraca `bodyHtml: null`, choć ekran publiczny już umie ją wyświetlić.

## Wynik końcowy

- Realizacja i każde jej tłumaczenie mają opcjonalną treść `body` — dokument edytora rich text (ten sam format co strony i artykuły, z obrazami i galerią z DAM).
- Pola problem, rozwiązanie i rezultat są opcjonalne. Stare rekordy działają bez zmian.
- Strona publiczna pokazuje treść w języku strony; nagłówki pustych pól nie są wyświetlane (ekran już to robi).
- Manifest v1 się nie zmienia: nadal wymaga trzech pól i nie zna `body`.
- Panel: trzy pola przestają być wymagane (część A) i pojawia się edytor treści dla każdego języka (część B).

## Podział na dwie części

| Część | Zakres | Ryzyko |
| --- | --- | --- |
| **A** | migracja, modele, walidacja, strona publiczna, zgodność importu, zniesienie wymagalności w formularzu | średnie (migracja), kod prosty |
| **B** | edytor treści w formularzu realizacji w panelu | **najwyższe w całym planie**: typy TypeScript z kluczami dynamicznymi, niesprawdzone kompilacją |

Część A jest kompletna i bezpieczna sama: formularz, który nie wysyła `body`, nie nadpisuje zapisanej treści. Zrób A, uruchom wszystkie kontrole, zrób commit. Dopiero potem B, w osobnym commicie. **Jeśli w części B kontrola typów jest czerwona po dwóch próbach, cofnij niezacommitowane zmiany części B w plikach TSX/TS (nie commit części A), zgłoś błąd i zakończ na części A.**

## Czego NIE robić

- Nie dodawaj innych kolumn ani tabel (galeria zdjęć, parametry, pary etykieta–wartość — wszystko to idzie przez treść).
- Nie zmieniaj istniejących migracji. Jedna nowa migracja.
- Nie zmieniaj manifestu v1: żadnego nowego klucza, żadnej zmiany reguł paczki.
- Nie zmieniaj fabryk (`ProjectFactory`, `ProjectTranslationFactory`) — nadal wypełniają trzy pola.
- Nie zmieniaj prymitywów design systemu ani `RichTextRenderer`.
- Nie dodawaj `body` do `toSearchableArray()` (silnik wyszukiwania pracuje na kolumnach; kolumna JSON to osobny temat).
- Nie uruchamiaj `migrate:fresh`, `migrate:rollback`, `db:seed` ani `demo:reset` na lokalnej bazie. Testy mają własną bazę.
- Nie edytuj ręcznie `resources/js/types/generated.d.ts`.

## Gałąź

```bash
git fetch origin
```

```bash
git switch -c feat/project-body origin/develop
```

---

# Część A — dane, walidacja, strona publiczna

## Pliki części A

| Plik | Zmiana |
| --- | --- |
| `database/migrations/<data>_add_body_and_optional_story_to_projects.php` | nowy |
| `app/Models/Project.php`, `app/Models/ProjectTranslation.php` | `body`, typy w PHPDoc |
| `app/Http/Requests/Admin/Projects/StoreProjectRequest.php` | reguły, sanityzacja |
| `app/Http/Requests/Admin/Projects/UpdateProjectRequest.php` | sanityzacja |
| `app/Data/Admin/Projects/ProjectTranslationFormData.php` | trzy pola `?string` |
| `app/Http/Controllers/Content/PublicProjectController.php` | `bodyHtml`, opis SEO |
| `app/Support/Import/ClientManifest.php` | v1 nadal wymaga trzech pól |
| `resources/js/pages/admin/projects/form.tsx` | trzy pola niewymagane |
| `resources/js/types/generated.d.ts` | generowany |
| `tests/Feature/Admin/ProjectCrudTest.php` | 1 zmieniony, 3 nowe |
| `tests/Feature/Content/PublicProjectTest.php` | 2 nowe |
| `tests/Feature/Console/ClientManifestTest.php` | 1 nowy |

## A1. Testy (najpierw)

### `tests/Feature/Admin/ProjectCrudTest.php`

**Zmiana istniejącego testu** (jedyna dozwolona; wynika wprost z decyzji D2 — opisz ją w PR). W teście „store validates required fields and creates nothing" zamień:

```php
        ->assertSessionHasErrors(['name', 'problem', 'solution', 'outcome', 'slug', 'published']);
```

na:

```php
        ->assertSessionHasErrors(['name', 'slug', 'published'])
        ->assertSessionDoesntHaveErrors(['problem', 'solution', 'outcome']);
```

Dopisz na końcu pliku:

```php
/**
 * A minimal rich text document with one paragraph.
 *
 * @return array<string, mixed>
 */
function projectBody(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

test('an editor creates a project with a body and without the story fields', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload([
        'problem' => null, 'solution' => null, 'outcome' => null, 'body' => projectBody('Hello'),
    ]))->assertSessionHasNoErrors();

    $project = Project::query()->sole();
    expect($project->problem)->toBeNull()
        ->and($project->solution)->toBeNull()
        ->and($project->outcome)->toBeNull()
        ->and($project->body['content'][0]['content'][0]['text'] ?? null)->toBe('Hello');
});

test('a body outside the closed schema is rejected and nothing is stored', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.projects.store'), projectPayload([
        'body' => ['type' => 'doc', 'content' => [['type' => 'script']]],
    ]))->assertSessionHasErrors(['body']);

    expect(Project::query()->count())->toBe(0);
});

test('an update that does not send the body keeps the stored one', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create(['body' => projectBody('Keep me')]);

    $this->actingAs($admin)->put(route('admin.projects.update', $project), projectPayload([
        'updated_at' => $project->updated_at?->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($project->fresh()?->body['content'][0]['content'][0]['text'] ?? null)->toBe('Keep me');
});
```

### `tests/Feature/Content/PublicProjectTest.php`

Dodaj import `App\Models\MediaAsset`, jeśli go brak. Dopisz na końcu:

```php
test('the detail renders the body of the page language and no empty story fields', function () {
    $paragraph = fn (string $text): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    $project = Project::factory()->create([
        'published' => true, 'slug' => 'loft', 'problem' => null, 'solution' => null, 'outcome' => null, 'body' => $paragraph('English body'),
    ]);
    ProjectTranslation::factory()->for($project)->create([
        'locale' => 'pl', 'slug' => 'poddasze', 'problem' => null, 'solution' => null, 'outcome' => null, 'body' => $paragraph('Polska treść'),
    ]);

    $this->get('/projects/loft')->assertOk()->assertInertia(fn ($page) => $page
        ->where('summary', null)->where('solution', null)->where('outcome', null)
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'English body'))
        ->where('seoDescription', 'English body'));
    $this->get('/pl/projects/poddasze')->assertOk()->assertInertia(fn ($page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'Polska treść')));
});

test('a project without a body has none and a body image whose asset is gone is left out', function () {
    Project::factory()->create(['published' => true, 'slug' => 'plain']);
    $image = MediaAsset::factory()->withVariants()->create();
    Project::factory()->create(['published' => true, 'slug' => 'gallery', 'body' => ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Before']]],
        ['type' => 'image', 'attrs' => ['mediaId' => $image->id, 'alt' => 'Room']],
    ]]]);

    $this->get('/projects/plain')->assertInertia(fn ($page) => $page->where('bodyHtml', null));
    $this->get('/projects/gallery')->assertInertia(fn ($page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, '<img')));

    $image->delete();

    $this->get('/projects/gallery')->assertOk()->assertInertia(fn ($page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'Before') && ! str_contains((string) $html, '<img')));
});
```

Uwaga do drugiego testu: kształt węzła obrazu (`attrs.mediaId`, `attrs.alt`) pochodzi z `tests/Unit/TextSegmentsBlocksTest.php`. Jeśli asercja `<img` jest czerwona **po** wdrożeniu kroku A5, porównaj z `tests/Feature/Content/RichTextImageTest.php` (tam jest sprawdzony kształt i sposób usuwania zasobu) i dostosuj **test**. Jeśli `MediaAsset` używa miękkiego usuwania lub usunięcie jest blokowane, użyj tego samego sposobu „zasób przestaje być użyteczny", którego używa tamten plik.

### `tests/Feature/Console/ClientManifestTest.php`

Dopisz na końcu:

```php
it('still requires the three story fields of a project in a version 1 package', function () {
    $manifest = withCatalog($this->manifest);
    unset($manifest['projects'][0]['problem']);

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['manifest.projects.0.problem'])
        ->and(Project::count())->toBe(0);
});
```

### Uruchom

```bash
make test ARGS='--filter="ProjectCrudTest|PublicProjectTest|ClientManifestTest"'
```

Oczekiwane przed zmianami:

- test manifestu — ZIELONY (dziś pole jest wymagane; test ma takim pozostać po zmianie reguł, to jest test ochronny);
- zmieniony test „store validates…" — CZERWONY (pola są jeszcze wymagane);
- pozostałe nowe testy — CZERWONE (brak kolumny `body` / `NOT NULL`).

## A2. Migracja

```bash
make artisan ARGS='make:migration add_body_and_optional_story_to_projects --no-interaction'
```

Treść pliku (zastąp wygenerowaną klasę):

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['projects', 'project_translations'];

    private const array STORY = ['problem', 'solution', 'outcome'];

    /**
     * Add the rich text body and make the three story fields optional.
     */
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->json('body')->nullable();
                foreach (self::STORY as $column) {
                    $table->text($column)->nullable()->change();
                }
            });
        }
    }

    /**
     * Rows saved without a story field get an empty text, because the
     * columns become required again.
     */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            foreach (self::STORY as $column) {
                DB::table($name)->whereNull($column)->update([$column => '']);
            }

            Schema::table($name, function (Blueprint $table): void {
                foreach (self::STORY as $column) {
                    $table->text($column)->nullable(false)->change();
                }
                $table->dropColumn('body');
            });
        }
    }
};
```

Sprawdź przed zapisem:

- jak inne migracje w repo deklarują kolumnę treści stron (`grep -rn "body" database/migrations | head`). Jeśli tam jest `json('body')` — zostaw `json`. Jeśli jest inny typ (np. `longText`) — użyj **tego samego typu**, co `page_translations.body`, i wpisz to do raportu;
- czy w repo są już migracje z `->change()` (`grep -rln "change()" database/migrations | head -3`) i trzymaj się ich stylu.

Migracja jest addytywna i zgodna wstecz: stary kod nadal może zapisywać trzy pola. `down()` nie odtwarza usuniętej treści — to oczekiwane i trzeba to napisać w PR.

## A3. Modele

`app/Models/Project.php`:

- PHPDoc: `@property string|null $problem`, `@property string|null $solution`, `@property string|null $outcome`, dopisz `@property array<string, mixed>|null $body`;
- atrybut `#[Fillable([...])]`: dopisz `'body'` bezpośrednio po `'outcome'`;
- `casts()`: dopisz `'body' => JsonArray::class,` i import `App\Casts\JsonArray` (sprawdź przestrzeń nazw: `grep -rn "^namespace" app/Casts/JsonArray.php`).

`app/Models/ProjectTranslation.php`: to samo (PHPDoc, `'body'` po `'outcome'` w `Fillable`, rzutowanie).

`toSearchableArray()` w obu modelach zostaje bez zmian.

## A4. Walidacja i sanityzacja

`app/Http/Requests/Admin/Projects/StoreProjectRequest.php`:

1. Importy: `App\Rules\RichTextDocument`, `App\Services\Content\RichTextRenderer`.
2. W `fieldRules()` zamień trzy linie i dopisz czwartą:

```php
            'problem' => ['nullable', 'string', 'max:20000'],
            'solution' => ['nullable', 'string', 'max:20000'],
            'outcome' => ['nullable', 'string', 'max:20000'],
            'body' => ['nullable', 'array', new RichTextDocument(app(RichTextRenderer::class))],
```

3. W `translationRules()` to samo dla czterech pól (trzy `nullable` + `body`).
4. Dodaj metodę statyczną:

```php
    /**
     * Reduce a rich text body to the closed schema before it is stored
     * (validation already rejected unknown nodes and unsafe links).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function sanitizeBody(array $values): array
    {
        if (is_array($values['body'] ?? null)) {
            $values['body'] = app(RichTextRenderer::class)->sanitize($values['body']);
        }

        return $values;
    }
```

5. `fieldValues()`:

```php
        return self::sanitizeBody($this->safe()->except(['service_ids', 'translations']));
```

6. `translationValues()`:

```php
        if (! $this->has('translations')) {
            return null;
        }

        /** @var array<string, array<string, mixed>> $translations */
        $translations = $this->validated('translations', []);

        return array_map(self::sanitizeBody(...), $translations);
```

`UpdateProjectRequest.php`: `fieldValues()` owija wynik w `StoreProjectRequest::sanitizeBody(...)`. Jeśli ma własne `translationValues()`, zrób w nim to samo co w punkcie 6; jeśli dziedziczy lub deleguje — nic nie zmieniaj.

Dlaczego klucz nieobecny nie kasuje treści: `safe()` zwraca tylko przesłane pola, więc żądanie bez `body` nie dotyka kolumny. Tego pilnuje test „an update that does not send the body keeps the stored one".

`app/Data/Admin/Projects/ProjectTranslationFormData.php`: zmień typy `public string $problem`, `$solution`, `$outcome` na `public ?string`. Bez tego ekran edycji rzuci `TypeError` dla tłumaczenia z pustym polem.

## A5. Strona publiczna

`app/Http/Controllers/Content/PublicProjectController.php`:

1. Dopisz do konstruktora (na końcu listy) `private readonly RichTextRenderer $richText,` i import `App\Services\Content\RichTextRenderer`.
2. W `show()` zmienna `$meta` to już rekord języka strony (`Project` albo `ProjectTranslation`). W `new PublicProjectData(...)` zamień dwie linie:

```php
            bodyHtml: $meta->body === null ? null : $this->richText->toHtml($meta->body),
```

```php
            seoDescription: $meta->seo_description ?? ($summary === null ? RichTextRenderer::summary($meta->body) : null),
```

Druga linia: gdy nie ma ani opisu SEO, ani pola „problem", opis strony bierze się z początku treści. Ekran już używa `seoDescription ?? summary`.

Tłumaczenie bez treści **nie** dziedziczy treści języka domyślnego — to celowe.

Plików TSX strony publicznej nie zmieniaj: [show.tsx](../../../resources/js/pages/public/projects/show.tsx) we wszystkich trzech układach już pomija puste pola (`text && …`) i renderuje `bodyHtml`.

## A6. Zgodność manifestu v1

`app/Support/Import/ClientManifest.php`, w metodzie budującej reguły katalogu. Po pętli:

```php
        foreach (Arr::only(StoreProjectRequest::fieldRules(), ['name', 'problem', 'solution', 'outcome', 'published']) as $field => $fieldRules) {
            $rules['manifest.projects.*.'.$field] = $fieldRules;
        }
```

dopisz:

```php
        // Version 1 of the package keeps the three story fields required,
        // although the panel no longer does.
        foreach (['problem', 'solution', 'outcome'] as $field) {
            $rules['manifest.projects.*.'.$field] = ['required', 'string', 'max:20000'];
        }
```

Powód: kilka linii wyżej plik czyta `$project['problem']` bez sprawdzenia istnienia klucza; bez tej reguły paczka bez pola skończyłaby się błędem PHP zamiast komunikatem walidacji. Reguł tłumaczeń w manifeście nie zmieniaj.

## A7. Formularz w panelu — tylko wymagalność

`resources/js/pages/admin/projects/form.tsx`: w trzech wywołaniach `localized('problem' | 'solution' | 'outcome', 'textarea', …, 5)` dopisz piąty argument `false`:

```tsx
                            localized(
                                'problem',
                                'textarea',
                                t('admin.projects.fields.problem'),
                                5,
                                false,
                            ),
```

Nic więcej w tym pliku w części A.

## A8. Typy, weryfikacja, commit

```bash
make composer ARGS='types:generate'
```

Oczekiwany diff `generated.d.ts`: `problem`, `solution`, `outcome` w `ProjectTranslationFormData` stają się `string | null`. Nic więcej.

```bash
make test ARGS='--filter="ProjectCrudTest|PublicProjectTest|ClientManifestTest|CatalogTranslationsTest|PublicSearchTest|CsvImportTest|ContentQualityTest"'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check'
```

```bash
make check
```

Poproś człowieka o `make test-mysql` lub `make test-pgsql` (zmiana typu kolumny zachowuje się różnie między silnikami; SQLite to nie dowód dla produkcyjnej bazy). Sam ich nie pomijaj w raporcie — wpisz „nieuruchomione".

Commit części A:

```
feat(projects): add a rich text body and optional story fields
```

---

# Część B — edytor treści w panelu

Przeczytaj jeszcze raz sekcję „Podział na dwie części". Ta część ma najsłabiej sprawdzony kod w planie.

## Pliki części B

| Plik | Zmiana |
| --- | --- |
| `app/Data/Admin/Projects/ProjectFormData.php` | + `body` |
| `app/Data/Admin/Projects/ProjectTranslationFormData.php` | + `body` |
| `app/Support/Content/CatalogTranslationInput.php` | sama treść liczy się jako wypełnione tłumaczenie |
| `resources/js/pages/admin/projects/form-values.ts` | nowy — czyste funkcje |
| `resources/js/pages/admin/projects/form-values.test.ts` | nowy |
| `resources/js/pages/admin/projects/form.tsx` | sekcja z edytorami |
| `lang/{en,pl,de}/admin.php` | 3 klucze na plik |
| `resources/js/types/generated.d.ts` | generowany |
| `tests/Feature/Admin/ProjectCrudTest.php` | + 2 testy |

## B1. Testy backendu (najpierw)

Dopisz na końcu `tests/Feature/Admin/ProjectCrudTest.php` (dodaj import `App\Models\ProjectTranslation`, jeśli brak):

```php
test('the edit screen exposes the body of the project and of its translations', function () {
    $editor = User::factory()->editor()->create();
    $project = Project::factory()->create(['body' => projectBody('English')]);
    ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', 'body' => projectBody('Polski')]);

    $this->actingAs($editor)->get(route('admin.projects.edit', $project))->assertInertia(fn ($page) => $page
        ->where('project.body.content.0.content.0.text', 'English')
        ->where('project.translations.0.body.content.0.content.0.text', 'Polski'));
});

test('a translation with only a body is not dropped silently: its name is required', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->actingAs($admin)->put(route('admin.projects.update', $project), projectPayload([
        'updated_at' => $project->updated_at?->toIso8601String(),
        'translations' => ['pl' => ['name' => '', 'slug' => '', 'body' => projectBody('Tylko treść')]],
    ]))->assertSessionHasErrors(['translations.pl.name']);
});
```

Jeśli w konfiguracji testów `pl` nie jest językiem publicznym, weź kod języka z `tests/Feature/Content/CatalogTranslationsTest.php`.

```bash
make test ARGS='--filter=ProjectCrudTest'
```

Oba nowe CZERWONE (brak `body` w propsach; tłumaczenie odrzucane po cichu, bez błędu).

## B2. Dane i normalizacja

`ProjectFormData`: dopisz **na końcu** konstruktora `public ?array $body = null,`, w PHPDoc `@param  array<string, mixed>|null  $body  Tiptap JSON document.`, a w `fromModel()` argument `body: $project->body,`. `blank()` zostaje.

`ProjectTranslationFormData`: analogicznie — `public ?array $body = null,` na końcu, PHPDoc, `body: $translation->body,` w `fromModel()`.

`app/Support/Content/CatalogTranslationInput.php`, metoda `normalize()`. Bezpośrednio **po** pętli `foreach ([...$fields, 'slug', ...CatalogSeo::TEXT_FIELDS] as $field) { ... }` i **przed** `if (! $filled) {` dopisz:

```php
            // A rich text body alone makes the entry a translation, so a
            // missing name is reported instead of the body being dropped.
            $filled = $filled || (is_array($entry['body'] ?? null) && $entry['body'] !== []);
```

Klasa jest wspólna z usługami; usługi nie wysyłają `body`, więc ich zachowanie się nie zmienia. Uruchom testy usług jako dowód:

```bash
make test ARGS='--filter="ProjectCrudTest|ServiceCrudTest|CatalogTranslationsTest"'
```

(nazwę pliku testów usług sprawdź: `ls tests/Feature/Admin | grep -i service`).

```bash
make composer ARGS='types:generate'
```

Oczekiwany diff: `body` w `ProjectFormData` i `ProjectTranslationFormData`.

## B3. Czyste funkcje i ich test

Nowy plik `resources/js/pages/admin/projects/form-values.ts`:

```ts
import type { FormDataConvertible } from '@inertiajs/core';
import type { RichTextDocument } from '@/design-system/primitives';

/** Form key of the body of an extra language: `body:<code>`. */
export type TranslatedBodyKey = `body:${string}`;
export type BodyKey = 'body' | TranslatedBodyKey;

export const EMPTY_DOCUMENT: RichTextDocument = { type: 'doc', content: [] };

export function isBodyKey(key: string): key is BodyKey {
    return key === 'body' || key.startsWith('body:');
}

/** Bodies are kept serialised in the form state (Inertia needs JSON-convertible data). */
export function serializeDocument(document: unknown): string {
    return JSON.stringify(document ?? EMPTY_DOCUMENT);
}

export function parseDocument(serialized: string): RichTextDocument {
    const parsed: unknown = JSON.parse(serialized);

    return typeof parsed === 'object' &&
        parsed !== null &&
        'type' in parsed &&
        parsed.type === 'doc'
        ? (parsed as RichTextDocument)
        : EMPTY_DOCUMENT;
}

/** A document with nothing but empty paragraphs is sent as "no content". */
export function documentPayload(serialized: string): FormDataConvertible {
    const isEmpty = (parseDocument(serialized).content ?? []).every(
        (node) =>
            node.type === 'paragraph' && (node.content ?? []).length === 0,
    );
    const document: FormDataConvertible = JSON.parse(serialized);

    return isEmpty ? null : document;
}

/**
 * Moves the serialised bodies of a nested payload to where the request
 * expects them: `body` and `translations.<code>.body`, parsed.
 */
export function withBodies<
    Payload extends { translations: Record<string, Record<string, unknown>> },
>(
    payload: Payload,
    bodies: Record<string, string>,
    defaultLocale: string,
    extraLocales: string[],
) {
    const translations: Record<string, Record<string, unknown>> = {};

    for (const code of extraLocales) {
        translations[code] = {
            ...payload.translations[code],
            body: documentPayload(bodies[code] ?? serializeDocument(null)),
        };
    }

    return {
        ...payload,
        body: documentPayload(bodies[defaultLocale] ?? serializeDocument(null)),
        translations,
    };
}
```

Funkcje `parseDocument` i `documentPayload` są przepisane z szablonu generatora zasobów ([ResourceRenderer.php](../../../app/Support/ResourceGenerator/ResourceRenderer.php), metoda `formHelpers`). Sprawdź, skąd importowany jest typ `RichTextDocument` w `resources/js/pages/admin/pages/page-form.tsx`, i użyj tej samej ścieżki.

Nowy plik `resources/js/pages/admin/projects/form-values.test.ts` — styl i importy testów weź z `resources/js/pages/admin/home-sections/section-form-values.test.ts`:

```ts
import { describe, expect, it } from 'vitest';
import {
    documentPayload,
    isBodyKey,
    parseDocument,
    serializeDocument,
    withBodies,
} from './form-values';

const filled = {
    type: 'doc',
    content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Hi' }] }],
};

describe('project form values', () => {
    it('recognises body keys only', () => {
        expect(isBodyKey('body')).toBe(true);
        expect(isBodyKey('body:pl')).toBe(true);
        expect(isBodyKey('translations.pl.name')).toBe(false);
    });

    it('round-trips a document and falls back to an empty one', () => {
        expect(parseDocument(serializeDocument(filled))).toEqual(filled);
        expect(parseDocument(serializeDocument(null))).toEqual({
            type: 'doc',
            content: [],
        });
        expect(parseDocument('"text"')).toEqual({ type: 'doc', content: [] });
    });

    it('sends an empty document as null', () => {
        expect(documentPayload(serializeDocument(null))).toBeNull();
        expect(
            documentPayload(
                serializeDocument({
                    type: 'doc',
                    content: [{ type: 'paragraph' }],
                }),
            ),
        ).toBeNull();
        expect(documentPayload(serializeDocument(filled))).toEqual(filled);
    });

    it('places each body where the request expects it', () => {
        const payload = withBodies(
            { name: 'Loft', translations: { pl: { name: 'Poddasze' }, de: {} } },
            { en: serializeDocument(filled), pl: serializeDocument(filled) },
            'en',
            ['pl', 'de'],
        );

        expect(payload).toEqual({
            name: 'Loft',
            body: filled,
            translations: {
                pl: { name: 'Poddasze', body: filled },
                de: { body: null },
            },
        });
    });
});
```

Jeśli sąsiedni plik testów nie importuje `describe/expect/it` z `vitest` (globalne), zrób tak samo jak on.

```bash
make npm ARGS='run test:ui'
```

Zielone → dalej. (Uwaga: po tej komendzie nie oceniaj wyglądu w przeglądarce bez restartu Vite.)

## B4. Formularz

`resources/js/pages/admin/projects/form.tsx`. Zmiany w tej kolejności; po każdej podgrupie uruchom `make npm ARGS='run types:check'` (jeśli wrapper nie przyjmuje tego skryptu, `make npm ARGS='run check'`).

**1. Importy**

- z `@/design-system/primitives`: typy `RichTextDocument`, `RichTextFieldLabels`;
- `import { richTextBlockLabels } from '@/lib/rich-text-block-labels';`
- z `./form-values`: `isBodyKey`, `parseDocument`, `serializeDocument`, `withBodies`, typy `BodyKey`, `TranslatedBodyKey`.

**2. Typy stanu** — zastąp linię `type FormState = FormValues & CatalogSeoState & Record<TranslationKey, string>;`:

```ts
type BaseState = FormValues & CatalogSeoState & Record<TranslationKey, string>;
/** Request-ready state: every body is a serialised document. */
type FormState = BaseState & { body: string } & Record<TranslatedBodyKey, string>;
/** What `ResourceForm` renders: every body is a parsed document. */
type FormView = BaseState & { body: RichTextDocument } & Record<
        TranslatedBodyKey,
        RichTextDocument
    >;
```

`FormValues` (typ z polami `name`, `problem`, …) zostaje bez pola `body`.

**3. `FIELD_NAMES`** — dopisz `'body'` po `'outcome'`.

**4. `toState()`** — w pętli po `extraLocales`, po wewnętrznej pętli po `TRANSLATED_FIELDS`, zbierz treści tłumaczeń, a w zwracanym obiekcie dopisz `body`:

```ts
    const bodies: Record<TranslatedBodyKey, string> = {};
    // …wewnątrz `for (const code of extraLocales)`, po pętli pól:
        bodies[`body:${code}`] = serializeDocument(stored?.body);
```

```ts
    return {
        ...translations,
        ...bodies,
        ...catalogSeoState(record, extraLocales),
        name: record.name ?? '',
        // …istniejące pola bez zmian…
        body: serializeDocument(record.body),
        service_ids: record.serviceIds.map(String),
    };
```

**5. Widok dla `ResourceForm`** — funkcja na poziomie modułu, nad komponentem:

```ts
/** Parses the serialised bodies for the editors. */
function toView(state: FormState): FormView {
    const view: Record<string, unknown> = { ...state };

    for (const key of Object.keys(state)) {
        if (isBodyKey(key)) {
            view[key] = parseDocument(state[key]);
        }
    }

    return view as FormView;
}
```

**6. Błędy** — błąd treści tłumaczenia przychodzi z serwera pod kluczem `translations.<kod>.body`, a pole nazywa się `body:<kod>`. Zastąp `const errors = form.errors as Partial<Record<string, string>>;`:

```ts
    const errors: Partial<Record<string, string>> = {
        ...(form.errors as Partial<Record<string, string>>),
    };
    for (const code of extraLocales) {
        const bodyError = errors[`translations.${code}.body`];
        if (bodyError !== undefined) {
            errors[`body:${code}`] = bodyError;
        }
    }
```

**7. Wysyłka** — w `submit()` zastąp wywołanie `form.transform(...)`:

```ts
        form.transform((data) => {
            const flat: Record<string, unknown> = {};
            const bodies: Record<string, string> = {
                [editor.locales.default]: data.body,
            };

            for (const [key, value] of Object.entries(data)) {
                if (!isBodyKey(key)) {
                    flat[key] = value;
                } else if (key !== 'body') {
                    bodies[key.slice('body:'.length)] = String(value);
                }
            }

            return {
                ...withBodies(
                    nestCatalogTranslations(flat, extraLocales),
                    bodies,
                    editor.locales.default,
                    extraLocales,
                ),
                ...(recordId !== null
                    ? { updated_at: record.updatedAt ?? '' }
                    : {}),
            };
        });
```

**8. Etykiety edytora** — w komponencie, po `imageFieldPicker`. Skopiuj **dosłownie** obiekt `richTextLabels` z `resources/js/pages/admin/pages/page-form.tsx` (od `const richTextLabels: RichTextFieldLabels = {` do zamykającego `};`, razem z `fullPreview`). Nie skracaj listy kluczy — typ wymaga wszystkich. Nie kopiuj `markdownLabels`.

**9. `ResourceForm`**

- `<ResourceForm<FormState>` → `<ResourceForm<FormView>`
- `values={form.data}` → `values={toView(form.data)}`
- `onChange`:

```tsx
                onChange={(name, value) =>
                    form.setData((data: FormState) => ({
                        ...data,
                        [name]: isBodyKey(String(name))
                            ? serializeDocument(value)
                            : value,
                    }))
                }
```

- nowa sekcja w tablicy `sections`, **między** `details` a `seo`:

```tsx
                    {
                        id: 'body',
                        title: t('admin.projects.bodyTitle'),
                        description: t('admin.projects.bodyDescription'),
                        fields: languages.map((language) => ({
                            type: 'richText' as const,
                            name:
                                language.code === editor.locales.default
                                    ? ('body' as const)
                                    : (`body:${language.code}` as TranslatedBodyKey),
                            label:
                                languages.length > 1
                                    ? `${t('admin.projects.fields.body')} (${language.label})`
                                    : t('admin.projects.fields.body'),
                            labels: richTextLabels,
                            imagePicker,
                        })),
                    },
```

  Ten sam wzorzec „jedno pole na język" stosuje już sekcja `seo` w tym pliku dla przełączników `noindex`.

- filtr `generalErrors`: dopisz warunek `!isBodyKey(key)`.

**10. Funkcja `localized()`** — jej parametr `field` ma typ z `TRANSLATED_FIELDS`; nie dodawaj tam `body`.

### Jeśli TypeScript protestuje

Dozwolone poprawki:

- doprecyzowanie typu zmiennej lokalnej;
- rzutowanie nazwy pola wzorem istniejącego `as TranslationKey`;
- w `toView` — `as unknown as FormView`, jeśli zwykłe `as FormView` jest odrzucane.

Niedozwolone: `any`, `@ts-ignore`, `@ts-expect-error`, wyłączanie reguł linta, zmiana typów w `resource-form.tsx` lub innych prymitywach. Po dwóch nieudanych próbach: cofnij zmiany części B w `form.tsx` (`git checkout -- resources/js/pages/admin/projects/form.tsx` — to przywraca stan z commita części A), zgłoś pełny komunikat błędu i zakończ.

## B5. Tłumaczenia

W `lang/{en,pl,de}/admin.php`, w tablicy `projects` najwyższego poziomu (ta sama, w której są `detailsTitle` i `fields.problem`; **nie** `homeSections.fields.projects`):

| Klucz | en | pl | de |
| --- | --- | --- | --- |
| `projects.bodyTitle` | `Content` | `Treść` | `Inhalt` |
| `projects.bodyDescription` | `Optional. Text, images and galleries shown on the project page, one version per language.` | `Opcjonalnie. Tekst, zdjęcia i galerie widoczne na stronie realizacji, osobno dla każdego języka.` | `Optional. Text, Bilder und Galerien auf der Projektseite, eine Fassung pro Sprache.` |
| `projects.fields.body` | `Content` | `Treść` | `Inhalt` |

`bodyTitle` i `bodyDescription` wstaw bezpośrednio po `detailsTitle`; `fields.body` bezpośrednio po `fields.outcome`. `git diff --stat -- lang` → 3 pliki, po 3 dodane linie.

## B6. Weryfikacja i commit

```bash
make test ARGS='--filter="ProjectCrudTest|CatalogTranslationsTest|PublicProjectTest"'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check'
```

```bash
make check
```

Commit części B:

```
feat(projects): edit the project body in the panel
```

## Kryteria akceptacji

Część A:

- [ ] Realizację można zapisać bez pól problem, rozwiązanie, rezultat.
- [ ] Treść spoza zamkniętego schematu jest odrzucana; nic się nie zapisuje.
- [ ] Aktualizacja bez klucza `body` zachowuje zapisaną treść.
- [ ] Strona publiczna zwraca `bodyHtml` w języku strony; realizacja bez treści ma `null`.
- [ ] Usunięcie zasobu DAM użytego w treści nie psuje strony.
- [ ] Stare testy „problem, solution and outcome" przechodzą bez zmian.
- [ ] Paczka v1 bez pola `problem` jest odrzucana komunikatem walidacji.

Część B:

- [ ] Ekran edycji dostaje treść realizacji i tłumaczeń.
- [ ] Tłumaczenie z samą treścią zgłasza brak nazwy zamiast znikać.
- [ ] Testy funkcji `form-values` są zielone; kontrola typów i `ui-contract` przechodzą bez wyjątków.

## Ograniczenia tego planu

- Kod nie był uruchamiany ani kompilowany. Dotyczy to zwłaszcza typów w kroku B4.
- Migracja sprawdzana jest automatycznie tylko na SQLite; MySQL/PostgreSQL wymaga uruchomienia przez człowieka.
- `down()` migracji usuwa treść i zamienia puste pola na pusty tekst.
- Treść nie jest przeszukiwana przez wyszukiwarkę publiczną.
- Import (manifest v1) nie umie ustawić treści; to zakres PR 7.
- Edytor w formularzu nie ma wyszukiwarki linków do własnych treści (`linkPicker`) — linki wpisuje się ręcznie.
- Nie ma testu przeglądarkowego edytora. Po wdrożeniu człowiek powinien ręcznie: dodać akapit, zdjęcie i galerię, zapisać, otworzyć stronę publiczną w obu językach i w trybie ciemnym.
- Lista realizacji i kafle portfolio pokazują pole „problem" jako opis; realizacja bez niego nie ma tam opisu.

## Warunki zatrzymania

- `->change()` na kolumnie tekstowej kończy się błędem w testach;
- typ kolumny treści stron jest inny niż `json` i nie wiadomo, którego użyć;
- stary test jest czerwony z innego powodu niż opisany w A1;
- `types:generate` zmienia coś poza opisanymi właściwościami;
- warunki z sekcji „Jeśli TypeScript protestuje";
- ten sam test jest czerwony po dwóch próbach naprawy.
