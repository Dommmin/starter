# Pozostałe dema branżowe: NORDHAUS, DENTALIS, LEXORA, LUMIÈRE

> **Dla wykonawcy:** po akceptacji użyj superpowers:subagent-driven-development albo superpowers:executing-plans. Jeden PR naraz, w kolejności z sekcji „Kolejność”.

Stan na 2026-12-16: starter `develop` @ e71b1423, `starter-demos` `main` @ 416712c. Status: **do akceptacji właściciela**. Ustalenia pochodzą z odczytu kodu. Aplikacji, testów ani przeglądarki nie uruchamiano.

**Cel:** cztery kolejne dema w schemacie FORMY: brief, motyw, zestaw PL/EN, ścieżka E2E, zdjęcia z licencjami, odbiór na zrzutach.

**Architektura:** Demo to pliki w `starter-demos/demos/<zestaw>/`, dokładane do startera przez `assemble.sh`. Cztery braki wspólne dla kilku branż uzupełniamy najpierw w starterze (PR S1–S4). Potem każde demo to dwa PR-y w `starter-demos`.

**Dokumenty nadrzędne:** [22 — dema branżowe](../../foundation/22-industry-demos.md) (wersja z `origin/develop`), README i `docs/forma-brief.md` w `starter-demos`, [design-craft](../../../.agents/skills/foundation-ui/references/design-craft.md).

## Decyzje do podjęcia

| # | Pytanie | Rekomendacja | Dlaczego |
| --- | --- | --- | --- |
| B1 | Kolejność dem | **NORDHAUS → DENTALIS → LEXORA → LUMIÈRE** | NORDHAUS używa istniejącej kompozycji, realizacji i fontów z buildu, więc najtaniej sprawdza schemat poza FORMĄ. |
| B2 | Nowa sekcja „Usługi” na stronie głównej | **Tak** (PR S3, bez migracji) | Trzy dema nie mają realizacji. Dziś strona główna nie umie pokazać usług z katalogu: sekcja `features` to lista bez linków i zdjęć. |
| B3 | Stałe teksty przy formularzu i pod usługą | **Neutralne brzmienie w starterze** (PR S1) | „Porozmawiaj z nami o swoim projekcie” i „Dostajesz zakres, harmonogram i wycenę” nie pasują do dentysty ani kancelarii. Pola w panelu dopiero, gdy poprosi o nie klient. |
| B4 | Kompozycja DENTALIS | **Nowa `clinic` z istniejących układów** (PR S4) | Domyślna kompozycja pokazuje usługi jako rząd takich samych kart, czyli wzorzec, którego zabrania design-craft. |
| B5 | Kompozycja LUMIÈRE | **Editorial, jak FORMA** | Różnicę dają szeryf, makrofotografia i rytm: 3 z 5 osi. Nowa kompozycja dopiero, gdy zrzuty wyjdą zbyt podobne. |
| B6 | Kiedy zaczynać kolejne demo | **Po odbiorze poprzedniego** | Tak ustaliliśmy w D4. FORMA nie ma jeszcze publicznego adresu (S3–S5 otwarte), więc odbiór robimy na zrzutach. |

Zgody wymagają przed kodem: B2 (nowy typ sekcji) i B4 (nowa kompozycja), bo rozszerzają design system. B3 zmienia teksty widoczne też u klientów po aktualizacji startera.

## Ustalenia

| Obszar | Stan w kodzie | Skutek |
| --- | --- | --- |
| Ścieżka E2E | `DemoJourney` wymaga realizacji, a `demo-screens.spec.ts` zawsze otwiera `/projects` | Demo bez realizacji nie przejdzie (S2) |
| Formularze | `ContactFormSeeder` tworzy `contact` i `quote`; budżet w `quote` kończy się na „powyżej 15 tys. zł” | Każda branża potrzebuje własnego formularza; baza zestawów nie ma do tego metody (S2) |
| Treść usługi | Model ma `body`, ale `DemoSetSeeder::service()` ma typ dopuszczający tylko teksty | Tabela cen w usłudze wymaga poszerzenia typu (S2) |
| FAQ | Pytania są w tabeli `faqs`, a zestaw pomija `FaqSeeder` | Baza potrzebuje metody (S2) |
| Cennik | Sekcja `pricing` mieści 4 pozycje; `RichText::parameters()` tworzy tabelę | 4 pozycje na podstronie, pełny cennik w treści usług |
| Telefon i godziny | Ustawienia strony mają telefon, godziny i mapę; pokazuje je stopka | Wystarcza, nagłówek bez zmian |
| Rezerwacja | Istnieje strona z zewnętrznym kalendarzem | Nie używamy: dema nie łączą się z obcymi usługami |
| Kolor główny | `--primary` jest też kolorem linków, etykiet i numerów. `ThemeContrastTest` nie sprawdza go na tle | Żółty akcent NORDHAUS miałby 1,7:1, a test by przeszedł. Każde demo sprawdza tę parę u siebie. |
| Siatki | Karty w 3 kolumnach; mozaika realizacji domyka się przy parzystej liczbie | Liczba usług i realizacji niżej jest dobrana tak, żeby nie zostawał samotny kafel |
| Fonty | Barlow Condensed i IBM Plex Sans są już w buildzie | NORDHAUS nie dodaje fontów |
| `<h1>` listy usług | Zawsze „Usługi” / „Services” | Menu używa tego samego słowa, nie „Zabiegi” ani „Leczenie” |

## Ograniczenia wspólne

- Bez migracji, nowych zależności i zmian ról. Agent nie scala i nie wdraża.
- Demo tylko dokłada pliki. Układ, prymityw lub pole trafia do startera osobnym PR-em.
- Wszystko fikcyjne. **Bez** opinii, statystyk, nagród, certyfikatów i profili społecznościowych. Telefon zostaje `null`, e-mail w domenie `example.com`.
- Teksty PL i EN, domyślny polski, tryb jasny. Link logowania ukryty.
- Zdjęcia: Unsplash, JPEG do 700 KB, wpis w `licences.csv`, **bez rozpoznawalnych osób**. Zespół ma inicjały.
- Nie uruchamiaj `demo:reset`, `db:seed` ani `migrate:fresh` na lokalnej bazie. Pracuj w osobnym worktree z własnym `COMPOSE_PROJECT_NAME`.
- Każdy PR: `make check`. S1–S4 także `make e2e`, dema `make e2e SET=<zestaw>`.

## Czym dema się różnią

| | FORMA | NORDHAUS | DENTALIS | LEXORA | LUMIÈRE |
| --- | --- | --- | --- | --- | --- |
| Branża | wnętrza | budowa domów | stomatologia | kancelaria | beauty i SPA |
| Główna akcja | Umów rozmowę | Zapytaj o wycenę | Umów wizytę | Opisz sprawę | Zarezerwuj termin |
| Kompozycja | Editorial | Industrial | `clinic` (nowa) | Professional | Editorial |
| Nagłówki | Jost 300 | Barlow Condensed 700, wersaliki | Figtree 600 | Source Serif 4 400 | Cormorant Garamond 500 |
| Tekst | Hanken Grotesk | IBM Plex Sans | Figtree 400 | Source Sans 3 | Mulish |
| Kolor | zieleń lakieru | rdza i grafit | morski | granat | śliwka |
| Zdjęcia | całe wnętrza | budowa i detal | jasny gabinet | prawie brak | makro: woda, tkanina, skóra dłoni |
| Dowód | realizacje | realizacje i etapy | przebieg wizyty, ceny | zasady pracy, FAQ | ceny i czas zabiegu |

---

# Część 1: starter

## PR S1: neutralne teksty przy kontakcie — S

**Pliki:** `lang/{pl,en,de}/public.php`, `tests/e2e/demo-set.spec.ts`.

| Klucz | PL | EN | DE |
| --- | --- | --- | --- |
| `nextSteps.contact` | Skontaktuj się z nami | Get in touch | Kontakt aufnehmen |
| `home.contactStepsTitle` | Co dalej | What happens next | So geht es weiter |
| `home.contactStep1` | Piszesz, czego potrzebujesz. | You tell us what you need. | Sie schreiben, was Sie brauchen. |
| `home.contactStep2` | Odpowiadamy i dopytujemy o szczegóły. | We reply and ask about the details. | Wir antworten und fragen nach. |
| `home.contactStep3` | Ustalamy termin i dalsze kroki. | We agree on a date and the next steps. | Wir vereinbaren einen Termin und die nächsten Schritte. |
| `quote.title` | Zapytaj o cenę | Ask for a quote | Preis anfragen |
| `quote.description` | Opisz, czego potrzebujesz, a odpowiemy zakresem i ceną. | Tell us what you need and we will reply with the scope and the price. | Schreiben Sie uns, was Sie brauchen. Wir antworten mit Umfang und Preis. |
| `quote.email` | Napisz do nas | Write to us | Schreiben Sie uns |

- [ ] Zmień `contactLabels` w `demo-set.spec.ts` na nowe PL/EN. Uruchom `make e2e SET=neutral`: ma być czerwono, bo przycisku o tej nazwie nie ma.
- [ ] Podmień teksty według tabeli. Kluczy nie zmieniaj.
- [ ] `make e2e SET=neutral` i `make check` zielone.
- [ ] Commit: `fix(i18n): make contact copy fit every kind of business`

## PR S2: formularze, FAQ i ścieżka bez realizacji — M

**Pliki:** `database/seeders/Demo/DemoSetSeeder.php`, `tests/Feature/DemoSetSeederTest.php` (nowy), `tests/e2e/demo-journeys.ts`, `tests/e2e/demo-set.spec.ts`, `tests/e2e/demo-screens.spec.ts`.

**Daje kolejnym PR-om:**

```php
/**
 * @param  array<string, string>  $title  Keyed by locale.
 * @param  list<array{key: string, type: ContactFieldType, required: bool, label: array<string, string>, options: list<array{value: string, label: array<string, string>}>|null}>  $fields
 */
protected function contactForm(string $key, array $title, array $fields): void

/** @param  list<array{0: string, 1: string}>  $items  Question and answer, in display order. */
protected function faqs(string $locale, array $items): void

/** @param  array<string, array<string, mixed>>  $versions  Było: same teksty. `body` usługi to tablica z RichText. */
protected function service(int $position, array $versions, ?int $coverId = null): Service
```

```ts
// DemoJourney: oba pola razem albo żadne; ścieżki w pliku forma.json bez zmian
readonly project?: string;
readonly projectPath?: string;
```

- [ ] Testy (Pest), klasa testowa dziedziczy po `DemoSetSeeder`:
  - `contactForm` tworzy formularz z polami w podanej kolejności; drugi zasiew nie dodaje niczego i nie cofa tytułu zmienionego w panelu,
  - `faqs` zapisuje `published = true`, język i pozycje 1..n; drugi zasiew niczego nie dodaje, a zmieniona odpowiedź zostaje,
  - `service` zapisuje `body` w rekordzie i w tłumaczeniu, także przy domyślnym angielskim.
- [ ] Czerwono, potem implementacja. Formularz rozpoznaje się po `key`, pytanie po parze język + treść pytania.
- [ ] `journeysOf()` rzuca błąd, gdy plik ma tylko jedno z pól `project` / `projectPath`.
- [ ] Ścieżka bez realizacji: strona główna → usługa (link w `main`) → kontakt. Pierwszy HTML strony głównej zawiera nazwę usługi i `servicePath`. Canonical, hreflang i opis sprawdza wtedy strona usługi.
- [ ] `demo-screens.spec.ts` pomija `/projects` i stronę realizacji, gdy ścieżka ich nie ma.
- [ ] `make e2e` i `make check` zielone.
- [ ] Commit: `feat(demo): let sets bring forms, questions and no projects`

Pozytywny przebieg ścieżki bez realizacji potwierdzi dopiero DENTALIS. Zestaw `neutral` ma realizacje i nadal sprawdza wariant z nimi.

## PR S3: sekcja „Usługi” na stronie głównej — L

Wymaga B2. Sekcja pokazuje opublikowane usługi w kolejności katalogu, w układzie `serviceList` aktywnej kompozycji. Nie powstaje żaden nowy wariant.

**Nowe pliki:** `app/Data/Home/ServicesContentData.php`, `app/Data/Home/HomeServicesData.php`, `resources/js/components/content/service-list.tsx`.

**Zmieniane:** `app/Enums/HomeSectionType.php`, `app/Enums/HomeSectionAnchor.php`, `app/Data/Home/HomeSectionData.php`, `app/Data/Admin/HomeSections/HomeSectionFormData.php`, `app/Actions/Home/{BuildHomeSections,EnsureHomeSections}.php`, `app/Http/Requests/Admin/HomeSections/HomeSectionContentRules.php`, `lang/{pl,en,de}/{admin,public}.php`, `resources/js/components/home/home-sections.tsx`, `resources/js/pages/public/services/index.tsx`, `resources/js/pages/admin/home-sections/{section-form.tsx,section-form-values.ts}`, `resources/js/types/generated.d.ts` (tylko przez `types:generate`).

```php
// ServicesContentData: MAX_LIMIT = 12, limit null = wszystkie
public function __construct(public ?string $title = null, public ?string $description = null, public ?int $limit = null) {}

// HomeServicesData
/** @param  list<PublicServiceSummaryData>  $items */
public function __construct(public array $items, public ?string $title, public ?string $description, public string $listUrl) {}
```

```ts
type ServiceListProps = {
    items: App.Data.Content.PublicServiceSummaryData[];
    headingLevel: 2 | 3;
    /** Tekst obok listy w układzie `numbered-beside-lead`. */
    lead?: string;
};
```

- [ ] Nowy przypadek `Services = 'services'` **na końcu** enum, żeby nie zmienić domyślnej kolejności sekcji. Kotwica `services`.
- [ ] Testy w `tests/Feature/Content/HomePageSectionsTest.php`:
  - usługi idą po `position`, szkiców nie ma, `limit: 2` daje dwie,
  - na `/pl` są tylko usługi dostępne po polsku, z polskim adresem,
  - brak opublikowanych usług usuwa sekcję ze strony, zamiast pokazać pusty nagłówek.
- [ ] Testy w `tests/Feature/Admin/HomeSectionAdminTest.php`: zapis poprawnej treści; 422 dla `limit: 13`, nieznanego klucza i znaczników HTML.
- [ ] Przenieś cztery układy z `services/index.tsx` do `ServiceList` **bez zmiany wyglądu**. Lista usług i sekcja używają tego samego komponentu.
- [ ] Test w `welcome.sections.test.tsx`: sekcja ma link do każdej usługi i przycisk do `listUrl`.
- [ ] Teksty: `home.eyebrows.services` = „Usługi” / „Services” / „Leistungen”; `home.allServices` = „Wszystkie usługi” / „All services” / „Alle Leistungen”.
- [ ] `make composer ARGS='types:generate'`, `make check`, `make e2e`. Zrzuty listy usług przed i po przeniesieniu: Default, Industrial, Professional, Editorial.
- [ ] Commit: `feat(home): add a services section fed by the catalog`

**Istniejące instalacje:** wiersze sekcji tworzą seedery, więc działająca strona klienta nie dostanie nowej sekcji sama. Dem to nie dotyczy. Wykonawca opisuje to w PR; dodanie wiersza przy aktualizacji wymaga osobnej zgody na migrację danych.

## PR S4: kompozycja `clinic` — M

Wymaga B4. Potrzebna tylko dla DENTALIS; kolejne użycia: gabinety, weterynaria, fizjoterapia.

**Pliki:** `app/Enums/VisualDirection.php`, `resources/js/design-system/compositions.ts`, `resources/css/compositions/clinic.css`, `resources/js/lib/compositions.test.ts`, `generated.d.ts`, dokument 05.

| Pole | Wartość |
| --- | --- |
| `hero` / `portfolio` / `projectList` / `projectDetail` | `split` / `tiles` / `cover-cards` / `column` |
| `serviceList` / `serviceDetail` / `quoteCta` | `numbered-cover-cards` / `split` / `none` |

Arkusz ustawia tylko zmienne i istniejące `data-slot`: `--radius` i `--control-radius` 1rem, `--heading-display-weight` i `--heading-weight` 600, `--heading-tracking` -0.015em, `--heading-page-size` 2.5rem, `--heading-page-size-sm` 3.5rem, `--heading-page-leading` 1.1, `--section-scale` 1.15; `hero-glow` ukryty; karta bez cienia, z cienką ramką. Fontów nie ustawia.

- [ ] Rozszerz `compositions.test.ts` o `clinic`; czerwono.
- [ ] Przypadek enum, wpis i arkusz; `types:generate`; zielono.
- [ ] `make check` i `make e2e`. Wbudowane motywy bez zmian, bo żaden nie importuje arkusza.
- [ ] Commit: `feat(themes): add the clinic composition`

---

# Część 2: dema

## Przebieg jednego dema

Dwa PR-y w `starter-demos`. `<Z>` to nazwa klasy, `<z>` nazwa zestawu.

### PR A: motyw i zestaw na planszach — M

**Nowe pliki w `demos/<z>/`** (ścieżki jak w FORMIE): `app/Themes/<Z>Theme.php`, `resources/css/themes/<z>.css`, `resources/fonts/<z>/` z licencjami, `lang/{pl,en,de}/themes/<z>.php`, `database/seeders/Demo/<Z>/{<Z>Content,<Z>Images,<Z>DemoSeeder,set}.php`, `tests/e2e/demo-sets/<z>.json`, `tests/Feature/Demo/<Z>SetTest.php`. Do tego `docs/<z>-brief.md` i wiersz w README.

- [ ] Przenieś brief z tego planu do `docs/<z>-brief.md` w układzie `forma-brief.md` i uzupełnij pełne teksty PL/EN. **Właściciel akceptuje brief przed kodem.**
- [ ] W pierwszym demie po PR S1–S4 podbij `STARTER_REF` do commitu `develop` z tymi zmianami, osobnym commitem. CI uruchomi wtedy także E2E FORMY.
- [ ] `<Z>SetTest` na wzór `FormaSetTest`, a ponadto: `--primary` na `--background` ma co najmniej 4,5:1 w obu trybach; formularz i FAQ zestawu istnieją, jeśli brief je przewiduje. Czerwono.
- [ ] Motyw z pełnym kompletem tokenów jak `FormaTheme`. Wartości z briefu są wiążące, pozostałe dobierz z tej samej barwy. `ThemeContrastTest` rozstrzyga.
- [ ] Fonty: WOFF2 w `latin` i `latin-ext`, tylko wagi z briefu. Przed pobraniem potwierdź licencję OFL w repozytorium kroju i dołącz jej plik. Tekstów licencji tych krojów jeszcze nie czytano.
- [ ] Zestaw. Kolejność w `run()`: zdjęcia, tożsamość, formularz, FAQ, katalog, podstrony, strona główna, menu.
- [ ] `assemble.sh` na czystym worktree, potem `make check` i `make e2e SET=<z>`. Otwórz zrzuty: zielony test raz pokazał same strony błędu 502.
- [ ] Commit: `feat(<z>): add the <z> demo set`

### PR B: zdjęcia i odbiór — M

- [ ] Wybierz zdjęcia według listy ujęć. Jedna realizacja to **jedna seria** tego samego miejsca. Gdy serii brakuje, zmień opis, nie mieszaj miejsc.
- [ ] Porównaj każdy alt i opis z tym, co widać na zdjęciu.
- [ ] `licences.csv` z sumami SHA-256; `sh scripts/test-assemble.sh` i `assemble.sh` zielone.
- [ ] Zrzuty na 360, 768 i 1440 px, jasny i ciemny. Krytyka `foundation-designer`: 8 osi, każda co najmniej 4/5, najwyżej 2 rundy.
- [ ] Porównanie zrzutów strony głównej z wcześniejszymi demami: różnica w co najmniej 3 z 5 osi.
- [ ] Odbiór wizualny właściciela.
- [ ] Commit: `feat(<z>): add licensed photos`

Prefiksy UUID zdjęć: `a0000000` NORDHAUS, `d0000000` DENTALIS, `e0000000` LEXORA, `b0000000` LUMIÈRE. Zajęte: `de000000` (starter), `f0000000` (FORMA).

Kontrasty w briefach policzyłem skryptem według wzoru z `ThemeContrastTest`, tylko dla podanych par. Wszystkie wartości są w `oklch`.

---

## Brief 1: NORDHAUS, budowa domów

- **Firma:** rodzinna firma z Pomorza, dziesięć osób. Buduje domy jednorodzinne i dobudówki, prowadzi trzy budowy naraz.
- **Odbiorca strony:** ma działkę i projekt, boi się ekipy, która zniknie w połowie.
- **Akcja:** „Zapytaj o wycenę”, formularz `build`.
- **Nastrój:** rzeczowy, ciężki, poukładany. Unikamy kasków w uśmiechach, uścisków dłoni i „marzeń o własnym domu”.
- **Zapamiętywane:** oś etapów z tym, co klient odbiera i za co płaci po każdym z nich.

| Strona | Sekcje w kolejności |
| --- | --- |
| Główna | hero ze zdjęciem budowy → realizacje (2) → etapy budowy (5) → FAQ → kontakt |
| Realizacje | 3 numerowane karty ze zdjęciem |
| Realizacja | okładka → wstęp → tabela parametrów → zdjęcia i dwa rozdziały |
| Usługi | 3 numerowane karty ze zdjęciem |
| Firma | hero → zespół (3) → wezwanie |
| Wycena | formularz `build` |

**Menu:** Realizacje, Usługi, Firma, Wycena.

| Miejsce | PL | EN |
| --- | --- | --- |
| Nagłówek | Dom, który odbierasz etap po etapie | A house you sign off stage by stage |
| Podtytuł | Budujemy domy i dobudówki na Pomorzu. Płacisz za etap dopiero wtedy, gdy go obejrzysz. | We build houses and extensions in northern Poland. You pay for a stage once you have inspected it. |
| Etapy | Stan zero, Ściany i strop, Dach, Instalacje, Wykończenie | Groundworks, Walls and floors, Roof, Services, Finishing |
| Usługi | Budowa domu (`budowa-domu`), Rozbudowa (`rozbudowa`), Przejęcie budowy (`przejecie-budowy`) | House building (`house-building`), Extensions (`extensions`), Taking over a site (`taking-over-a-site`) |
| Realizacje | Dom z cegły, 164 m² (`dom-z-cegly`); Dobudówka z drewna, 38 m² (`dobudowka-z-drewna`); Dom po innej ekipie, 141 m² (`dom-po-innej-ekipie`) | Brick house, 164 m² (`brick-house`); Timber extension, 38 m² (`timber-extension`); House after another crew, 141 m² (`house-after-another-crew`) |

**FAQ (5):** kiedy podajecie cenę; co, gdy materiał zdrożeje; kto kupuje materiały; czy można wejść na budowę; co z usterkami po odbiorze.

**Formularz `build`:** `scope` (lista: nowy dom, rozbudowa, przejęcie budowy; wymagane), `plot` (tekst: miejscowość; wymagane), `design` (lista: mam projekt, szukam projektu; wymagane), `start` (tekst: kiedy chcesz zacząć).

| Token | Jasny | Ciemny |
| --- | --- | --- |
| `--background` | 0.97 0.003 250 | 0.18 0.012 255 |
| `--foreground` | 0.21 0.015 255 | 0.95 0.004 250 |
| `--primary` (rdza) | 0.5 0.15 38 | 0.78 0.13 55 |
| `--primary-foreground` | 0.99 0.003 60 | 0.2 0.015 255 |
| `--muted-foreground` | 0.46 0.015 255 | 0.74 0.012 255 |
| `--surface-emphasis` | 0.25 0.02 255 | 0.27 0.018 255 |
| `--input` | 0.58 0.015 255 | 0.56 0.015 255 |

Najniższe kontrasty: tekst 5,9:1, obramowanie pola 3,9:1. Detal motywu: podziałka jak na łacie mierniczej przy numerach etapów.

**Zdjęcia (14):** `hero`; `brick`, `timber`, `takeover` po 4 (`-cover`, `-a`, `-b`, `-c`); `company` (plac lub narzędzia). Okładki usług biorą się z realizacji. Bez logo na sprzęcie i rozpoznawalnych osób.

**Ryzyko:** trudno o serię jednej budowy. Opis dopasowujemy do znalezionej serii.

---

## Brief 2: DENTALIS, gabinet stomatologiczny

- **Firma:** dwoje dentystów i higienistka, jeden gabinet w średnim mieście.
- **Odbiorca strony:** odkłada wizytę od dwóch lat, boi się bólu i rachunku.
- **Akcja:** „Umów wizytę”, formularz `visit`.
- **Nastrój:** spokojny, jasny, przewidywalny. Unikamy śnieżnobiałych uśmiechów, modeli i „uśmiechu marzeń”.
- **Zapamiętywane:** pierwsza wizyta opisana minuta po minucie, z ceną podaną przed zabiegiem.

| Strona | Sekcje w kolejności |
| --- | --- |
| Główna | hero ze zdjęciem gabinetu → pierwsza wizyta (4 kroki) → usługi → FAQ → kontakt |
| Usługi | 6 numerowanych kart ze zdjęciem |
| Usługa | okładka → opis → tabela cen i czasu → kontakt |
| Cennik | 4 najczęstsze pozycje → wezwanie |
| Gabinet | hero → zespół (3) → wezwanie |
| Wizyta | formularz `visit` |

**Menu:** Usługi, Cennik, Gabinet, Wizyta. Stopka z godzinami otwarcia.

| Miejsce | PL | EN |
| --- | --- | --- |
| Nagłówek | Najpierw powiemy, co zrobimy i ile to kosztuje | First we tell you what we will do and what it costs |
| Podtytuł | Gabinet dla tych, którzy dawno nie byli. Bez kazań i bez niespodzianek na rachunku. | A dental practice for people who have not been in a while. No lectures and no surprises on the bill. |
| Pierwsza wizyta | Rozmowa, Przegląd, Plan z cenami, Decyzja | Talk, Check-up, Plan with prices, Decision |
| Usługi | Przegląd (`przeglad`), Higienizacja (`higienizacja`), Leczenie próchnicy (`leczenie-prochnicy`), Leczenie kanałowe (`leczenie-kanalowe`), Korony i mosty (`korony-i-mosty`), Dzieci (`dzieci`) | Check-up (`check-up`), Hygiene (`hygiene`), Fillings (`fillings`), Root canal treatment (`root-canal-treatment`), Crowns and bridges (`crowns-and-bridges`), Children (`children`) |

**Cennik:** Przegląd 180 zł; Higienizacja 320 zł; Wypełnienie od 280 zł; Leczenie kanałowe od 900 zł. Dopisek: „Ceny przykładowe, strona demonstracyjna.”

**FAQ (5):** czy będzie bolało; ile trwa pierwsza wizyta; co, gdy plan jest za drogi; jak odwołać wizytę; od jakiego wieku przyjmujecie dzieci.

**Formularz `visit`:** `patient` (lista: dorosły, dziecko; wymagane), `visit_type` (lista: pierwsza wizyta, kontynuacja leczenia; wymagane), `time` (tekst: kiedy ci pasuje). Opis: „Nie wpisuj objawów ani historii leczenia. Zapytamy o nie na miejscu.” Formularz jest punktem wyjścia dla klienta, więc nie zbiera danych o zdrowiu.

| Token | Jasny | Ciemny |
| --- | --- | --- |
| `--background` | 0.985 0.006 210 | 0.2 0.02 228 |
| `--foreground` | 0.25 0.03 230 | 0.94 0.008 210 |
| `--primary` (morski) | 0.46 0.08 215 | 0.82 0.08 200 |
| `--primary-foreground` | 0.99 0.004 210 | 0.21 0.03 228 |
| `--muted-foreground` | 0.47 0.025 225 | 0.75 0.018 215 |
| `--surface-emphasis` | 0.3 0.05 225 | 0.29 0.035 225 |
| `--input` | 0.6 0.025 220 | 0.57 0.02 220 |

Najniższe kontrasty: tekst 6,5:1, obramowanie pola 3,8:1. Fonty: Figtree 400, 500 i 600, razem 6 plików.

**Zdjęcia (8):** `hero` (gabinet w dziennym świetle), `practice` (recepcja), po jednym na usługę: `checkup`, `hygiene`, `filling`, `root-canal`, `crown`, `children`. Narzędzia i wnętrza, bez twarzy, otwartych ust i zdjęć „przed i po”.

**Ryzyko:** informacje o usługach medycznych podlegają ograniczeniom reklamy. Demo nie używa porównań, obietnic ani promocji. Przed wdrożeniem u klienta treść sprawdza prawnik.

---

## Brief 3: LEXORA, kancelaria prawna

- **Firma:** trzyosobowa kancelaria: sprawy rodzinne, spadki, umowy małych firm, spory o zapłatę.
- **Odbiorca strony:** dostał pismo z sądu albo ma podpisać umowę i nie wie, czy potrzebuje prawnika.
- **Akcja:** „Opisz sprawę”, formularz `matter`.
- **Nastrój:** trzeźwy, jasny, dyskretny. Unikamy wagi, młotka, kolumn, łaciny i „kompleksowej obsługi prawnej”.
- **Zapamiętywane:** strona prawie bez zdjęć. Niesie ją duży szeryf i odpowiedzi pisane zwykłym językiem.

| Strona | Sekcje w kolejności |
| --- | --- |
| Główna | hero bez zdjęcia → usługi (lista z numerami) → jak pracujemy (4 zasady) → FAQ → kontakt |
| Usługi | wstęp z lewej, 4 numerowane pozycje z prawej |
| Usługa | opis → „Co przygotować” → „Ile to trwa” → kontakt |
| Kancelaria | hero ze zdjęciem → zespół (3) → wezwanie |
| Kontakt | formularz `matter` |

**Menu:** Usługi, Kancelaria, Kontakt.

| Miejsce | PL | EN |
| --- | --- | --- |
| Nagłówek | Powiemy też, kiedy prawnik nie jest potrzebny | We will also tell you when you do not need a lawyer |
| Podtytuł | Sprawy rodzinne, spadki, umowy i spory o zapłatę. Cenę poznajesz przed rozpoczęciem pracy. | Family matters, inheritance, contracts and payment disputes. You know the price before we start. |
| Zasady | Cena na piśmie, Jedna osoba prowadzi sprawę, Odpowiedź w dwa dni robocze, Pisma po polsku, nie po prawniczemu | Price in writing, One person runs your case, A reply within two working days, Letters in plain language |
| Usługi | Sprawy rodzinne (`sprawy-rodzinne`), Spadki (`spadki`), Umowy dla firm (`umowy-dla-firm`), Odzyskiwanie należności (`odzyskiwanie-naleznosci`) | Family matters (`family-matters`), Inheritance (`inheritance`), Business contracts (`business-contracts`), Debt recovery (`debt-recovery`) |

**FAQ (6):** ile kosztuje pierwsza rozmowa; co przygotować; czy sprawa musi trafić do sądu; kto pozna szczegóły; czy działacie zdalnie; co, gdy termin mija jutro.

**Formularz `matter`:** `area` (lista: rodzina, spadek, umowa, zapłata, nie wiem; wymagane), `deadline` (tekst: czy goni termin). Opis: „Wystarczą dwa zdania. Nie podawaj nazwisk innych osób i nie opisuj szczegółów, zanim porozmawiamy.”

| Token | Jasny | Ciemny |
| --- | --- | --- |
| `--background` | 0.985 0.002 260 | 0.18 0.02 265 |
| `--foreground` | 0.22 0.03 265 | 0.94 0.006 260 |
| `--primary` (granat) | 0.33 0.09 265 | 0.82 0.06 262 |
| `--primary-foreground` | 0.985 0.002 260 | 0.2 0.03 265 |
| `--muted-foreground` | 0.46 0.025 262 | 0.74 0.018 262 |
| `--surface-emphasis` | 0.24 0.05 265 | 0.27 0.035 265 |
| `--input` | 0.6 0.02 262 | 0.56 0.02 262 |

Najniższe kontrasty: tekst 6,8:1, obramowanie pola 3,8:1. Fonty: Source Serif 4 i Source Sans 3, po 400 i 600, razem 8 plików. Motyw zmienia `--heading-display-weight` na 400. Detal: cienka podwójna linia nad stopką.

**Zdjęcia (2):** `hero-social` (biurko z papierami, tylko podgląd w social media), `office` (pokój spotkań bez ludzi).

**Ryzyka:** hero bez zdjęcia jest wyśrodkowane i może wyjść generycznie, jak w dawnym prototypie Sygnału. Sprawdzamy to na pierwszych zrzutach. Jeśli nie przejdzie, dodajemy zdjęcie, a nie nowy układ. Reklamę kancelarii ograniczają zasady etyki zawodowej, więc u klienta treść zatwierdza on sam.

---

## Brief 4: LUMIÈRE, beauty i SPA

- **Firma:** gabinet z czterema pokojami zabiegowymi. Twarz, ciało, masaż, dłonie.
- **Odbiorca strony:** chce zarezerwować zabieg dla siebie albo w prezencie i najpierw sprawdza cenę oraz czas.
- **Akcja:** „Zarezerwuj termin”, formularz `booking`.
- **Nastrój:** przyciemniony, powolny, dotykowy. Unikamy płatków róż, kamieni z orchideą, złota i „chwili tylko dla ciebie”.
- **Zapamiętywane:** makrofotografia na cały ekran, a na niej duży szeryf.

| Strona | Sekcje w kolejności |
| --- | --- |
| Główna | hero na pełną szerokość → usługi (duża numerowana lista) → przebieg wizyty (3) → FAQ → kontakt |
| Usługi | duża numerowana lista 5 pozycji |
| Usługa | okładka → opis → tabela: czas, cena, przeciwwskazania → kontakt |
| Cennik | 4 pozycje → wezwanie |
| Miejsce | hero → zespół (3) → wezwanie |
| Rezerwacja | formularz `booking` |

**Menu:** Usługi, Cennik, Miejsce, Rezerwacja. Stopka z godzinami i znakiem LUMIÈRE na całą szerokość.

| Miejsce | PL | EN |
| --- | --- | --- |
| Nagłówek | Godzina, w której nikt nic nie chce | An hour when nobody wants anything |
| Podtytuł | Zabiegi na twarz, ciało i dłonie. Czas i cena są podane od razu, telefon zostaje w szafce. | Treatments for face, body and hands. Time and price are stated up front, the phone stays in the locker. |
| Przebieg | Krótka rozmowa, Zabieg, Herbata bez pośpiechu | A short talk, The treatment, Tea without hurry |
| Usługi | Zabieg na twarz (`zabieg-na-twarz`), Masaż (`masaz`), Peeling ciała (`peeling-ciala`), Dłonie (`dlonie`), Wizyta we dwoje (`wizyta-we-dwoje`) | Facial (`facial`), Massage (`massage`), Body scrub (`body-scrub`), Hands (`hands`), Visit for two (`visit-for-two`) |

**Cennik:** Zabieg na twarz, 60 min, 260 zł; Masaż, 60 min, 240 zł; Dłonie, 45 min, 130 zł; Wizyta we dwoje, 90 min, 520 zł. Dopisek jak w DENTALIS.

**FAQ (5):** jak odwołać wizytę; co zabrać; czy można przyjść w ciąży; jak kupić voucher; czy jest parking.

**Formularz `booking`:** `treatment` (lista pięciu usług; wymagane), `people` (lista: jedna osoba, dwie osoby; wymagane), `time` (tekst: dzień i pora). Opis: „O zdrowie i przeciwwskazania zapytamy na miejscu, nie wpisuj ich tutaj.”

| Token | Jasny | Ciemny |
| --- | --- | --- |
| `--background` | 0.96 0.006 340 | 0.19 0.018 340 |
| `--foreground` | 0.24 0.03 340 | 0.94 0.008 345 |
| `--primary` (śliwka) | 0.39 0.09 345 | 0.84 0.06 350 |
| `--primary-foreground` | 0.98 0.004 340 | 0.21 0.03 340 |
| `--muted-foreground` | 0.47 0.025 342 | 0.75 0.018 345 |
| `--surface-emphasis` | 0.27 0.05 342 | 0.28 0.035 342 |
| `--input` | 0.6 0.02 342 | 0.57 0.02 342 |

Najniższe kontrasty: tekst 6,1:1, obramowanie pola 3,5:1. Fonty: Cormorant Garamond 400 i 500, Mulish 400 i 600, razem 8 plików. Motyw zmienia `--heading-display-weight` na 500 (cienki szeryf ginie na zdjęciu) i `--section-scale` na 1.75. Bez dekoracji stopki, żeby nie powtarzać podziałki FORMY.

**Zdjęcia (7):** `hero` (tkanina lub woda z bliska, spokojne miejsce na tekst), `place` (pokój zabiegowy), `face`, `massage`, `scrub`, `hands`, `two`. Dozwolone dłonie i plecy, bez twarzy.

**Ryzyko:** największe podobieństwo do FORMY. Jeśli porównanie zrzutów nie pokaże 3 różnic, wracamy do B5.

---

## Kolejność

```text
S1 → S2 ─→ NORDHAUS A → B → odbiór
S3 ───────┐
S4 ───────┴→ DENTALIS A → B → odbiór → LEXORA A → B → odbiór → LUMIÈRE A → B → odbiór
```

- S3 i S4 można robić równolegle z NORDHAUS. LEXORA i LUMIÈRE wymagają S3, ale nie S4.
- Serwer dem (PR 5 i 6 z planu podziału) nie blokuje budowania. Blokuje publikację.
- Przed każdym demem powstaje z tego dokumentu brief, a gdy wdraża słabszy model, także szczegółowy plan z pełnym kodem, jak `forma-pr4` i `forma-pr5`. Nie piszemy czterech naraz: każde demo poprawi następne.

## Na co uważać przy review

1. Demo bez realizacji: `/projects` działa i jest w mapie strony, ale pusta. Nie może do niej prowadzić żaden link w menu ani na stronie głównej.
2. Wysyłka formularza dema: gość widzi komunikat o trybie demonstracyjnym, nie sukces. Dotyczy też nowych pól.
3. Długi opis usługi w sekcji na stronie głównej: karty na 360 px nie mogą zamienić się w ścianę tekstu. Opis usługi do 220 znaków, reszta w treści.
4. Szeryf i polskie znaki: „ą”, „ł” i „ż” w nagłówku z właściwego kroju, nie z zastępczego.
5. Instalacja z domyślnym angielskim: rekord usługi dostaje angielskie teksty, a polskie stają się tłumaczeniem. Pytania FAQ i etykiety formularza muszą wtedy też być w obu językach (test w S2).

## Odrzucone warianty

| Wariant | Powód |
| --- | --- |
| Realizacje jako „sprawy” lub „metamorfozy” | Wymagałyby innych nagłówków w katalogu, a w praktyce zgód pacjentów i tajemnicy zawodowej. |
| Nowa kompozycja dla każdego dema | Trzy z czterech da się odróżnić motywem, krojem i zdjęciami. |
| Kalendarz rezerwacji | Zewnętrzna usługa na stronie demonstracyjnej i osobny zakres. |
| Teksty branżowe w panelu | Wymaga pól, walidacji i edytora; żaden klient o to jeszcze nie prosił. |
| Wszystkie cztery dema jednym PR-em | Błąd w schemacie trzeba by poprawiać cztery razy. |

## Niesprawdzone

- Czy dla czterech dem znajdą się pasujące serie zdjęć na Unsplash.
- Licencje i dostępność `latin-ext` dla Figtree, Source Serif 4, Source Sans 3, Cormorant Garamond i Mulish.
- Podobieństwo nazw NORDHAUS, DENTALIS, LEXORA i LUMIÈRE do istniejących firm. Wszystkie brzmią jak prawdziwe marki; sprawdzić przed publikacją.
- Wpływ S3 na budżet JS strony głównej.
- Wygląd Industrial i Professional ze zdjęciami: dawne prototypy miały 3,8 i 3,0 przy progu 4.
- Osobne znalezisko: motyw Holiday w trybie ciemnym ma 3,87:1 dla `--primary` na tle, poniżej 4,5:1 dla linków. Nie należy do tego planu.
