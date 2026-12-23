# Nowy klient w 5 dni

Jedna strona dla osoby, która stawia stronę klienta na starterze. Zakres: wizytówka lub mała strona firmowa z panelem, blogiem, formularzami i stronami prawnymi; bez płatności, dynamicznego RBAC, page buildera i multi-tenancy. Szczegóły komend: [README](../../README.md), deploy: [dokument 10](10-local-environment-deployment-and-logs.md), ops: [dokument 06](06-devops-observability-and-release.md).

## Przed dniem 1 — od klienta

- [ ] Nazwa firmy, logo (SVG lub PNG ≥ 512 px), kolor marki, języki strony, domena.
- [ ] Dane firmy: adres, NIP, telefon, e-mail kontaktowy, godziny otwarcia, link do mapy.
- [ ] Teksty: strona główna (hero, oferta, o nas), 3–5 pytań FAQ, opcjonalnie 1–2 artykuły; zdjęcia z prawami do użycia.
- [ ] Kto odbiera leady (do 5 adresów), czy webhook do CRM, treść auto-odpowiedzi.
- [ ] Osoby do panelu i ich role: admin (z 2FA), redaktor, viewer (tylko podgląd).

## Dzień 1 — repo i start lokalny

1. Nowe repo klienta z kopii startera (propagacja aktualizacji: sekcja „Aktualizacje startera” niżej).
2. `make setup`, `make doctor`.
3. `make init-project ARGS='--name="Firma" --locales=pl,en --default-locale=pl --theme=ocean --admin-email=… --admin-name=… --write-env --dry-run'`, po przejrzeniu planu bez `--dry-run`. Dane demo usuń później opcją `--remove-demo`.
4. Panel → Ustawienia strony: nazwa, logo i favicon z biblioteki mediów, motyw (z podglądem), domyślny tryb jasny/ciemny, dane firmy, godziny, social media, SEO.
5. `make test` i `make npm ARGS='run check'` — punkt odniesienia przed zmianami.

## Dzień 2 — treści

1. Strona główna: Panel → Strona główna (kolejność, widoczność, treść w każdym języku).
2. Strony, FAQ (import CSV dla dłuższych list), tagi i artykuły; menu nagłówka i stopki.
   Alternatywa dla ręcznego wpisywania: paczka klienta (`client.yaml` + obrazy) przez `php artisan app:init-project --manifest=<ścieżka> [--dry-run]`. Obsługuje nazwę firmy, logo, FAQ, usługi i realizacje (z okładką z biblioteki mediów i powiązaniem realizacji z usługami); najpierw `--dry-run`, ponowne uruchomienie niczego nie dubluje, a ręcznie edytowany rekord zatrzymuje cały import.
3. Formularze kontaktowe: domyślny „contact” i np. „quote” z polami dodatkowymi; odbiorcy i auto-odpowiedź w ustawieniach.
4. Strony prawne (seedowane jako szkice): uzupełnij wszystkie `[[…]]`, przekaż do przeglądu prawnego, opublikuj.
5. `make artisan ARGS='app:init-project --remove-demo'` — usuwa nieedytowane treści demo i konto demo.

## Dzień 3 — wygląd i wymagania specjalne

- Tylko z publicznego API design systemu (ADR-019). Brak potrzebnego wariantu → propozycja rozszerzenia DS, nie lokalny CSS.
- Klient wybrał wygląd dema: skopiuj z `demos/<zestaw>/` w [`starter-demos`](22-industry-demos.md#osobne-repozytorium-dem) do repozytorium klienta tylko motyw (`app/Themes/`), arkusz (`resources/css/themes/`), fonty z licencjami (`resources/fonts/<zestaw>/`) i nazwę motywu (`lang/{pl,en,de}/themes/`). Seedera, tekstów i zdjęć dema nie kopiuj; licencje zdjęć nie są potwierdzone dla stron klientów.
- Komentarze pod artykułami (moduł domyślnie wyłączony): `MODULE_COMMENTS=true` i `APP_REGISTRATION_ENABLED=true`, działająca poczta i worker kolejki; po migracjach uruchom `RolePermissionSeeder`. Przed włączeniem uzgodnij z klientem moderację i przetwarzanie danych czytelników (ADR-026); `ops:doctor` ostrzega, gdy brakuje rejestracji.
- Artykuły: serie i ramki CTA zakłada klient w panelu; czas czytania, spis treści, powiązane i sąsiednie wpisy włącza w Ustawieniach strony → Strona artykułu (domyślnie włączone). Po aktualizacji istniejącego wdrożenia wystarczą migracje.
- Nowy moduł danych: `make artisan ARGS='app:make-resource …'` (opcje w [dokumencie 01](01-architecture-and-modularity.md)); migracje i role tylko po zgodzie właściciela.
- Sprawdź telefon (375 px) i oba motywy na stronie głównej, liście artykułów, artykule i formularzu.

## Dzień 4 — staging i odbiór (UAT)

1. Serwer w UE wg szablonów z `deploy/` (Nginx, PHP-FPM, systemd, backup), `shared/.env` produkcji, DNS i TLS.
2. Pierwszy deploy przez `deploy.yml`/Deployer z `DEPLOY_ALLOW_MIGRATIONS=true` (człowiek zatwierdza).
3. Panel → Stan techniczny: tryb „wkrótce” włączony na czas odbioru, `noindex` włączony.
4. Klient testuje: formularze (mail testowy z panelu Stan techniczny, odbiorcy, webhook), treści, język, telefon. Uwagi → poprawki.
5. `make backup` na stagingu i `make restore-drill` — zapisz czas i wynik.
6. `php artisan app:seo-audit https://<staging>` na stagingu (build + SSR): statusy, 301, linki, title/description, canonical, hreflang, JSON-LD, H1, sitemap. Przy włączonym `noindex` oczekiwane są blokady `noindex_in_sitemap`; pozostałe blokady usuń przed startem.

## Dzień 5 — start

- [ ] Checklista startu w panelu Stan techniczny: 2FA wszystkich adminów, testowy e-mail, token Search Console, opublikowane strony prawne.
- [ ] Wyłącz tryb „wkrótce” i `noindex`; sitemap `/sitemap.xml` zgłoszona w Search Console.
- [ ] Po deployu `php artisan app:seo-audit` (domyślnie `APP_URL`) kończy się bez blokad; raport `--json=` dołącz do dowodów startu.
- [ ] Plausible: cele `contact_form_submitted`, `phone_clicked`, `email_clicked`; testowe zgłoszenie przy zgodzie analitycznej daje jedno zdarzenie, bez zgody żadnego.
- [ ] Monitoring klienta (podział sygnałów S1–S3: dokument 06, „Obserwowalność i reakcja”; zadania operatora: dokument 10, „Wymaga operatora”):
  - [ ] slug klienta (małe litery, cyfry i myślniki, do 40 znaków) w `OPS_CLIENT_ID` i w rejestrze wersji niżej;
  - [ ] projekt Sentry klienta w organizacji agencji (albo własny dostawca klienta, D1), DSN jako sekret `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT=production`;
  - [ ] monitor dostępności `/health/ready` (słowo kluczowe `"status":"ok"`, alert po dwóch nieudanych próbach) i TLS w Better Stack (D3, darmowy plan; limit 10 monitorów i 10 heartbeatów na konto, trzy pozycje na klienta; powiadomienia Slack i mail, bez SMS);
  - [ ] heartbeaty jako sekrety: `OPS_HEARTBEAT_PING_URL` (scheduler) i `BACKUP_PING_URL` (backup);
  - [ ] kanał alertów: `OPS_ALERT_EMAIL` oraz `OPS_ALERT_WEBHOOK_URL` (Slack, sekret);
  - [ ] backup poza hostem (dokument 10, „Wymaga operatora”);
  - [ ] wpis w rejestrze floty z linkami do projektu Sentry i monitorów;
  - [ ] próba na stagingu: `php artisan sentry:test` pokazuje zdarzenie z tagami `client` i `starter_version` bez danych osobowych, a kontrolowany alert (np. zatrzymany testowy worker) dociera na kanał.
- [ ] Tryb zaawansowany motywów, jeśli potrzebny: po pierwszym deployu `php artisan app:user-permission <e-mail> themes.advanced`; przy przekazaniu zdecyduj, czy go odebrać (`--revoke`).
- [ ] Konta klienta z właściwymi rolami; przekazanie: jak edytować treści, gdzie są leady, kontakt serwisowy.
- [ ] Wpis w rejestrze wersji klientów (sekcja niżej): domena, wersja startera, data startu.

## Aktualizacje startera

- Repo klienta zakładaj przez `git clone` startera i zmianę `origin` na repo klienta — wspólna historia pozwala potem scalać aktualizacje.
- W repo klienta skopiuj `deploy/client/starter-sync.yml` do `.github/workflows/`, ustaw zmienną `STARTER_REPOSITORY` (i opcjonalnie `STARTER_REF`) oraz sekret `STARTER_SYNC_TOKEN`, jeśli PR ma uruchamiać CI albo starter jest prywatny.
- Co poniedziałek workflow uruchamia `scripts/starter-sync.sh`: nowa wersja startera trafia na gałąź `starter-sync/<wersja>` i PR; konflikt otwiera issue. Ręcznie: `STARTER_REPOSITORY=… sh scripts/starter-sync.sh`.
- PR aktualizacji przegląda człowiek: migracje (expand-only), zmienione domyślne wartości, teksty i DS; CI musi przejść. Automat niczego nie scala.
- `STARTER_VERSION` w starterze (data `RRRR.MM.DD`) podbija PR wydania `develop` → `main`.

## Rejestr wersji klientów (Q10)

Prowadzi jeden opiekun startera, poza repo startera (dane klientów), np. w prywatnym repo agencji:

| Klient | Domena | Repo | `STARTER_VERSION` | Ostatnia aktualizacja | Opiekun |
| ------ | ------ | ---- | ----------------- | --------------------- | ------- |
