# Lead magnety: materiały za zapis na newsletter

Status: propozycja do akceptacji (migracje, publiczny formularz, dane subskrybentów).
Data: 2026-12-18. Zależy od: `2026-12-18-newsletter-ses-sending-design.md` (PR #276).

## Intencja

Blog (`dominik-dev`) ma oferować kilka materiałów do pobrania (checklista, szablon, ebook) w zamian
za zapis na newsletter, w miejscu, gdzie czytelnik czyta o danym temacie. Funkcja powstaje w
starterze za przełącznikiem modułu, a blog włącza ją po synchronizacji. Klienci startera dostają
ją później bez dodatkowej pracy (decyzja właściciela 2026-12-18: wspólny kod, synchronizacja bez
konfliktów). Wzorzec rynkowy: Kit (oddzielny mail z materiałem dla każdego formularza, content
upgrade pod wpisem), beehiiv (materiał z formularzem i stroną z podziękowaniem), HubSpot (strona
oferty z zajawką i krótkim formularzem).

## Cele

- Wiele materiałów zamiast jednego pliku w ustawieniach.
- Materiał dopasowany do tematu: istniejące „Call to action” pod artykułem (`ArticleCta`,
  dobierane po tagach) może zamiast linku pokazać formularz materiału.
- Osobna strona materiału `/materialy/{slug}` (SSR, gotowa do linkowania z social mediów).
- Każdy zapis dostaje dokładnie ten materiał, o który prosił, także osoba już zapisana.
- Statystyki w panelu dla każdego materiału: prośby, potwierdzenia, pobrania.

## Poza zakresem

- Popupy, okienka przy wyjściu, paski u góry strony.
- Sekwencje i automatyzacje maili (np. powitanie po 3 dniach).
- Ukrywanie treści artykułu za formularzem.
- Tryb „zapis trafia do skrzynki zapytań” dla klientów (moduł kontaktu); osobna specyfikacja.
- Grupy MailerLite dla każdego materiału.
- Sekcja materiału w kreatorze stron (`HomeSectionType`); można dodać później.

## Anty-cele

- Wersja „tylko dla bloga” tego kodu.
- Link do pliku działający bez potwierdzonego zapisu albo bez wygaśnięcia.
- Formularz, który zdradza, czy adres był już zapisany.
- Plik wysyłany przed wynikiem skanu (gdy skaner jest włączony).

## Podejścia

| | Wybór |
|---|---|
| **A. Starter, moduł `lead_magnets` (domyślnie wyłączony), materiały jako osobny model + rozszerzenie `ArticleCta`** | **wybrane 2026-12-18** |
| B. Najpierw tylko blog, potem przeniesienie do startera | odrzucone: rozjazd tych samych plików, konflikty przy każdej synchronizacji |
| C. Rozbudowa obecnego pojedynczego pliku w `newsletter_settings` (np. lista plików w JSON) | odrzucone: brak strony materiału, statystyk i powiązania z tematem |

## Stan dziś

- `newsletter_settings.lead_magnet_media_id`: jeden plik, link w mailu `SubscriptionConfirmed`,
  pobieranie przez podpisany link `newsletter.download` dla aktywnego subskrybenta, gdy
  `MediaAsset::hasPassedScan()`.
- Zapis tylko w stopce (`NewsletterSubscriptionController`, źródło `'footer'`), z honeypotem,
  Turnstile i throttlingiem; odpowiedź nie zdradza stanu adresu.
- `Subscribe`: dla `active` nic nie robi, więc dziś osoba zapisana nie dostałaby nowego materiału.
- `ArticleCta`: treść w każdym języku (`title`, `text`, `button_label`, `url`), domyślne i po
  tagach, włącz/wyłącz, kolejność.
- Moduły przez `config/modules.php` + enum `Module`; `MODULE_NEWSLETTER=false` oznacza tryb
  „tylko MailerLite” bez lokalnej listy.

## Projekt

### Moduł

`MODULE_LEAD_MAGNETS` (domyślnie `false`) w `config/modules.php` i `Module::LeadMagnets`. Działa
tylko razem z `newsletter` (lokalna lista i podwójne potwierdzenie); bez niego trasy i panel
materiałów dają 404, a dobór CTA pod artykułem pomija CTA z materiałem (zapytanie wyboru, nie
tylko render), więc artykuł dostaje kolejne pasujące albo domyślne CTA. (Decyzja implementującego.)

Obecny „Plik powitalny” (`newsletter_settings.lead_magnet_media_id`, link w
`SubscriptionConfirmed`, trasa `newsletter.download`) zostaje bez zmian, niezależnie od modułu.
Materiały są dodatkiem, nie zastępstwem; bez migracji danych i bez nowej kolumny dla stopki.
Wdrożenie nie zmienia niczego u nikogo, kto nie włączy modułu. (Decyzja implementującego.)

### Dane (migracje addytywne)

`lead_magnets`:

| Kolumna | Uwagi |
|---|---|
| `id` | |
| `slug` | unikalny, `[a-z0-9-]`, adres strony materiału |
| `content` | JSON w każdym języku: `title`, `description` (krótki tekst), `cta_label` |
| `media_asset_id` | plik z biblioteki (nie obraz), FK `nullOnDelete` |
| `cover_media_id` | opcjonalna okładka (obraz), FK `nullOnDelete` |
| `enabled` | bool |
| `timestamps`, `updated_by` | jak w innych modułach panelu |

`lead_magnet_requests` (kto o co prosił):

| Kolumna | Uwagi |
|---|---|
| `id` | |
| `lead_magnet_id` | FK `cascadeOnDelete` |
| `newsletter_subscriber_id` | FK `cascadeOnDelete` (usunięcie subskrybenta usuwa ślady) |
| `source` | `string(50)`: `article`, `page` |
| `requested_at`, `delivered_at`, `last_sent_at`, `first_downloaded_at` | `delivered_at` = pierwszy mail z linkiem |
| unikalny (`lead_magnet_id`, `newsletter_subscriber_id`) | ponowna prośba aktualizuje `requested_at` |

`article_ctas.lead_magnet_id`: nullable FK `nullOnDelete`. Gdy ustawione, CTA pokazuje formularz
materiału zamiast linku (`url` i `button_label` niewymagane).

`lead_magnet_requests.last_sent_at` (zamiast samego `delivered_at` do limitu): czas ostatniego
wysłania maila z linkiem; `requested_at` aktualizuje się przy każdej prośbie, ale limit 10 minut
liczy się od `last_sent_at`, więc powtarzane prośby nie przesuwają okna.

### Przepływ zapisu

1. Formularz (artykuł, strona materiału) wysyła e-mail, zgodę, `lead_magnet` (slug) i
   źródło. Te same zabezpieczenia co stopka: honeypot, Turnstile, throttle, ta sama odpowiedź
   niezależnie od stanu adresu.
2. `RequestLeadMagnet` (nowa akcja): zapis lub odświeżenie `lead_magnet_requests`, potem:
   - nowy / `pending` / `unsubscribed` / `bounced` / `complained`: dotychczasowe `Subscribe`
     (potwierdzenie zapisu); źródło subskrybenta `magnet:{slug}` tylko przy pierwszym zapisie;
   - `active`: od razu mail `LeadMagnetDelivery` z linkiem (bez ponownego potwierdzania).
3. `ConfirmSubscriber`: nadal jeden mail `SubscriptionConfirmed`. Gdy subskrybent ma niedostarczone
   prośby, mail zawiera linki do tych materiałów zamiast pliku powitalnego i oznacza je jako
   dostarczone; bez próśb zachowuje się jak dziś (plik powitalny, jeśli ustawiony). Czytelnik
   dostaje jeden mail, nie dwa. (Decyzja implementującego.)
4. Osoba już `active` dostaje osobny mail `LeadMagnetDelivery`. Ten mail dziedziczy po `NewsletterMail` (SES, limit tempa, ponawianie, wypis);
   `shouldSend` tylko dla `active` i materiału `enabled` z plikiem po skanie. Ustawia `delivered_at`.
5. Pobranie: podpisany link `lead-magnets.download` (subskrybent + materiał, ważność jak dziś w
   `NewsletterLinks`), 404 gdy subskrybent nie jest `active`, materiał wyłączony, plik bez skanu
   albo brak prośby. Pierwsze pobranie ustawia `first_downloaded_at`.

Ochrona przed nadużyciem: osoba `active` może poprosić o ten sam materiał najwyżej raz na 10 minut
(jak `RESEND_MINUTES` w `Subscribe`); throttle trasy jak w stopce.

### Strony i komponenty publiczne

- `/materialy/{slug}` (lokalizowane jak inne trasy treści, SSR, meta i OG z okładki): tytuł,
  opis, okładka, formularz, informacja o newsletterze i wypisie. Po wysłaniu ten sam ekran z
  podziękowaniem („sprawdź skrzynkę”). Wyłączony materiał: 404.
- Pod artykułem: CTA z materiałem renderuje tytuł, tekst i formularz w miejscu (bez przejścia na
  inną stronę), źródło `article`.
- Stopka: bez zmian (dotychczasowy zapis i plik powitalny).
- Komponenty z publicznego API DS; nowy komponent formularza materiału tylko jako złożenie
  istniejących prymitywów (bez nowych tokenów/wariantów).

### Panel

- „Newsletter → Materiały”: lista (tytuł, slug, włączony, prośby, potwierdzone, pobrania), formularz
  (treści w każdym języku, plik, okładka, slug, włączony), podgląd adresu strony materiału.
  Uprawnienia jak ustawienia newslettera (`updateSettings`); odczyt statystyk jak lista
  subskrybentów (`viewAny`).
- Formularz CTA artykułu: wybór „link” albo „materiał” (lista włączonych materiałów).
- Ustawienia newslettera: bez zmian („Plik powitalny” zostaje).
- Audyt zmian materiałów jak w innych zasobach panelu.

## Testy (Pest, SQLite; migracje także MySQL)

- Prośba nowego adresu: potwierdzenie zapisu, po potwierdzeniu mail z tym materiałem, `delivered_at`.
- Prośba osoby `active`: mail od razu, bez potwierdzenia; druga prośba w 10 minut nic nie wysyła.
- Ta sama odpowiedź HTTP dla nowego, aktywnego i wypisanego adresu.
- Pobranie: działa dla aktywnego z prośbą; 404 bez prośby, po wypisie, dla wyłączonego materiału,
  pliku bez skanu, z wygasłym lub zmienionym podpisem.
- CTA z materiałem renderuje formularz; z wyłączonym modułem nie.
- Z wyłączonym modułem: plik powitalny działa jak dziś, CTA z materiałem jest pomijane w doborze.
- Potwierdzenie z prośbą o materiał: jeden mail z linkiem do materiału, bez pliku powitalnego.
- Powtarzane prośby co minutę nie blokują wysyłki na stałe (limit od `last_sent_at`).
- Panel: role bez uprawnień dostają 403 i nic się nie zmienia; statystyki liczą się poprawnie.
- Usunięcie subskrybenta usuwa jego prośby.
- E2E (Playwright): strona materiału → formularz → Mailpit → potwierdzenie → mail z materiałem →
  pobranie.

## Synchronizacja z blogiem

Kod tylko w starterze; blog po zaległej synchronizacji włącza `MODULE_LEAD_MAGNETS=true` i tworzy
materiały w panelu. Żadnych plików tylko w blogu.

## Wymagane zgody

- Migracje addytywne: `lead_magnets`, `lead_magnet_requests`, `article_ctas.lead_magnet_id`
  (bez migracji danych i bez zmian w `newsletter_settings`).
- Nowe dane osobowe w powiązaniu: kto pobrał który materiał (retencja = do usunięcia subskrybenta).
- Nowe publiczne trasy: strona materiału, zapis, podpisane pobranie.

## Dla implementującego

Nazwy klas i plików, kształt komponentów w DS, kolejność PR-ów (proponowane: 1. dane + przepływ +
pobieranie, 2. panel, 3. strony publiczne i CTA + E2E; albo jeden zbiorczy PR z commitami per
krok, zgodnie z praktyką repo).
