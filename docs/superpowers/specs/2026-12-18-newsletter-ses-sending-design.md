# Wysyłka newslettera przez Amazon SES (SMTP)

Status: propozycja do akceptacji (migracja, sekrety, publiczny webhook).
Data: 2026-12-18. Wzorzec: moduł newslettera igrit (KAN-319, `api_core`).

## Intencja

Newsletter (prośba o potwierdzenie, mail „zapis potwierdzony” z ewentualnym linkiem do pliku
powitalnego, nowy artykuł) ma móc wychodzić przez Amazon SES za
ok. 0,10 USD / 1000 maili zamiast przez abonament (MailerLite) albo zwykłą pocztę serwera. Funkcja
powstaje w starterze jako wspólna baza; blog (`dominik-dev`) dostaje ją zwykłą synchronizacją z
`develop` startera, bez własnego kodu. Właściciel strony włącza SES w panelu (klient konfiguruje
sam), bez edycji `.env` i restartu.

## Cele

- W ustawieniach newslettera wybór sposobu wysyłki: „poczta aplikacji” (domyślnie, jak dziś) albo
  „Amazon SES”.
- SES przez interfejs SMTP Amazona (`email-smtp.<region>.amazonaws.com`, port 587, TLS) zwykłym
  mailerem `smtp` Laravela, bez nowej zależności.
- Twarde odbicia i skargi z SES (SNS → webhook) blokują adres w bazie subskrybentów.
- Wysyłka nie przekracza limitu tempa konta SES.
- Przycisk „wyślij test” sprawdza dane SES przed włączeniem.

## Poza zakresem

- `aws/aws-sdk-php` i wysyłka przez API SES (odrzucony wariant B).
- Inne maile aplikacji (reset hasła, powiadomienia z formularza, raporty) zostają na poczcie
  aplikacji.
- Śledzenie otwarć i kliknięć, test A/B, edytor kampanii, import list (są w igrit, tu niepotrzebne).
- Zarządzanie dziennym limitem SES (przekroczenie kończy się błędem SES i ponowieniami joba).
- Lead magnety z wieloma materiałami (osobna specyfikacja po tej).
- Usuwanie integracji MailerLite: zostaje jako niezależna synchronizacja adresów.

## Anty-cele

- Rozjazd starter/blog: żadnej gałęzi „tylko dla bloga” w tym obszarze.
- Sekret w odpowiedzi, logu, audycie lub propsach Inertii.
- Webhook, który przyjmie niepodpisaną wiadomość albo pobierze dowolny URL (SSRF).
- Wypisany lub zablokowany adres dostaje mail, bo zmienił się status w trakcie wysyłki.

## Podejścia

| | Wybór |
|---|---|
| **A. SES przez SMTP + webhook SNS z weryfikacją `openssl`** | **wybrane 2026-12-18**: bez nowej zależności, konfiguracja w panelu |
| B. SES przez API (`aws/aws-sdk-php`, transport `ses`) | odrzucone: duża zależność dla każdego klienta, przy małych listach bez zysku |
| C. Tylko `.env` (`NEWSLETTER_MAILER=ses`, jak igrit) | odrzucone: sprzeczne z konfiguracją w panelu, każdy klient wymaga dostępu do serwera |

## Stan dziś (starter = blog w tym obszarze)

- Wszystkie maile newslettera dziedziczą po `App\Notifications\Newsletter\NewsletterMail`
  (`ConfirmSubscription`, `SubscriptionConfirmed`, `NewArticle`), kolejkowane, szyfrowane,
  `tries = 3`. Nagłówki `List-Unsubscribe` + `List-Unsubscribe-Post` już są (`withUnsubscribe`).
- `FanOutArticleNewsletter` kolejkuje powiadomienia paczkami po 200; nie ogranicza tempa.
- `NewsletterSetting` (singleton, sekrety `encrypted` i `$hidden`), zapis przez
  `UpdateNewsletterSettings` z audytem `redacted()`; puste pole sekretu zachowuje wartość.
- Statusy subskrybenta: `pending`, `active`, `unsubscribed` (`string(20)`).
- Wzorzec publicznego webhooka: `/webhooks/mailerlite` (wyjątek CSRF w `bootstrap/app.php`).

## Projekt

### Ustawienia (migracja addytywna `newsletter_settings`)

| Kolumna | Typ | Uwagi |
|---|---|---|
| `delivery` | `string(20)` default `app` | `app` / `ses` (enum `NewsletterDelivery`) |
| `ses_region` | `string(30)` null | allowlista regionów SES z SMTP |
| `ses_smtp_username` | `text` null | `encrypted`, `$hidden` |
| `ses_smtp_password` | `text` null | `encrypted`, `$hidden` |
| `ses_configuration_set` | `string(64)` null | opcjonalny, wysyłany nagłówkiem `X-SES-CONFIGURATION-SET` |
| `ses_sns_topic_arn` | `string(256)` null | jedyny temat akceptowany przez webhook; pusty = webhook wyłączony |
| `ses_rate_per_second` | `unsignedSmallInteger` default 10 | 1–50; limit konta SES |
| `from_name` | `string(100)` null | nazwa nadawcy newslettera; pusta = `MAIL_FROM_NAME` |
| `from_address` | `string(254)` null | adres nadawcy newslettera; pusty = `MAIL_FROM_ADDRESS` |

Nadawca (decyzja właściciela 2026-12-18): nazwa i adres w panelu, wspólne dla obu sposobów
wysyłki; puste pola oznaczają nadawcę aplikacji. Przy SES domena adresu musi być zweryfikowana w
SES (podpowiedź w panelu, błąd widoczny w „wyślij test”). Włączenie `ses` wymaga kompletu: region, login, hasło (walidacja w
FormRequest). Zapis i audyt jak dotychczasowe sekrety.

### Wybór mailera

Jedno miejsce: `NewsletterMail` wybiera mailer na etapie budowania wiadomości (np. `toMail` →
`MailMessage::mailer(...)`). Gdy `delivery = ses`, mailer `newsletter-ses` jest konfigurowany w
locie z bieżących ustawień i czyszczony (`Mail::purge`), żeby długo działający worker kolejki
widział zmianę bez restartu. Szczegół mechanizmu należy do implementującego; warunek: zmiana w
panelu działa od następnego wysłanego maila.

Przed wysłaniem każdego maila (nie tylko przy kolejkowaniu) sprawdzany jest status subskrybenta:
`NewArticle` tylko do `active`; `ConfirmSubscription` tylko do `pending`. Inaczej mail jest
pomijany bez błędu (poprawka luki opisanej w przeglądzie igrit).

### Tempo

Middleware `RateLimited` (lub `Redis::throttle`) na powiadomieniach newslettera z limitem
`ses_rate_per_second`, wspólnym dla całej aplikacji. Zwolniony job wraca do kolejki zamiast
spalać próbę (`releaseAfter`). Przy `delivery = app` limiter też działa (nie szkodzi, chroni
zwykły SMTP).

Ponowienia (decyzja implementującego, do korekty): `NewsletterMail` przechodzi z `tries = 3` na
`retryUntil` = 24 h z rosnącym backoffem (np. 1 min → 15 min → 1 h), bo zwolnienia limitera i
chwilowe odmowy SES (limit dzienny, throttling) nie mogą zgubić końcówki wysyłki. Po 24 h mail
trafia do `failed_jobs` i jest liczony w logu; narzędzie „wyślij ponownie” poza zakresem.

### Odbicia i skargi

- Nowe statusy `NewsletterStatus::Bounced`, `NewsletterStatus::Complained` (bez nowej tabeli:
  każdy odbiorca newslettera ma rekord). Etykiety w PL/EN/DE, filtr w panelu, eksport CSV.
- `POST /webhooks/ses` (wyjątek CSRF, throttle), weryfikacja jak w igrit z poprawkami:
  `TopicArn` równy ustawieniu; `SigningCertURL` i `SubscribeURL` tylko `https://sns.<region>.amazonaws.com`
  (host walidowany dla obu, w igrit brakuje tego dla `SubscribeURL`); podpis SNS v1/v2 przez
  `openssl_verify`; certyfikat w cache 24 h.
- `SubscriptionConfirmation` → jednorazowe `GET SubscribeURL`. `Notification`: `Bounce` z
  `bounceType = Permanent` → `Bounced`; `Complaint` → `Complained`; miękkie odbicia ignorowane.
  Zmiana statusu wysyła wypis do MailerLite (istniejący `SyncNewsletterSubscriber`), jeśli
  skonfigurowany.
- Nieznany adres lub zła wiadomość: odpowiedź 200/403 bez szczegółów; nic się nie zmienia.
- `Bounced`/`Complained` są trwałe: `Unsubscribe` (link, webhook MailerLite) ich nie nadpisuje.
  Webhook MailerLite mapuje swoje zdarzenia bounce/spam na te statusy zamiast na
  `Unsubscribed`. (Decyzja implementującego, do korekty.)
- Ponowny zapis z adresu `Bounced`/`Complained` traktujemy jak nową zgodę (jak `unsubscribed`):
  nowy mail potwierdzający. (Decyzja implementującego, do korekty.)

### Panel

Sekcja „Wysyłka” na stronie ustawień newslettera z publicznego API DS: przełącznik sposobu,
pola SES (sekrety jako puste pola „zostaw, aby nie zmieniać”), adres webhooka do skopiowania
(z `route()`), przycisk „Wyślij test na mój adres” (synchroniczny, z czytelnym błędem SMTP bez
sekretów). Test używa wartości z formularza, a puste pola sekretów uzupełnia zapisanymi, więc
działa przed zapisaniem `delivery = ses` (osobny endpoint, bez zapisu). (Decyzja implementującego.) Bez nowych tokenów i wariantów DS.

## Testy (Pest, SQLite)

- Ustawienia: walidacja kompletu SES, sekrety nie wracają w propsach, audyt bez wartości, puste
  pole zachowuje sekret, odmowa dla roli bez uprawnienia.
- Mailer: przy `ses` mail newslettera idzie mailerem SES, inne maile aplikacji nie; zmiana
  ustawień działa bez nowego procesu (dwa wysłania w jednym teście).
- Status w chwili wysyłki: wypisany po zakolejkowaniu nie dostaje `NewArticle`.
- Webhook: zły temat / zły host certyfikatu / zły podpis → brak zmiany; `SubscribeURL` spoza
  `sns.*.amazonaws.com` nie jest pobierany; twarde odbicie → `Bounced`; miękkie → bez zmian;
  skarga → `Complained` (podpis na fixture z wygenerowanym kluczem testowym, `Http::fake`).
- Fan-out pomija `Bounced`/`Complained`.

## Synchronizacja ze blogiem

1. Najpierw zaległa synchronizacja bloga ze starterem (blog jest 134 commity za `develop`).
2. Funkcja tylko w starterze; blog przyjmuje ją merge'em bez zmian w tych plikach.
3. Na blogu: konfiguracja SES w panelu (domena, DKIM, wyjście z sandboxa, temat SNS) po stronie
   właściciela; agent nie dostaje kluczy AWS.

## Wymagane zgody

- Migracja addytywna `newsletter_settings` (9 kolumn) i nowe wartości statusu.
- Przechowywanie danych SMTP SES w bazie (szyfrowane `APP_KEY`).
- Publiczny webhook `/webhooks/ses` i wychodzące żądania do `sns.*.amazonaws.com`.

## Dla implementującego

Nazwy klas i plików, dokładny mechanizm konfiguracji mailera w locie, kształt formularza w DS,
kolejność PR-ów (proponowane 2: backend+webhook, panel).
