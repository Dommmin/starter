# Rozszerzenia artykułów (faza 1.9) — projekt

Data: 2026-12-08. Status: **zaakceptowany przez właściciela 2026-12-08** (z ramkami CTA i zmianami w bazie). Nic nie jest wdrożone.
Kierunek: [plan 20](../../foundation/20-starter-modules-and-blog-migration.md), sekcja 1.9.

## Po co

Blog przenoszony na starter ma serie, powiązane i sąsiednie wpisy, spis treści i czas czytania.
Bez nich import zgubi części serii, a czytelnik straci nawigację. Właściciel chce, żeby klient
konfigurował to sam w panelu, bez programisty.

## Cele

- Serie zakładane i nazywane w panelu, w każdym języku.
- Pod artykułem: powiązane wpisy, poprzedni i następny, ramka z wezwaniem do działania.
- Nad treścią: czas czytania, części serii, spis treści.
- Każdy element można wyłączyć w ustawieniach strony.

## Poza zakresem

Osobna strona serii, statystyki kliknięć, ręczne wybieranie powiązanych wpisów, ramki na stronach
innych niż artykuł, import z bloga (faza 2).

Porażką byłoby: szkic widoczny przez serię lub powiązane, albo przekroczenie budżetu JS (400 KB).

## Podejścia: serie

| | Opis | Zysk | Koszt |
|---|---|---|---|
| **A (wybrane)** | Tabela serii i ekran w panelu | Klient sam dodaje serie | Migracja i ekran |
| B | Pola we wpisie, nazwy w konfiguracji (jak blog) | Mniej pracy | Nowa seria wymaga wdrożenia |
| C | Później | Nic teraz | Import gubi części serii |

## Zachowanie

- **Seria:** nazwa w każdym języku (jak nazwy tagów). Artykuł należy najwyżej do jednej serii i ma
  numer części, wspólny dla wszystkich języków. Numer w serii nie może się powtórzyć.
- Ramka serii pokazuje tylko części opublikowane w języku czytelnika, po numerze, z zaznaczoną
  bieżącą. Przy jednej widocznej części ramki nie ma.
- Usunięcie serii zostawia artykuły bez serii. Kopia artykułu nie dziedziczy serii.
- **Powiązane:** do 3 opublikowanych wpisów w tym samym języku, od największej liczby wspólnych
  tagów, potem od najnowszych. Bez tagów sekcji nie ma.
- **Poprzedni i następny:** po dacie publikacji w tym samym języku.
- **Czas czytania:** z liczby słów (200 na minutę, zaokrąglenie w górę), liczony przy wyświetlaniu.
- **Spis treści:** z nagłówków drugiego poziomu, od trzech nagłówków. Doprecyzowane w planie:
  tytuły przychodzą z serwera (są w SSR, treść nie przeskakuje po załadowaniu), a odnośniki
  uaktywnia przeglądarka. Działa dla treści markdown i Tiptap.
- **Ramka CTA** (moja propozycja, patrz niżej): klient tworzy ramki w panelu (tytuł, tekst, napis
  i adres przycisku w każdym języku), przypina je do tagów i może oznaczyć jedną jako domyślną.
  Artykuł pokazuje pierwszą włączoną ramkę pasującą do jego tagów według ustalonej kolejności,
  inaczej domyślną, inaczej żadnej. Adres: ścieżka względna lub `http(s)`.
- **Ustawienia strony:** przełączniki czasu czytania, spisu treści, powiązanych i sąsiednich wpisów;
  domyślnie włączone. Serię i CTA wyłącza brak wpisu.
- **Podgląd szkicu:** pokazuje czas czytania i spis treści, bez serii, powiązanych i sąsiednich.

## Zmiana wobec wcześniejszej propozycji

Proponowałem zostawić CTA w projekcie bloga, bo tam to sztywna lista słów kluczowych. Po zasadzie
„klient konfiguruje sam” proponuję ogólną ramkę w panelu zamiast tej listy. Można ją wyciąć
z zakresu bez wpływu na resztę.

## Dane (HIGH-RISK, wymaga zgody)

- `article_series`: `name` (JSON per język), znaczniki czasu.
- `articles.series_id` (null, czyszczone po usunięciu serii), `articles.series_part` (null).
- `article_ctas`: treści per język (JSON), `is_default`, `enabled`, `sort_order`, znaczniki czasu.
- `article_cta_tag`: `article_cta_id`, `tag_id`.
- `site_settings.article_display` (JSON z czterema przełącznikami; brak = wszystko włączone).

Bez nowych uprawnień i paczek: serie i ramki obsługują osoby z uprawnieniami do artykułów
(podgląd: lista; redaktor: tworzenie i edycja; administrator: także usuwanie).

## Ograniczenia

Prymitywy DS (ADR-019), light i dark, katalogi en/pl/de, treść w SSR,
komunikaty i stany puste w panelu, audyt zmian serii i ramek.

## Zostawione do planu

Nazwy klas i tras, wygląd, sposób wyboru serii w formularzu, zachowanie rewizji i eksportu
(tak jak dziś tagi).
