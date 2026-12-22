# Obserwowalność startera dla wielu klientów — plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Każdy klient na starterze ma te same, gotowe mechanizmy wykrywania i zgłaszania problemów, a Ty i klient widzicie to, co Wam potrzebne, bez budowania własnej platformy monitoringu.

**Architecture:** Trzy warstwy. (1) Aplikacja startera sama się opisuje i zgłasza: błędy, zdrowie, alerty, raporty. (2) Zewnętrzny obserwator spoza serwera klienta pilnuje tego, czego aplikacja nie zgłosi, gdy padnie całkiem (uptime, heartbeat schedulera i backupu). (3) Agencja ma jeden kanał alertów, jedną organizację w Sentry z projektem na klienta i rejestr floty (Q10). Własny agregator powstaje dopiero przy większej liczbie klientów.

**Tech Stack:** Laravel 13, `sentry/sentry-laravel` (jest), Horizon (jest), klient HTTP Laravela (bez nowych zależności), zewnętrzne usługi SaaS po decyzji D1–D3.

**Spec:** [06 — DevOps, obserwowalność, release](../../foundation/06-devops-observability-and-release.md) (ADR-015, tabela sygnałów, checklista D12), [10 — środowisko, deploy, logi](../../foundation/10-local-environment-deployment-and-logs.md) (ADR-022, ADR-023, „Wymaga operatora”), [16 — nowy klient](../../foundation/16-new-client-runbook.md) (rejestr wersji Q10), master plan Q7 i Q10. Ten plan nie zmienia tych decyzji, tylko je domyka.

## Global Constraints

- Alerty, logi i zdarzenia Sentry bez danych osobowych: tylko nazwy klas, kolejek, liczniki, wieki (`OpsAlerter`, `SentryEventScrubber` zostają jedyną drogą).
- Brak nowych zależności Composer i npm.
- Migracje, polityki bezpieczeństwa i sekrety wyłącznie po jawnej zgodzie właściciela na konkretny zakres; zadania takie są oznaczone **HIGH-RISK** i nie wchodzą do kolejki bez niej.
- Adresy webhooków i pingów to sekrety (zawierają token w ścieżce): trafiają do Environment secrets, nigdy do zmiennej ani do repo.
- Nieudana wysyłka alertu, pingu lub webhooka nigdy nie przerywa żądania, joba ani schedulera i nie loguje adresu.
- 1 zadanie = 1 gałąź = 1 PR do `develop`, Conventional Commits po angielsku (konwencja z dokumentu 18). Testy tylko Pest na SQLite: `make test ARGS='--filter=…'`.
- Teksty panelu w PL/EN/DE, bez nowych wyjątków `ui-contract`.

## Review Focus

Wejścia i awarie, które specyfikacja zakłada, a żaden zwykły test ich nie dotyka; każda linia ma test w zadaniu, które jest właścicielem kodu.

1. Webhook wolny lub niedostępny (timeout, 500, zerwane połączenie): alert przechodzi dalej, mail nadal wychodzi, nic nie rzuca wyjątku (Zadanie 2).
2. `OPS_CLIENT_ID` z białymi znakami, nową linią, `]` lub bardzo długi: trafia do tematu maila, logu i tagu Sentry jako pusty, nie jako wstrzyknięty tekst (Zadanie 1).
3. Ping heartbeat nie dochodzi: zapis heartbeatu w cache i tak się wykonuje, więc `/health/ready` nie zgłasza fałszywego „degraded” (Zadanie 3).
4. Anonim pyta `/health/ready`: odpowiedź nie zawiera `meta`, wersji, hosta ani wartości konfiguracji; tylko z poprawnym tokenem (Zadanie 4).
5. Brak pliku `RELEASE` (lokalnie, testy): release w Sentry i w alercie to `null`, aplikacja się nie wywala (Zadanie 1).

---

## Część 1 — jak to ma działać

### Kto co widzi

| Kto | Co widzi | Jak |
| --- | --- | --- |
| Klient | Czy strona działa i jak się ma | Raport tygodniowy w poniedziałek 07:00 (jest: `ops:weekly-report`) z nową sekcją Operacje; ekran „Stan techniczny” w panelu; mail „strona nie działa” z zewnętrznego monitora na adres klienta (tylko S1); opcjonalnie publiczna strona statusu |
| Agencja | Wszystko o wszystkich klientach | Jeden kanał alertów (webhook do czatu, SMS lub telefon dla S1); jedna organizacja Sentry, projekt na klienta; monitor dostępności i heartbeaty; rejestr floty z linkami |
| Serwer klienta | Własne zdrowie | Logi JSON z rotacją, `/health/ready`, heartbeat schedulera, kontrola świeżości backupu, alerty `ops.*` (wszystko już w starterze) |

### Trzy warstwy

1. **Aplikacja** zgłasza błędy do Sentry (wydanie, środowisko, identyfikator klienta jako tagi), alerty `ops.*` do kanału i na maila, a szczegóły zdrowia pod tokenem.
2. **Obserwator zewnętrzny** sprawdza stronę i `/health/ready` co minutę ze słowem kluczowym `"status":"ok"` (sam kod HTTP nie wykryje stojącego workera: Horizon i scheduler dają `degraded` przy 200), pilnuje wygaśnięcia TLS oraz odbiera heartbeaty „scheduler żyje” i „backup się wykonał”. Heartbeat to jedyny sposób na wykrycie, że padł cały serwer albo aplikacja, która wtedy nie wyśle już żadnego maila.
3. **Agencja** ma rejestr floty i rytm przeglądu. Nie budujemy własnego dashboardu, dopóki SaaS i tabela wystarczają (Zadanie 8 ma próg uruchomienia).

### Poziomy ważności i trasowanie

| Poziom | Przykłady | Agencja | Klient |
| --- | --- | --- | --- |
| S1 — nie działa | Uptime pada 2 próby z rzędu; `/health/ready` 503 (baza, Redis, dysk); brak heartbeatu schedulera 5 min | Natychmiast: SMS lub telefon + kanał | Mail „wiemy, pracujemy” z monitora |
| S2 — zdegradowane | Horizon lub scheduler `degraded`; nieudany job; backup starszy niż 26 h; dysk > 80%; TLS < 14 dni | Kanał, reakcja w następny dzień roboczy | W raporcie tygodniowym |
| S3 — informacja | Nowy rzadki błąd w Sentry; spadek PageSpeed; dostępna aktualizacja startera | Dzienny przegląd | W raporcie tygodniowym, jeśli dotyczy |

Progi to progi robocze z dokumentu 06; wymagają zmierzenia na pierwszych klientach i uzgodnienia godzin dyżuru (decyzja D4).

### Wielu klientów

- **Konwencja nazw.** Klient ma slug (`acme`), użyty wszędzie: `OPS_CLIENT_ID=acme`, projekt Sentry `acme-prod`, monitory `acme-site`, `acme-ready`, `acme-scheduler`, `acme-backup`, wpis w rejestrze. Dzięki temu alert z dowolnego narzędzia wskazuje klienta bez zgadywania.
- **Izolacja.** Własny DSN i limit zdarzeń na projekt (jeden hałaśliwy klient nie zjada limitu pozostałych), własne tokeny, własne adresy pingów. Wyciek jednego sekretu dotyczy jednego klienta.
- **Własność kont.** Konta SaaS należą do agencji, klient dostaje raport i ewentualnie stronę statusu, a nie dostęp do narzędzi. Przy przekazaniu systemu: eksport historii, rotacja DSN i pingów, usunięcie projektu.
- **Szablon.** Jeden projekt wzorcowy w Sentry z regułami alertów i jeden zestaw monitorów do skopiowania; onboarding to kopia i podmiana sluga.
- **Rejestr floty (Q10).** Prywatne repo agencji, tabela rozszerzona o: slug, domena, host i region, `STARTER_VERSION`, data ostatniej aktualizacji i deployu, projekt Sentry, identyfikatory monitorów, lokalizacja kopii i data ostatniego restore drill, opiekun dyżurny, poziom umowy.
- **Skala.** Do około 5 klientów wystarczą SaaS plus rejestr w tabeli. Od 5 do 15 dochodzi skrypt odpytujący `/health/ready` z tokenem (Zadanie 8). Powyżej tego rozważ własny agregator lub self-hosted (GlitchTip, Uptime Kuma), co jest osobną decyzją o koszcie utrzymania.

### Dane i prywatność

Sentry i monitory w regionie UE, umowa powierzenia z każdym dostawcą wpisana na listę podprocesorów klienta (Q7 wymaga akceptacji administratora danych), retencja ustawiona na minimum potrzebne, scrubber zostaje wymaganym `before_send`. Alerty nie niosą PII z założenia. Aktualne limity i ceny planów sprawdź przed wyborem dostawcy; w tym planie ich nie zakładam.

---

## Część 2 — decyzje do podjęcia (blokują zadania)

- **D1 — Błędy (rozstrzygnięte 2026-12-18):** aplikacja nie zna dostawcy, zna tylko DSN. Domyślnie Sentry w chmurze UE (kilka darmowych projektów, najmniej do utrzymania); klient, który wymaga danych u siebie, dostaje self-hosted Sentry albo GlitchTip, a po stronie aplikacji zmienia się wyłącznie sekret `SENTRY_LARAVEL_DSN`. Kod nie wiąże się z `sentry.io` (sprawdzone: brak adresów dostawcy w `app`, `config`, `resources/js`, brak Sentry po stronie przeglądarki, CSP bez zmian). Konfiguracja po stronie dostawcy (projekty, reguły alertów, limity, retencja, umowa powierzenia) jest za każdym razem inna i ma własny wiersz w tabeli z Fazy A (A6).
- **D2 — Kanał alertów (Q7, rozstrzygnięte 2026-12-18):** Slack przez Incoming Webhook, bo jest niezależny od poczty aplikacji. Format `slack` jest domyślny, format `json` zostaje dla innych odbiorców. Jeden wspólny kanał (np. `#ops-alerts`) z slugiem klienta w każdej wiadomości; webhook jest związany z kanałem, więc głośny klient może dostać własny kanał przez własny adres webhooka bez zmiany kodu. SMS lub telefon dla S1 zostaje po stronie usługi z D3, nie Slacka.
- **D3 — Uptime i heartbeat (rozstrzygnięte 2026-12-18: Better Stack, darmowy plan, Slack i mail, bez SMS; do potwierdzenia na cenniku: użytek komercyjny, Slack, słowo kluczowe):** jedna usługa na stronę, TLS i heartbeaty (np. Better Stack, UptimeRobot, Healthchecks.io); sprawdź, czy plan pozwala na słowo kluczowe w odpowiedzi, kilka kanałów i SMS dla S1.
- **D4 — Dyżur i umowa (rozstrzygnięte 2026-12-18: S1 w godzinach pracy, bez gwarancji nocnej, bez obietnicy czasu reakcji poza godzinami; SMS tylko jako dodatek dla klienta, który tego wymaga):** kto odbiera S1, w jakich godzinach, co obiecujesz klientowi (czas reakcji). Bez tego progi są papierowe.
- **D5 — Komunikacja do klienta:** czy S1 trafia do klienta automatycznie, na jaki adres, czy ma być publiczna strona statusu.
- **D6 — Odbiorcy w panelu (Zadanie 7, HIGH-RISK):** czy odbiorcy alertów i raportu mają być edytowalni w panelu zamiast w `.env` (zgodnie z zasadą „klient konfiguruje sam”). Wymaga migracji, więc osobnej zgody.

---

## Część 3 — zadania

Kolejność: Faza A (bez kodu, pilot na blogu) równolegle z Zadaniami 1, 2 i 3 (D2 jest rozstrzygnięte); Zadanie 4 po zgodzie na zmianę kontraktu `/health/ready`.

### Faza A: konta, szablony i pilot na blogu (bez kodu)

- [ ] **A1.** Zapisz D1–D5 w tym pliku (sekcja Część 2) z datą.
- [ ] **A2.** Załóż konta (agencja jest właścicielem), aplikację Slack z Incoming Webhook dla kanału `#ops-alerts` (adres webhooka trafia do `OPS_ALERT_WEBHOOK_URL` jako sekret, nie do zmiennej ani repo), eskalację S1 w usłudze z D3, projekt wzorcowy w Sentry z regułami: nowy błąd, regresja, więcej niż N zdarzeń w 10 min.
- [ ] **A3.** Skonfiguruj monitory wzorcowe: strona główna, `/health/ready` ze słowem `"status":"ok"`, TLS < 14 dni, heartbeat schedulera, heartbeat backupu.
- [ ] **A4.** Pilot na blogu `dominik-dev.pl`: `SENTRY_ENVIRONMENT=production`, `OPS_ALERT_EMAIL`, monitory z A3. Zrób próbę z dokumentu 06: kontrolowany błąd, zatrzymany worker, zatrzymany scheduler; zapisz, który alert dotarł i po jakim czasie.
- [ ] **A6.** Tabela „dostawca błędów” w runbooku klienta, po jednym wierszu na wariant (Sentry w chmurze UE, self-hosted Sentry, GlitchTip): co utworzyć (projekt, DSN, reguły alertów, limity zdarzeń, retencja), czego dany wariant nie ma, jakie zasoby serwera zajmuje i kto go utrzymuje. Aktualne wymagania sprawdź u dostawcy przed wpisem; tu ich nie zakładam. Weryfikacja każdego wariantu: `php artisan sentry:test` na stagingu, zdarzenie widoczne w projekcie z tagami `client` i `starter_version`, bez danych osobowych.
- [ ] **A5.** Wpisz próbę z A4 jako dowód w dokumencie 06 (checklista D12) i przenieś kroki A2–A3 do runbooka klienta (Zadanie 6).

### Zadanie 1: tożsamość klienta i kontekst Sentry

**Status:** zrobione lokalnie, commit `9f7e8864` na gałęzi `feat/ops-client-identity` (worktree `~/projects/starter-worktrees/ops-client-identity`), nie wypchnięte.

**Files:**
- Create: `app/Services/Ops/ClientIdentity.php`, `tests/Feature/Ops/ClientIdentityTest.php` (Feature, bo klasa czyta konfigurację)
- Modify: `config/ops.php`, `config/sentry.php`, `app/Services/Monitoring/SentryEventScrubber.php`, `app/Mail/OpsAlertMail.php`, `app/Logging/AddRuntimeContext.php`, `.env.example` (`production.env.example` zostaje: jego znaczniki `__X__` podstawia `provision.sh`, więc wartość `OPS_CLIENT_ID` wchodzi do onboardingu w Zadaniu 6)
- Test: `tests/Feature/Ops/SentryConfigTest.php`, `tests/Feature/Ops/OpsAlertsTest.php`

**Interfaces:**
- Produces: `ClientIdentity::release(mixed $explicit, string $file): ?string` (jawna wartość, potem plik `RELEASE`, poprawna nazwa `^[A-Za-z0-9._@+:-]{1,128}$` albo `null`; używane przez `config/ops.php` i `config/sentry.php`); `ClientIdentity::id(): ?string` (slug z `config('ops.client_id')`, tylko `^[a-z0-9][a-z0-9-]{0,39}$`, inaczej `null`); `ClientIdentity::tags(): array<string, string>` (`client`, `starter_version`; klucz pominięty, gdy brak wartości).
- Consumes: `config('ops.release')` i plik `STARTER_VERSION` w katalogu głównym.

- [ ] **Step 1: Napisz testy, które nie przechodzą**
  - `ClientIdentityTest`: `'acme'` → `'acme'`; `"a b"`, `"a\nb"`, `"x]"`, `str_repeat('a', 41)`, `''`, `null` → `null`; `tags()` zawiera `starter_version` równe zawartości `STARTER_VERSION` (bez końca linii).
  - `SentryConfigTest`: „a scrubbed event carries the client and starter_version tags”; „sentry release falls back to the RELEASE file when SENTRY_RELEASE is unset, and is null without both”; „sentry environment falls back to APP_ENV”.
  - `SentryConfigTest`: „the DSN of any host is used unchanged” (`https://key@errors.client.test/1` w `SENTRY_LARAVEL_DSN` daje `config('sentry.dsn')` równe temu adresowi, a konfiguracja nie zawiera adresu dostawcy), żeby przejście na self-hosted nie wymagało zmiany kodu.
  - `OpsAlertsTest`: temat maila z ustawionym `ops.client_id=acme` to `[acme][production] ops.queue.job_failed`; bez `client_id` zostaje obecny format z `app.name`.
- [ ] **Step 2: Uruchom** `make test ARGS='--filter="ClientIdentity|SentryConfig|OpsAlerts"'`. Oczekiwane: FAIL.
- [ ] **Step 3: Zaimplementuj** `ClientIdentity`; w `config/ops.php` klucz `'client_id' => env('OPS_CLIENT_ID')`; w `config/sentry.php` `release` = `env('SENTRY_RELEASE')` albo zawartość pliku `RELEASE` (ta sama reguła co `ops.release`, bez duplikowania logiki: wspólna funkcja pomocnicza) i `environment` = `env('SENTRY_ENVIRONMENT', env('APP_ENV'))`; scrubber dokłada `ClientIdentity::tags()` do tagów zdarzenia; `AddRuntimeContext` dodaje `client` do rekordu logu; `OpsAlertMail::envelope()` używa sluga zamiast `app.name`, gdy jest ustawiony. Dopisz `OPS_CLIENT_ID=` do `production.env.example` z komentarzem.
- [ ] **Step 4: Uruchom** to samo polecenie. Oczekiwane: PASS.
- [ ] **Step 5: Commit** `feat(ops): tag alerts, logs and sentry events with the client id`.

### Zadanie 2: kanał alertów przez webhook, format Slack (D2 rozstrzygnięte)

**Status:** zrobione lokalnie, commit `a9d080c6` na gałęzi `feat/ops-slack-webhook` (worktree `~/projects/starter-worktrees/ops-slack-webhook`, na szczycie gałęzi Zadania 1), nie wypchnięte. Odstępstwa: linia `release` jest zaraz pod nagłówkiem (przeżywa obcięcie), błąd deduplikacji loguje `ops.alert_dedupe_failed` (wcześniej `ops.alert_mail_failed`), `deploy.yml` przekazuje `OPS_ALERT_WEBHOOK_URL` i `CONTACT_WEBHOOK_URL` jako sekrety, a test `tests/ai` przypina nowy wzorzec. Wzorzec `_PING_URL` nie ma jeszcze klucza do testu (dochodzi w Zadaniu 3).

**Files:**
- Modify: `app/Services/Ops/OpsAlerter.php`, `config/ops.php`, `deploy/env/optional.keys`, reguła wymuszająca sekrety w `scripts/deploy/managed-env.php` wraz z jej testem
- Test: `tests/Feature/Ops/OpsAlertsTest.php`

**Interfaces:**
- Produces: `config('ops.alerts.webhook_url'): ?string`, `config('ops.alerts.webhook_format'): 'slack'|'json'` (domyślnie `slack`); `SlackAlertFormatter::payload(string $event, array $context, ?string $client, string $environment, ?string $release): array{text: string}` w `app/Services/Ops/SlackAlertFormatter.php`. Wiadomość to jeden `text` w mrkdwn Slacka: nagłówek `:rotating_light: *[client][env]* \`ops.event\``, potem linie `klucz: wartość` z kontekstu i wydanie. Treść jest ta sama co w mailu (zdarzenie, klient, środowisko, wydanie, kontekst bez PII); format `json` zwraca te pola jako zwykłą tablicę.
- Consumes: `ClientIdentity::id()` z Zadania 1; istniejąca deduplikacja `Cache::add('ops:alert:'.sha1(...))`.

- [ ] **Step 1: Napisz testy, które nie przechodzą** (`Http::fake`)
  - „with a webhook URL an alert is posted once and deduplicated together with the mail”.
  - „a webhook that times out or returns 500 never throws, the mail is still sent and the URL is not logged” (asercja na `Log::spy`: żaden wpis nie zawiera adresu).
  - „the webhook payload carries no exception message and no payload data” (ten sam kontekst co w teście maila).
  - „the Slack text escapes & < > in every value, so <!channel>, <!here> and links in a context value do not mention or link anyone” (Slack interpretuje te znaki w mrkdwn).
  - „the Slack text is cut to 3000 characters and still ends in valid text” oraz „the Slack payload is {text} only”.
  - „a 429 from Slack is not retried and does not stop the mail” (limit Slacka to około jednej wiadomości na sekundę na webhook; wystarcza deduplikacja i brak ponowień).
  - „names ending in _WEBHOOK_URL or _PING_URL must be secrets in the managed env” (test reguły deployu).
- [ ] **Step 2: Uruchom** `make test ARGS='--filter="OpsAlerts|ManagedEnv"'`. Oczekiwane: FAIL.
- [ ] **Step 3: Zaimplementuj** wysyłkę webhooka w `OpsAlerter::critical()` po wspólnej deduplikacji, synchronicznie, `Http::timeout(3)`, bez ponowień, w `try/catch (Throwable)` z ostrzeżeniem `ops.alert_webhook_failed` bez adresu. Dodaj `OPS_ALERT_WEBHOOK_URL` i `OPS_ALERT_WEBHOOK_FORMAT` do `optional.keys`; rozszerz regułę „nazwy kończące się na `_KEY/_PASSWORD/_SECRET/_TOKEN` są sekretami” o `_WEBHOOK_URL` i `_PING_URL`.
- [ ] **Step 4: Uruchom** to samo polecenie. Oczekiwane: PASS.
- [ ] **Step 5: Commit** `feat(ops): send ops alerts to a webhook besides mail`.

### Zadanie 3: heartbeaty dla martwego serwera

**Status:** zrobione lokalnie w worktree `ops-heartbeat-ping`, commit `01341169` na `feat/ops-heartbeat-ping` (na gałęzi Zadania 2), nie wypchnięte. Odchylenia: `OPS_HEARTBEAT_PING_URL` dodany też do `deploy.yml` (`MANAGED_ENV_SECRET_*`); `BACKUP_PING_URL` żyje w `/etc/starter/backup.env`, nie w managed env; adres inny niż `http(s)` jest ignorowany.

**Files:**
- Modify: `app/Console/Commands/RecordSchedulerHeartbeatCommand.php`, `config/ops.php`, `scripts/backup/backup.sh`, `deploy/env/optional.keys`
- Test: `tests/Feature/Ops/OpsCommandsTest.php`

**Interfaces:**
- Produces: `config('ops.heartbeat.ping_url'): ?string` (`OPS_HEARTBEAT_PING_URL`); zmienna skryptu backupu `BACKUP_PING_URL`.

- [ ] **Step 1: Napisz testy, które nie przechodzą** (`Http::fake`)
  - „ops:heartbeat pings the configured URL once per run”.
  - „ops:heartbeat still records the cache heartbeat when the ping fails or times out”.
  - „ops:heartbeat makes no request without a ping URL”.
- [ ] **Step 2: Uruchom** `make test ARGS='--filter=OpsCommands'`. Oczekiwane: FAIL.
- [ ] **Step 3: Zaimplementuj** ping po zapisie heartbeatu (`Http::timeout(3)`, `try/catch (Throwable)`, bez logowania adresu). W `backup.sh` po zapisie `BACKUP_STATUS_FILE` dodaj `curl -fsS -m 10 --retry 2 "$BACKUP_PING_URL"` tylko gdy zmienna jest ustawiona, a błąd pingu nie zmienia kodu wyjścia kopii.
- [ ] **Step 4: Uruchom** test i `shellcheck scripts/backup/backup.sh`. Oczekiwane: PASS i brak uwag. Dowód ręczny: `make backup` z `BACKUP_PING_URL` wskazującym lokalny odbiornik, opis w PR.
- [ ] **Step 5: Commit** `feat(ops): ping an external monitor from the heartbeat and backup`.

### Zadanie 4: szczegóły dla odpytywacza floty — HIGH-RISK (zmiana kontraktu `/health/ready`)

Dziś dokumentacja kontrolera mówi, że odpowiedź nigdy nie zawiera wersji. Dodanie `meta` za tokenem zmienia ten kontrakt, więc wymaga zgody właściciela przed kodem.

**Files:**
- Create: `app/Services/Ops/FleetMeta.php`
- Modify: `app/Http/Controllers/Health/ReadinessController.php`
- Test: `tests/Feature/Ops/ReadinessTest.php`

**Interfaces:**
- Produces: `FleetMeta::toArray(): array{release: ?string, starter_version: ?string, php: string, laravel: string, backup_age_hours: ?float, scheduler_heartbeat_age_seconds: ?int, disk_free_percent: ?int}`.

- [ ] **Step 1: Napisz testy, które nie przechodzą**
  - „anonymous callers get no meta, version or host”; „with the token the response has meta with exactly these keys”; „meta never contains hostnames, paths or config values”; „meta does not change the HTTP status”.
- [ ] **Step 2: Uruchom** `make test ARGS='--filter=Readiness'`. Oczekiwane: FAIL.
- [ ] **Step 3: Zaimplementuj** `FleetMeta` i dołącz `meta` obok `checks` tylko w gałęzi `mayReadDetails()`; zaktualizuj docblock kontrolera.
- [ ] **Step 4: Uruchom** to samo polecenie. Oczekiwane: PASS.
- [ ] **Step 5: Commit** `feat(ops): expose fleet meta behind the health token`.

### Zadanie 5: sekcja Operacje w raporcie tygodniowym

**Files:**
- Modify: `app/Actions/Reports/BuildWeeklyReport.php` i widok maila raportu
- Test: `tests/Feature/Ops/WeeklyReportTest.php`

- [ ] **Step 1: Test:** „the weekly report lists the release, starter version, backup age and failed jobs of the week, and no secrets or hostnames”.
- [ ] **Step 2: Uruchom** `make test ARGS='--filter=WeeklyReport'`. Oczekiwane: FAIL.
- [ ] **Step 3: Zaimplementuj** sekcję z danych, które aplikacja już ma (`FleetMeta` lub te same źródła, jeśli Zadanie 4 nie wejdzie); brak danych pokazuje „brak danych”, nie błąd.
- [ ] **Step 4: Uruchom** to samo polecenie. Oczekiwane: PASS.
- [ ] **Step 5: Commit** `feat(reports): add an operations section to the weekly report`.

### Zadanie 6: dokumentacja i runbook

**Status:** zrobione lokalnie, worktree `ops-runbook`, gałąź `docs/ops-runbook` (na gałęzi Zadania 9), nie wypchnięte. Odchylenie: Q7 w master planie oznaczone jako częściowo rozstrzygnięte (D1 i D2); D3 i akceptacja retencji/DPA zostają otwarte, bo nie były rozstrzygnięte.

**Files:** Modify `docs/foundation/06-devops-observability-and-release.md`, `docs/foundation/10-local-environment-deployment-and-logs.md`, `docs/foundation/16-new-client-runbook.md`, `docs/foundation/00-master-plan.md`.

- [ ] Zamknij Q7 w master planie decyzjami D1–D3 i dopisz trasowanie S1–S3 do tabeli sygnałów w 06.
- [ ] W 16 zastąp punkt „Monitor dostępności” w Dniu 5 konkretną listą: slug, `OPS_CLIENT_ID`, projekt Sentry, monitory, heartbeaty, wpis w rejestrze, próba kontrolowanego błędu.
- [ ] W 10 przenieś zrealizowane pozycje z „Wymaga operatora” do „W repo”.
- [ ] Commit: `docs(ops): record the fleet observability decisions and runbook`.

### Zadanie 7: odbiorcy alertów i raportu w panelu — HIGH-RISK (migracja)

Zakres po decyzji D6 i osobnej zgodzie: kolumny w `site_settings` na odbiorców alertów i raportu, edycja w panelu z walidacją adresów, fallback do `.env`, audit zmiany, testy odmowy dla ról bez uprawnienia. Plan szczegółowy powstaje po zgodzie; nie przygotowuję migracji wcześniej.

### Zadanie 8: odpytywacz floty (tylko po przekroczeniu progu)

Próg uruchomienia: co najmniej 5 klientów lub pierwszy przegapiony incydent, którego rejestr i SaaS nie pokazały. Zakres: skrypt w prywatnym repo agencji, który czyta rejestr i odpytuje `/health/ready` z tokenem, zbiera `meta` (Zadanie 4) i generuje jedną stronę: klient, wersja startera, wiek backupu, wiek heartbeatu, status. Bez bazy danych i bez nowego serwisu. Plan szczegółowy po osiągnięciu progu.

### Zadanie 9: katalog funkcji i ustawień w README

**Status:** zrobione lokalnie, worktree `readme-features`, commit `f89c19d6` na `docs/readme-feature-catalogue` (na gałęzi Zadania 3), nie wypchnięte. Test spójności ma też sprawdzenie linków i kompletności `optional.keys`.

Dziś `README.md` opisuje pracę lokalną (167 linii), a instrukcja panelu jest w `docs/panel/README.md` (345 linii). Nie ma jednego miejsca, które mówi, co aplikacja umie i gdzie to włączyć.

**Files:**
- Modify: `README.md` (nowa sekcja „Funkcje i ustawienia”, po „Start nowego projektu”)
- Create: `tests/ai/test_readme_features.py`

**Interfaces:**
- Produces: tabela w README, jeden wiersz na funkcję: nazwa, co robi, gdzie ustawić (klucz `.env` albo ścieżka w panelu), wartość domyślna, link do szczegółów (dokument lub instrukcja panelu).
- Consumes: `config/modules.php` (przełączniki `MODULE_*`), `deploy/env/production.env.example`, `deploy/env/optional.keys`, `docs/panel/README.md`.

- [ ] **Step 1: Napisz test, który nie przechodzi** (`python3 -m unittest discover -s tests/ai`): „every MODULE_* key of config/modules.php appears in the README features table”, „every key of optional.keys appears in the README or in the linked deployment doc”, „the table has no key that is absent from the config”.
- [ ] **Step 2: Uruchom** `python3 -m unittest discover -s tests/ai -v`. Oczekiwane: FAIL.
- [ ] **Step 3: Napisz sekcję** z danych, a nie z pamięci: moduły z `config/modules.php` (m.in. `MODULE_FAQ`, `MODULE_COMMENTS`, `MODULE_REACTIONS`, `MODULE_NEWSLETTER`, `MODULE_SEARCH`, `MODULE_ARTICLE_API`, `MODULE_SOCIAL_LOGIN`), funkcje stałe (strony, artykuły, kontakt, media, role, audit, SEO, raporty, operacje) oraz dla każdej miejsce ustawienia: `.env` albo panel. Funkcje obserwowalności z tego planu dostają własne wiersze (`SENTRY_LARAVEL_DSN`, `OPS_CLIENT_ID`, `OPS_ALERT_EMAIL`, `OPS_ALERT_WEBHOOK_URL`, `REPORT_EMAIL`, `HEALTH_TOKEN`). Kolumny, których nie da się uzupełnić z kodu, zostaw z „do ustalenia”, nie zgaduj.
- [ ] **Step 4: Uruchom** to samo polecenie. Oczekiwane: PASS.
- [ ] **Step 5: Commit** `docs(readme): add a catalogue of features and where to set them`.

Test pilnuje spójności kluczy z konfiguracją, więc tabela nie rozjedzie się przy dodaniu modułu. Opisy w kolumnie „co robi” pozostają ręczne i podlegają zwykłemu przeglądowi.

---

## Samokontrola planu

- **Pokrycie celu:** klient wie (raport, Stan techniczny, mail S1: Część 1, Zadania 5 i 7), Ty wiesz (kanał, Sentry, monitory, rejestr: Faza A, Zadania 2 i 3), wielu klientów (konwencje, izolacja, szablon, skala: Część 1, Zadania 6 i 8).
- **Czego nie sprawdziłem:** co dziś pokazuje ekran „Stan techniczny” w panelu (STATE.md i runbook go wymieniają, w kodzie nie znalazłem kontrolera pod tą nazwą); jak dokładnie `scripts/deploy/managed-env.php` wymusza sekrety (Zadanie 2 zaczyna od przeczytania go); czy istnieje test skryptu backupu.
- **Spójność nazw:** `ClientIdentity::id()`/`tags()` (Zadanie 1) używane w Zadaniu 2; `FleetMeta` (Zadanie 4) używany w Zadaniach 5 i 8.
- **Proporcja:** zadania 7 i 8 celowo bez rozpisanych kroków, bo zależą od decyzji, których jeszcze nie ma.
