<?php

namespace Database\Seeders;

use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\Tag;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Database\Seeder;

/**
 * Three long Polish articles that use every block of the rich text editor:
 * one series with shared tags and links between the parts, so the table of
 * contents, series box and related articles show up too. Opt-in, not part of
 * `DatabaseSeeder`; only adds what is missing.
 *
 * `php artisan db:seed --class=ArticleShowcaseSeeder`
 */
class ArticleShowcaseSeeder extends Seeder
{
    private const string LOCALE = 'pl';

    /** @var array<string, string> Article key => slug. */
    public const array SLUGS = [
        'plan' => 'strona-ktora-sprzedaje-plan-przed-startem',
        'content' => 'tresci-ktore-sprowadzaja-klientow-z-google',
        'care' => 'po-publikacji-szybkosc-bezpieczenstwo-i-opieka',
    ];

    public function run(LocalizedUrlGenerator $urls): void
    {
        $this->call(DemoMediaSeeder::class);

        $tags = [
            Tag::query()->firstOrCreate(['slug' => 'guides'], ['name' => ['pl' => 'Poradniki', 'en' => 'Guides', 'de' => 'Ratgeber']]),
            Tag::query()->firstOrCreate(['slug' => 'strony-dla-firm'], ['name' => ['pl' => 'Strony dla firm', 'en' => 'Business websites']]),
        ];

        $link = fn (string $key): string => $urls->url('articles.show', ['slug' => self::SLUGS[$key]], self::LOCALE);
        $contact = rtrim($urls->url('home', [], self::LOCALE), '/').'/#contact';

        $articles = [
            'plan' => [
                'title' => 'Strona, która sprzedaje: co ustalić, zanim powstanie pierwszy ekran',
                'excerpt' => 'Większość problemów ze stroną firmową zaczyna się przed projektem. Oto decyzje, które warto podjąć na starcie, i gotowa tabela do wypełnienia.',
                'cover' => 'workshop',
                'days' => 21,
                'body' => $this->plan($link, $contact),
            ],
            'content' => [
                'title' => 'Treści, które sprowadzają klientów z Google',
                'excerpt' => 'Jak wybrać tematy, ułożyć artykuł i połączyć go z resztą strony, żeby czytelnik zrobił następny krok.',
                'cover' => 'webp',
                'days' => 14,
                'body' => $this->content($link, $contact),
            ],
            'care' => [
                'title' => 'Po publikacji: szybkość, bezpieczeństwo i opieka nad stroną',
                'excerpt' => 'Strona po starcie nie jest skończona. Prosty plan na co miesiąc, dzięki któremu nie zwolni i nie przestanie działać.',
                'cover' => 'office',
                'days' => 7,
                'body' => $this->care($link, $contact),
            ],
        ];

        $series = null;
        $part = 0;

        foreach ($articles as $key => $data) {
            $part++;

            if (ArticleTranslation::query()->where('locale', self::LOCALE)->where('slug', self::SLUGS[$key])->exists()) {
                continue;
            }

            $series ??= $this->series();

            $article = Article::query()->create([
                'cover_media_id' => DemoMediaSeeder::assetId($data['cover']),
                'series_id' => $series->id,
                'series_part' => $part,
            ]);
            $article->tags()->sync(array_map(fn (Tag $tag): int => $tag->id, $tags));
            $article->translations()->create([
                'locale' => self::LOCALE,
                'title' => $data['title'],
                'slug' => self::SLUGS[$key],
                'excerpt' => $data['excerpt'],
                'meta_description' => $data['excerpt'],
                'body' => ['type' => 'doc', 'content' => $data['body']],
                'status' => PublicationStatus::Published,
                'published_at' => now()->subDays($data['days']),
            ]);
        }
    }

    /** The series of an earlier, partial run, otherwise a new one. */
    private function series(): ArticleSeries
    {
        $existing = ArticleTranslation::query()
            ->with('article.series')
            ->where('locale', self::LOCALE)
            ->whereIn('slug', array_values(self::SLUGS))
            ->get()
            ->map(fn (ArticleTranslation $translation): ?ArticleSeries => $translation->article->series)
            ->filter()
            ->first();

        return $existing ?? ArticleSeries::query()->create([
            'name' => ['pl' => 'Strona firmowa od zera', 'en' => 'A business website from scratch'],
        ]);
    }

    /**
     * @param  callable(string): string  $link
     * @return list<array<string, mixed>>
     */
    private function plan(callable $link, string $contact): array
    {
        return [
            $this->p('Dobra strona firmowa nie zaczyna się od kolorów ani od szablonu. Zaczyna się od odpowiedzi na pytanie: co ma zrobić osoba, która na nią trafi? Zadzwonić, zamówić wycenę, kupić, umówić wizytę?'),
            $this->callout('info', [
                $this->p($this->bold('W skrócie:'), ' jeden główny cel, trzy najważniejsze pytania klientów i jedna osoba po Twojej stronie, która odpowiada za treści.'),
            ]),
            $this->h(2, 'Zacznij od celu, nie od wyglądu'),
            $this->p('Cel decyduje o tym, co znajdzie się na pierwszym ekranie. Jeśli chcesz telefonów, numer ma być widoczny bez przewijania. Jeśli zbierasz zapytania, formularz powinien pytać tylko o to, czego naprawdę potrzebujesz do wyceny.'),
            $this->table(
                ['Cel strony', 'Co musi być na pierwszym ekranie', 'Jak sprawdzisz, że działa'],
                [
                    ['Zapytania o wycenę', 'Oferta w jednym zdaniu i przycisk do formularza', 'Liczba wysłanych formularzy w miesiącu'],
                    ['Telefony', 'Numer i godziny, w których ktoś odbiera', 'Kliknięcia w numer na telefonie'],
                    ['Rezerwacje', 'Wolne terminy lub przycisk rezerwacji', 'Liczba rezerwacji bez udziału obsługi'],
                ],
            ),
            $this->h(2, 'Trzy pytania, które zadają klienci'),
            $this->p('Przejrzyj ostatnie maile i przypomnij sobie rozmowy. Zwykle powtarzają się trzy tematy:'),
            $this->list('orderedList', [
                'Ile to kosztuje, choćby w przybliżeniu?',
                'Jak długo to potrwa?',
                'Czy robiliście już coś podobnego?',
            ]),
            $this->p('Strona, która odpowiada na te pytania wprost, oszczędza czas obu stronom. Odpowiedź „to zależy” też jest w porządku, jeśli pokażesz, od czego zależy.'),
            $this->quote('Klient nie szuka najładniejszej strony. Szuka pewności, że trafił we właściwe miejsce.'),
            $this->h(2, 'Kto dostarcza treści'),
            $this->p('To najczęstsza przyczyna opóźnień. Ustal przed startem, kto pisze teksty, kto wybiera zdjęcia i kto je zatwierdza.'),
            $this->callout('warning', [
                $this->p('Nie zostawiaj tekstów „na koniec”. Projekt przygotowany pod przykładowy tekst często rozsypuje się, gdy trafi do niego prawdziwy.'),
            ]),
            $this->gallery([
                ['workshop', 'Warsztat: spisujemy cele i pytania klientów'],
                ['office', 'Jedno miejsce na materiały i decyzje'],
                ['team', 'Każdy obszar ma swojego właściciela'],
            ]),
            $this->h(2, 'Co dalej'),
            $this->p('Gdy cel i pytania są spisane, czas na treści. W kolejnej części pokazujemy, ', $this->link('jak pisać teksty, które sprowadzają klientów z Google', $link('content')), '. Warto też od razu zaplanować ', $this->link('opiekę nad stroną po publikacji', $link('care')), '.'),
            $this->button('Porozmawiajmy o Twojej stronie', $contact),
        ];
    }

    /**
     * @param  callable(string): string  $link
     * @return list<array<string, mixed>>
     */
    private function content(callable $link, string $contact): array
    {
        return [
            $this->p('Artykuł na stronie firmowej ma jedno zadanie: odpowiedzieć na pytanie, które ktoś właśnie wpisuje w wyszukiwarkę, i pokazać mu następny krok. Jeśli nie masz jeszcze spisanego celu strony, zacznij od ', $this->link('planu przed startem', $link('plan')), '.'),
            $this->h(2, 'Skąd brać tematy'),
            $this->list('bulletList', [
                'Pytania z maili i rozmów telefonicznych',
                'Wątpliwości, które pojawiają się tuż przed zakupem',
                'Porównania, o które klienci proszą („to czy tamto?”)',
                'Błędy, które klienci popełniają, zanim do Ciebie trafią',
            ]),
            $this->callout('info', [
                $this->p('Jeden artykuł to jedno pytanie. Dwa pytania to dwa artykuły, które można połączyć linkiem.'),
            ]),
            $this->h(2, 'Układ, który da się czytać'),
            $this->p('Większość osób najpierw przegląda, a dopiero potem czyta. Pomagają w tym śródtytuły, krótkie akapity i spis treści, który powstaje sam z nagłówków.'),
            $this->table(
                ['Element', 'Po co jest'],
                [
                    ['Tytuł z pytaniem czytelnika', 'Czytelnik wie, że znajdzie odpowiedź'],
                    ['Odpowiedź w pierwszym akapicie', 'Nie trzeba przewijać, żeby się dowiedzieć'],
                    ['Śródtytuły', 'Można przeskoczyć do interesującej części'],
                    ['Zdjęcie z podpisem', 'Pokazuje przykład szybciej niż opis'],
                    ['Przycisk na końcu', 'Czytelnik wie, co zrobić dalej'],
                ],
            ),
            $this->image('webp', 'Szkic artykułu powstaje najpierw na kartce: pytanie, odpowiedź, następny krok'),
            $this->h(2, 'Linki, które prowadzą dalej'),
            $this->p('Każdy artykuł powinien prowadzić do przynajmniej jednego innego i do oferty. Link opisuj tak, żeby było wiadomo, dokąd prowadzi.'),
            $this->table(
                ['Zamiast', 'Napisz'],
                [
                    ['Kliknij tutaj', 'Zobacz, jak przygotować zdjęcia'],
                    ['Więcej', 'Cennik opieki nad stroną'],
                ],
            ),
            $this->h(2, 'Jak często publikować'),
            $this->p('Regularnie, a nie dużo. Jeden porządny tekst w miesiącu przez rok da więcej niż dziesięć w jednym tygodniu. Starsze artykuły raz na pół roku przejrzyj i popraw.'),
            $this->quote('Najlepszy temat na artykuł to pytanie, na które odpowiadasz klientom po raz dziesiąty.'),
            $this->p('Dobre treści nie pomogą, jeśli strona ładuje się wolno. O tym jest ', $this->link('ostatnia część serii', $link('care')), '.'),
            $this->button('Zaplanujmy treści razem', $contact),
        ];
    }

    /**
     * @param  callable(string): string  $link
     * @return list<array<string, mixed>>
     */
    private function care(callable $link, string $contact): array
    {
        return [
            $this->p('Strona po starcie żyje: dochodzą zdjęcia, wtyczki, nowe skrypty. Bez opieki z czasem zwalnia i pokazuje nieaktualne informacje.'),
            $this->callout('warning', [
                $this->p('Kopia zapasowa, której nikt nigdy nie przywrócił na próbę, to tylko nadzieja. Test przywracania zrób przynajmniej raz na kwartał.'),
            ]),
            $this->h(2, 'Szybkość'),
            $this->p('Najczęściej winne są zbyt duże zdjęcia i skrypty dodane „na chwilę”. Sprawdzaj stronę na telefonie, przez sieć komórkową.'),
            $this->p('Jeśli masz programistę, może to zmierzyć jedną komendą:'),
            $this->codeBlock("curl -o /dev/null -s -w 'Czas odpowiedzi: %{time_total}s\\n' https://twoja-strona.pl"),
            $this->h(2, 'Bezpieczeństwo'),
            $this->list('bulletList', [
                'Włącz logowanie dwuskładnikowe dla wszystkich z dostępem do panelu',
                'Usuń konta osób, które już z Tobą nie pracują',
                'Aktualizuj system i dodatki co miesiąc',
            ]),
            $this->h(2, 'Plan na każdy miesiąc'),
            $this->table(
                ['Kiedy', 'Co zrobić', 'Kto'],
                [
                    ['Co tydzień', 'Sprawdzić, czy formularz kontaktowy wysyła wiadomości', 'Właściciel'],
                    ['Co miesiąc', 'Aktualizacje i przegląd statystyk', 'Opiekun techniczny'],
                    ['Co kwartał', 'Próbne przywrócenie kopii zapasowej', 'Opiekun techniczny'],
                    ['Co pół roku', 'Przegląd treści, cen i zdjęć', 'Właściciel'],
                ],
            ),
            $this->h(2, 'Zobacz to w praktyce'),
            $this->p('Poniżej przykładowy film osadzony w artykule. Ładuje się dopiero po kliknięciu, więc nie spowalnia strony.'),
            ['type' => 'video', 'attrs' => ['provider' => 'youtube', 'videoId' => 'aqz-KE-bpKQ']],
            $this->p('Wróć do początku serii: ', $this->link('co ustalić przed startem', $link('plan')), ' oraz ', $this->link('jak pisać treści', $link('content')), '.'),
            $this->button('Zapytaj o opiekę nad stroną', $contact),
        ];
    }

    /**
     * @param  string|array<string, mixed>  ...$parts
     * @return array<string, mixed>
     */
    private function p(string|array ...$parts): array
    {
        return ['type' => 'paragraph', 'content' => array_map(
            fn (string|array $part): array => is_string($part) ? ['type' => 'text', 'text' => $part] : $part,
            array_values($parts),
        )];
    }

    /** @return array<string, mixed> */
    private function bold(string $text): array
    {
        return ['type' => 'text', 'text' => $text, 'marks' => [['type' => 'bold']]];
    }

    /** @return array<string, mixed> */
    private function link(string $text, string $href): array
    {
        return ['type' => 'text', 'text' => $text, 'marks' => [['type' => 'link', 'attrs' => ['href' => $href]]]];
    }

    /** @return array<string, mixed> */
    private function h(int $level, string $text): array
    {
        return ['type' => 'heading', 'attrs' => ['level' => $level], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * @param  'bulletList'|'orderedList'  $type
     * @param  list<string>  $items
     * @return array<string, mixed>
     */
    private function list(string $type, array $items): array
    {
        return ['type' => $type, 'content' => array_map(
            fn (string $item): array => ['type' => 'listItem', 'content' => [$this->p($item)]],
            $items,
        )];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return array<string, mixed>
     */
    private function callout(string $tone, array $content): array
    {
        return ['type' => 'callout', 'attrs' => ['tone' => $tone], 'content' => $content];
    }

    /** @return array<string, mixed> */
    private function quote(string $text): array
    {
        return ['type' => 'blockquote', 'content' => [$this->p($text)]];
    }

    /** @return array<string, mixed> */
    private function codeBlock(string $code): array
    {
        return ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => $code]]];
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     * @return array<string, mixed>
     */
    private function table(array $header, array $rows): array
    {
        $row = fn (string $cell, array $values): array => ['type' => 'tableRow', 'content' => array_map(
            fn (string $value): array => ['type' => $cell, 'content' => [$this->p($value)]],
            $values,
        )];

        return ['type' => 'table', 'content' => [
            $row('tableHeader', $header),
            ...array_map(fn (array $values): array => $row('tableCell', $values), $rows),
        ]];
    }

    /**
     * An image of the demo library; a paragraph with the caption when the
     * asset is missing.
     *
     * @return array<string, mixed>
     */
    private function image(string $asset, string $caption): array
    {
        $id = DemoMediaSeeder::assetId($asset);

        return $id === null
            ? $this->p($caption)
            : ['type' => 'image', 'attrs' => ['mediaId' => $id, 'alt' => $caption, 'caption' => $caption]];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $images  Demo asset key and caption.
     * @return array<string, mixed>
     */
    private function gallery(array $images): array
    {
        return ['type' => 'gallery', 'content' => array_map(
            fn (array $image): array => $this->image($image[0], $image[1]),
            $images,
        )];
    }

    /** @return array<string, mixed> */
    private function button(string $label, string $href): array
    {
        return ['type' => 'ctaButton', 'attrs' => ['label' => $label, 'href' => $href]];
    }
}
