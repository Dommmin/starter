# Starter — lokalny development

Całe środowisko uruchamia **Makefile + Docker Compose**. Na hoście potrzebujesz Git, Make oraz uruchomionego Docker Engine z Compose v2.20+ (lub Docker Desktop). macOS: Docker Desktop; Linux: Engine i plugin Compose; Windows: checkout i komendy w WSL2. PHP, Composer, Node, baza danych (MySQL 8.4 domyślnie albo PostgreSQL 18, wybór przez `DB_CONNECTION=mysql|pgsql` w `.env`) i Redis są w kontenerach. Praca z Claude Code wymaga dodatkowo `python3` na hoście: hook `.claude/hooks/guard-bash.py` blokuje komendy destrukcyjne i narzędzia PHP poza kontenerem, a bez interpretera blokuje każdą komendę shell.

Instrukcja panelu administracyjnego dla administratora i redaktora (role, moduły krok po kroku, czego nie da się zrobić w panelu): [docs/panel](docs/panel/README.md).

## Pierwsze uruchomienie

```sh
make setup
make doctor
```

`setup` tworzy `.env` tylko przy jego braku, buduje obraz, instaluje `composer.lock` i `package-lock.json`, generuje brakujący APP_KEY, wykonuje migracje, wgrywa idempotentne dane demo (`db:seed`: konto `test@example.com` / `password`, konta, media, strony, artykuły, FAQ, wiadomości, menu, sekcje strony głównej) i uruchamia cały stack. Kolejne wykonanie zachowuje klucz i dane, nie duplikując demo. Pierwsze pobranie obrazów wymaga internetu i może potrwać kilka minut. Setup nie importuje starego SQLite.

### Konta i dane demo (tylko `APP_ENV=local`)

Wszystkie konta demo mają lokalne hasło `password`; adresy są syntetyczne (`example.com`) i działają tylko w lokalnym stacku.

| Konto | Rola | Do czego |
| --- | --- | --- |
| `test@example.com` | admin | Pełny panel, ustawienia, użytkownicy |
| `mfa@example.com` | admin z 2FA | Logowanie z kodem TOTP: sekret `JBSWY3DPEHPK3PXP` (np. `oathtool --totp -b JBSWY3DPEHPK3PXP`) lub kod odzyskiwania `demo-recovery-01`…`04` |
| `editor@example.com` | editor | Treści bez zarządzania użytkownikami i ustawieniami |
| `user@example.com` | bez roli | Ustawienia konta, brak dostępu do panelu |
| `piotr.zak@example.com` | bez roli, niezweryfikowane | Ekran weryfikacji e-maila |

Dostęp do panelu wynika z roli także w `local`. Własnemu kontu nadasz ją komendą `make artisan ARGS='app:user-role email@example.com admin'` (`admin`, `editor`, `viewer` albo `none`); jeśli baza nie ma jeszcze ról i uprawnień, najpierw uruchom `make seed`.

Seed wypełnia każdy ekran: co najmniej 16 rekordów na listach panelu (2 strony), statusy szkic/zaplanowany/opublikowany, media quarantine/clean/rejected, wiadomości pending/sent/failed, treści en/pl/de z brakującymi tłumaczeniami, długie tytuły i znaki wielobajtowe, przekierowania 301 starych slugów (`PageSeeder::REDIRECTS`, `ArticleSeeder::REDIRECTS`), menu z podmenu w trzech językach, sekcje strony głównej w innej kolejności (en) i z ukrytymi sekcjami (de) oraz dziennik zdarzeń. Sekret 2FA i kody są syntetyczne; `app:init-project --remove-demo` usuwa nieedytowane dane demo.

Domyślne adresy: aplikacja `http://localhost:8080`, Vite/HMR `http://localhost:5173`, skrzynka Mailpit `http://localhost:8025`. Używaj `localhost`, aby origin HMR i cookies były spójne. Lokalny HTTP na localhost obsługuje secure-context APIs przeglądarki; certyfikaty i domeny Herda nie są potrzebne.

## Start nowego projektu

```sh
make init-project ARGS='--dry-run'
make init-project ARGS='--name="Acme" --locales=pl,en --default-locale=pl --admin-email=owner@example.test --admin-name="Owner" --remove-demo --write-env'
```

`app:init-project` (tylko `local`/`testing`) pyta o brakujące wartości, a z `--no-interaction` kończy się błędem bez zmian. Kolejno: nazwa strony trafia do ustawień aplikacji (bez zapisu `APP_NAME`), `APP_PUBLIC_LOCALES/DEFAULT/FALLBACK` są wypisywane do wklejenia albo — z `--write-env` i potwierdzeniem (`--force` je pomija) — zapisywane w `.env` po kopii `.env.backup-*` (0600); następnie `make restart`. Pierwszy administrator dostaje zaproszenie mailem (kolejka), `--remove-demo` usuwa nieedytowane treści przykładowe i konto `test@example.com`. Motyw strony publicznej (`--theme=studio|ocean|purple|holiday`) trafia do `.env` jako `APP_THEME` i działa po `make restart`, dopóki w ustawieniach strony nie wybrano innego; mechanizm opisuje ADR-029 w [dokumencie 05](docs/foundation/05-design-system-and-frontend.md). Samodzielna rejestracja użytkowników jest domyślnie wyłączana (`APP_REGISTRATION_ENABLED=false` trafia do tych samych linii `.env`; `--enable-registration` zostawia ją włączoną): bez roli konto nie ma dostępu do panelu, więc strona firmowa nie powinna jej oferować. `--dry-run` pokazuje plan bez żadnych zapisów; ponowne uruchomienie pomija wykonane kroki.

## Funkcje i ustawienia

Co aplikacja umie i gdzie to ustawić: klucz `.env` (zmiana po `make restart` lokalnie albo przez Environment w deployu) albo ścieżka w panelu. Tabela jest sprawdzana testem `tests/ai/test_readme_features.py`: każdy przełącznik `MODULE_*` i każdy klucz z `deploy/env/optional.keys` musi tu być, a klucze z tabeli muszą istnieć w konfiguracji. Kolumna „Co robi” jest pisana ręcznie. Instrukcja panelu: [docs/panel/README.md](docs/panel/README.md). Klucze z końcówką `_KEY`, `_PASSWORD`, `_SECRET`, `_TOKEN`, `_WEBHOOK_URL` i `_PING_URL` są w deployu sekretami Environment.

| Funkcja | Co robi | Gdzie ustawić | Domyślnie | Szczegóły |
| --- | --- | --- | --- | --- |
| Moduł FAQ | Pytania i odpowiedzi w panelu i na stronie | `MODULE_FAQ` | włączony | [panel: FAQ](docs/panel/README.md#faq) |
| Moduł komentarzy | Komentarze czytelników z moderacją; wymagają kont | `MODULE_COMMENTS` | wyłączony | [panel: Komentarze](docs/panel/README.md#komentarze) |
| Moduł reakcji | Reakcje czytelników pod artykułami | `MODULE_REACTIONS` | wyłączony | [panel: Reakcje](docs/panel/README.md#reakcje) |
| Moduł newslettera | Własna lista subskrybentów; wyłączony: stopka tylko przekazuje do MailerLite | `MODULE_NEWSLETTER` | wyłączony | [panel: Newsletter](docs/panel/README.md#newsletter) |
| Moduł materiałów do pobrania | Materiały (np. PDF) wysyłane mailem po zapisie do newslettera, z panelem i ofertą pod artykułami | `MODULE_LEAD_MAGNETS` | wyłączony | [config/modules.php](config/modules.php) |
| Moduł wyszukiwarki | Publiczne wyszukiwanie stron, artykułów, projektów i usług | `MODULE_SEARCH` | włączony | [panel: Wyszukiwarka](docs/panel/README.md#wyszukiwarka-na-stronie) |
| Moduł API artykułów | Tworzenie artykułów z Markdown tokenem Sanctum, np. przez agenta AI | `MODULE_ARTICLE_API` | wyłączony | [API artykułów](#api-artykułów-dla-agentów) |
| Moduł logowania społecznościowego | Logowanie kontem Google lub GitHub; wymaga aplikacji OAuth u dostawcy | `MODULE_SOCIAL_LOGIN` | wyłączony | [config/modules.php](config/modules.php) |
| Strony, artykuły, serie, tagi | Treści strony publicznej, szkice i planowanie publikacji | panel: Strony, Artykuły, Serie, Tagi | zawsze włączone | [panel: Strony](docs/panel/README.md#strony) |
| Media | Biblioteka plików z wariantami obrazów i tekstem alternatywnym | panel: Media; `MEDIA_MAX_UPLOAD_KB`, `MEDIA_MAX_PIXELS` | 51 200 KB, 40 000 000 px | [panel: Media](docs/panel/README.md#media) |
| Skaner plików | Skan przesyłanych plików przez ClamAV; niedostępny skaner blokuje plik | `MEDIA_SCANNER_ENABLED`, `CLAMAV_HOST`, `CLAMAV_PORT`, `CLAMAV_TIMEOUT` | wyłączony | [config/media.php](config/media.php) |
| Formularze kontaktowe | Wiadomości od odwiedzających z adresatem, retencją i opcjonalnym webhookiem | panel: Formularze kontaktowe; `CONTACT_RECIPIENT`, `CONTACT_RETENTION_DAYS`, `CONTACT_WEBHOOK_URL`, `CONTACT_WEBHOOK_SECRET` | retencja 180 dni | [panel: Kontakt](docs/panel/README.md#kontakt--wiadomości) |
| Poczta | Wysyłka maili aplikacji (zaproszenia, powiadomienia, raporty) | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `POSTMARK_API_KEY`, `RESEND_API_KEY` | do ustalenia u klienta | [dokument 10](docs/foundation/10-local-environment-deployment-and-logs.md) |
| Role, użytkownicy, 2FA | Role administratora i redaktora, wymóg 2FA, samodzielna rejestracja | panel: Użytkownicy; `ADMIN_REQUIRE_TWO_FACTOR`, `APP_REGISTRATION_ENABLED` | 2FA wymagane, rejestracja włączona w konfiguracji (init-project ją wyłącza) | [panel: Role](docs/panel/README.md#role-i-uprawnienia) |
| Dziennik audytu | Kto i co zmienił w panelu | panel: Dziennik audytu | zawsze włączony | [panel: Dziennik audytu](docs/panel/README.md#dziennik-audytu) |
| Języki strony | Języki publiczne, domyślny i zapasowy | `APP_PUBLIC_LOCALES`, `APP_PUBLIC_DEFAULT`, `APP_PUBLIC_FALLBACK` | konfiguracja: en,pl,de; domyślny i zapasowy en | [Start nowego projektu](#start-nowego-projektu) |
| Motyw i wygląd | Motyw strony publicznej: gotowy albo własna kopia ze zmienionymi kolorami, fontami, zaokrągleniami i efektem | panel: Motywy, Ustawienia strony; `APP_THEME` | `studio` | [panel: Ustawienia strony](docs/panel/README.md#ustawienia-strony) |
| SEO | Domyślne tytuły, opisy, dane organizacji i obraz udostępniania | panel: Ustawienia strony; `SEO_SITE_NAME`, `SEO_DEFAULT_IMAGE`, `SEO_ORGANIZATION_NAME`, `SEO_ORGANIZATION_URL`, `SEO_ORGANIZATION_LOGO`, `SEO_CACHE_MAX_AGE` | do ustalenia u klienta | [panel: Ustawienia strony](docs/panel/README.md#ustawienia-strony) |
| Strona „wkrótce” i noindex | Ukrycie serwisu przed startem i przed wyszukiwarkami | panel: Stan techniczny i start strony | do ustalenia przed startem | [panel: Stan techniczny](docs/panel/README.md#stan-techniczny-i-start-strony) |
| Analityka | Skrypt analityczny Plausible (kategoria zgody „analytics”) | `PLAUSIBLE_DOMAIN`, `PLAUSIBLE_SCRIPT_URL` | wyłączona bez domeny | [config/seo.php](config/seo.php) |
| CSP | Nagłówek Content-Security-Policy; najpierw tryb Report-Only | `CSP_REPORT_ONLY`, `CSP_REPORT_URI`, `CSP_SCRIPT_SRC`, `CSP_CONNECT_SRC` | Report-Only | [config/csp.php](config/csp.php) |
| Asystent AI | Podpowiedzi SEO, tekst alternatywny, tłumaczenia, FAQ, motyw z opisu i klasyfikacja wiadomości | panel: System, AI; `AI_FEATURES_ENABLED`, `AI_PROVIDER`, `ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, `GEMINI_API_KEY`, `AI_MONTHLY_TOKEN_BUDGET`, `AI_RATE_LIMIT_PER_MINUTE`, `AI_TIMEOUT` | wyłączony, budżet 2 000 000 tokenów miesięcznie | [dokument 17](docs/foundation/17-ai-admin-assistant-plan.md) |
| Funkcje asystenta AI | Pojedyncze przełączniki funkcji asystenta | `AI_FEATURE_SEO_META`, `AI_FEATURE_MEDIA_ALT_TEXT`, `AI_FEATURE_TRANSLATION`, `AI_FEATURE_TEXT_REWRITE`, `AI_FEATURE_FAQ_GENERATOR`, `AI_FEATURE_THEME`, `AI_FEATURE_MESSAGE_CLASSIFICATION`, `AI_MESSAGE_CLASSIFICATION_DAILY_LIMIT` | do ustalenia | [dokument 17](docs/foundation/17-ai-admin-assistant-plan.md) |
| Błędy aplikacji | Raport wyjątków do Sentry (dowolny dostawca zgodny z DSN) bez danych osobowych | `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT`, `SENTRY_RELEASE`, `SENTRY_SAMPLE_RATE` | wyłączone bez DSN | [dokument 06](docs/foundation/06-devops-observability-and-release.md) |
| Tożsamość klienta | Etykieta klienta w alertach, logach i zdarzeniach Sentry | `OPS_CLIENT_ID` | brak (alerty z nazwą aplikacji) | [dokument 06](docs/foundation/06-devops-observability-and-release.md) |
| Alerty operatora | Alert krytyczny mailem i webhookiem (Slack lub JSON) z deduplikacją; odbiorców maila ustawia się w panelu (Ustawienia strony, „Odbiorcy alertów”) albo w `.env` | `OPS_ALERT_EMAIL` (zapasowy), `OPS_ALERT_WEBHOOK_URL`, `OPS_ALERT_WEBHOOK_FORMAT`, `OPS_ALERT_DEDUPE_MINUTES` | slack, deduplikacja 15 minut | [dokument 06](docs/foundation/06-devops-observability-and-release.md) |
| Sprawdzenie gotowości | `/health/ready` dla monitora; szczegóły tylko z tokenem | `HEALTH_TOKEN`, `HEALTH_CHECK_SCANNER`, `HEALTH_CHECK_HORIZON`, `HEALTH_CHECK_SCHEDULER` | Horizon i scheduler sprawdzane | [dokument 10](docs/foundation/10-local-environment-deployment-and-logs.md) |
| Ping martwego serwera | Heartbeat schedulera pinguje zewnętrzny monitor co minutę | `OPS_HEARTBEAT_PING_URL`, `OPS_HEARTBEAT_MAX_AGE` | wyłączony bez adresu | [dokument 06](docs/foundation/06-devops-observability-and-release.md) |
| Kopie zapasowe | Kopia bazy i plików z kontrolą świeżości i pingiem po sukcesie | `BACKUP_STATUS_FILE`, `BACKUP_MAX_AGE_HOURS`, `BACKUP_PING_URL` | alarm po 26 godzinach | [dokument 10](docs/foundation/10-local-environment-deployment-and-logs.md) |
| Raport tygodniowy | Poniedziałkowe podsumowanie dla właściciela strony; odbiorców ustawia się w panelu (Ustawienia strony, „Odbiorcy raportu tygodniowego”) albo w `.env` | `REPORT_EMAIL` (zapasowy) | nic nie wysyła bez adresu | [dokument 06](docs/foundation/06-devops-observability-and-release.md) |
| Tryb demo | Publiczne demo z danymi przykładowymi i cyklicznym resetem | `APP_DEMO`, `DEMO_SEEDER`, `DEMO_RESET_MINUTE`, `DEMO_IMAGES_PATH`, `DEMO_OFFER_URL` | wyłączony | [dokument 22](docs/foundation/22-industry-demos.md) |

## Codzienna praca

| Komenda                                  | Działanie                                                       |
| ---------------------------------------- | --------------------------------------------------------------- |
| `make help`                              | Wszystkie dostępne komendy                                      |
| `make up`                                | Start usług, oczekiwanie na healthchecki                        |
| `make seed`                              | Dane demo ponownie (idempotentnie, tylko `APP_ENV=local`)       |
| `make fresh`                             | `migrate:fresh --seed` po potwierdzeniu `[y/N]` (`CONFIRM=1` pomija): kasuje lokalną bazę i wgrywa demo |
| `make stop` / `make down`                | Zatrzymanie / usunięcie kontenerów; dane zostają                |
| `make restart`                           | Odtworzenie usług po zmianie env lub kodu workera               |
| `make ps`                                | Status, także zakończone procesy                                |
| `make logs SERVICE=queue`                | Logi wybranej usługi; bez SERVICE — wszystkich                  |
| `make doctor`                            | Wersje, rozszerzenia, DB, Redis, SMTP, Horizon, HTTP, readiness, Vite |
| `make deps`                              | Zatrzymanie usług aplikacji i instalacja zależności z lockfile  |
| `make build`                             | Przebudowa runtime z aktualizacją obrazów bazowych              |
| `make test`                              | Pest, SQLite w pamięci zgodnie z `.env.testing`                 |
| `make test-parallel`                     | Pest w 4 procesach; zmień przez `TEST_PROCESSES=8`              |
| `make test-mysql`                        | Pest na MySQL z compose w osobnej bazie `starter_testing`       |
| `make test-pgsql`                        | Pest na PostgreSQL z compose w osobnej bazie `starter_testing`  |
| `make test ARGS='--filter=registration'` | Wybrane testy                                                   |
| `make check`                             | Istniejący zestaw format/lint, TypeScript, Pint, PHPStan i Pest |
| `make test-setup`                        | Regresje bootstrappingu Makefile                                |
| `make assets`                            | Stop Vite, build klienta i SSR; `make up` przywraca HMR         |
| `make artisan ARGS='migrate:status'`     | Dowolna komenda Artisan                                         |
| `make composer ARGS='show --direct'`     | Composer                                                        |
| `make npm ARGS='run types:check'`        | npm                                                             |
| `make shell`                             | Powłoka użytkownika aplikacji                                   |
| `make db`                                | Konsola lokalnej bazy (MySQL albo PostgreSQL wg `DB_CONNECTION`) |
| `make config`                            | Walidacja Compose bez wypisywania konfiguracji z hasłami        |
| `make hooks`                             | Włącza wersjonowane hooki po instalacji hostowego Gitleaks      |
| `make backup`                            | Backup lokalnej DB + storage do `./.backups` (manifest SHA-256) |
| `make restore-drill`                     | Odtworzenie ostatniego backupu do tymczasowej bazy + weryfikacja |

Nie uruchamiaj równolegle starego `composer dev`, Herda ani hostowego Vite dla tego checkoutu. Zwykłe zmiany PHP/React są widoczne przez bind mount i HMR. Worker (Horizon) wymaga `make restart` lub `make artisan ARGS='horizon:terminate'` po zmianie kodu. Po zmianie Dockerfile: `make build`, następnie `make restart`. Po zmianie lockfile: `make deps` i `make up`; instalacja zatrzymuje usługi aplikacji, aby nie pracowały na częściowo wymienionych zależnościach. `make assets` buduje SSR, ale nie uruchamia osobnego serwera SSR ze zbudowanego bundle; development SSR zapewnia Vite.

## Newsletter i email marketing

Włącz `MODULE_NEWSLETTER=true`, aby starter przechowywał własną listę subskrybentów,
zgody i obsługiwał double opt-in. W panelu **Newsletter → Ustawienia** wybierz pocztę
aplikacji lub Amazon SES do potwierdzeń, materiałów i opcjonalnych powiadomień o artykułach.
Wiele materiałów dostępnych jest po włączeniu `MODULE_LEAD_MAGNETS=true`.

Dla kampanii, segmentacji i automatyzacji skonfiguruj MailerLite w tym samym panelu.
Podaj klucz API, grupę odbiorców i sekret webhooka; w MailerLite zarejestruj podany URL
dla `subscriber.unsubscribed`, `subscriber.bounced` i `subscriber.spam_reported`.
Potwierdzone adresy trafiają automatycznie do grupy głównej. Opcjonalne
`MAILERLITE_GROUP_ID_PL`, `MAILERLITE_GROUP_ID_EN` i `MAILERLITE_GROUP_ID_DE` dodają grupy językowe.
Pozostałymi członkostwami i segmentami można zarządzać w MailerLite. Prowadź nowe zapisy przez starter,
aby lokalna lista zawierała komplet zgód i subskrybentów.

Przy lokalnym double opt-in konto MailerLite przeznaczone dla startera może mieć wyłączone
dodatkowe double opt-in dla API i integracji, ponieważ aplikacja synchronizuje po potwierdzeniu.
Jeśli `MODULE_NEWSLETTER=false` i formularz przekazuje zapisy bezpośrednio do MailerLite,
włącz double opt-in dla API w MailerLite.
Wiadomości o artykułach wysyłaj jednym wybranym kanałem.

Po podłączeniu MailerLite do istniejącej listy sprawdź liczbę odbiorców i zleć jednorazową synchronizację:

```bash
make artisan ARGS='newsletter:sync-mailerlite --dry-run'
make artisan ARGS='newsletter:sync-mailerlite'
```

Drugie polecenie przekazuje potwierdzone adresy do MailerLite przez kolejkę.
Nie reaktywuje adresów wcześniej wypisanych lub zablokowanych przez dostawcę.
Kampanie przygotowuje się i uruchamia w panelu MailerLite.

Publiczne demo (`APP_DEMO=true`) pokazuje moduł newslettera i syntetycznych subskrybentów.
Zapisy i wysyłka pozostają zablokowane przez tryb demo.

## API artykułów (dla agentów)

Moduł `article_api` pozwala tworzyć artykuły z plików Markdown bez logowania do panelu. Domyślnie wyłączony: włącz `MODULE_ARTICLE_API=true`, a token utwórz w ustawieniach konta („Tokeny API”) albo na serwerze:

```bash
php artisan content-api:token redaktor@example.test
```

Token działa tylko dla zweryfikowanego konta z dostępem do panelu i włączonym 2FA, domyślnie przez 90 dni i tworzy wyłącznie szkice. `--publish` pozwala też publikować i planować. `php artisan content-api:revoke <email>` usuwa tokeny konta. `GET /api/v1/articles`, `/tags` i `/series` pokazują, co już istnieje. Format żądania: [`docs/api/content-api.openapi.yaml`](docs/api/content-api.openapi.yaml).

```bash
curl -X POST https://example.test/api/v1/articles \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "pl=@wpis.pl.md" -F "en=@wpis.en.md"
```

## Commity, CI i deploy

Przed pierwszym commitem zainstaluj hostowy [Gitleaks 8.30.1](https://github.com/gitleaks/gitleaks/releases/tag/v8.30.1), następnie uruchom `make hooks`. Hooki są wersjonowane w `.githooks`, a PHP/Node uruchamiają w kontenerze (`.githooks/app-run`: z UID/GID hosta jak `make`, a w worktree z zamontowanym katalogiem `.git` głównego repo); nie wykonują automatycznego formatowania ani stagingu. Commit i tytuł PR mają format `type(scope): opis`, z małymi literami typu i limitem 72 znaków. Dozwolone typy: `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `build`, `ci`, `chore`, `style`, `revert`.

Push pozostaje ręczny. GitHub Actions uruchamia CI dla pushy i PR do `develop` oraz `main`; wymagane checki to `commit-convention`, `secrets` i `quality`. Workflow **Deploy** uruchamia wyłącznie człowiek ręcznie. Buduje, testuje i przekazuje do Deployer jeden artefakt z manifestem SHA-256. Nie dodawaj do niego sekretów.

Przed pierwszym deployem administrator GitHub tworzy środowiska `staging` i `production`. Dla obu dodaje zmienne `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PATH` oraz sekrety `DEPLOY_SSH_KEY` i `DEPLOY_KNOWN_HOSTS`; produkcja wymaga reviewera, blokady self-review, braku bypassu administratora i polityki brancha `main`. Staging dopuszcza tylko `develop`, produkcja tylko `main`. Włączenie migracji w ręcznym workflow wymaga osobno zatwierdzonej, kompatybilnej zmiany expand. Recepta [deploy.php](deploy.php) nie wykonuje `migrate:rollback`.

### GitHub Environment i PhpStorm

W GitHub utwórz Environments `staging` i `production`. W każdym z nich ustaw następujące wartości:

| Typ | Nazwa | Znaczenie |
| --- | --- | --- |
| Variable | `DEPLOY_HOST` | Zweryfikowany hostname albo adres IP serwera. |
| Variable | `DEPLOY_USER` | Dedykowane konto SSH używane wyłącznie przez Deployer. |
| Variable | `DEPLOY_PATH` | Katalog aplikacji na serwerze, np. `/var/www/starter`. |
| Secret | `DEPLOY_SSH_KEY` | Prywatny klucz SSH dla `DEPLOY_USER`; nie używaj klucza osobistego. |
| Secret | `DEPLOY_KNOWN_HOSTS` | Zweryfikowany wpis `known_hosts` dla `DEPLOY_HOST`. |
| Variable | `DEPLOY_SMOKE_HOST` | Publiczny host z `APP_URL`; smoke `/health/ready` po przełączeniu łączy się z lokalnym Nginx przez `curl --resolve`. |

Workflow sam ustawia `DEPLOY_ENVIRONMENT`, `DEPLOY_ARTIFACT`, `DEPLOY_ARTIFACT_SHA256` i `DEPLOY_ALLOW_MIGRATIONS` — nie dodawaj ich w GitHub. Przed pierwszym wydaniem administrator przygotowuje też plik `DEPLOY_PATH/shared/.env` na serwerze; nie trafia on ani do repozytorium, ani do artefaktu.

Zależności PHP i JavaScript żyją w nazwanych wolumenach Docker Compose, dlatego nie uruchamiaj hostowego `composer install` ani `npm install` tylko po to, aby zadowolić PhpStorm. Po zmianie lockfile uruchom `make deps`.

W PhpStorm skonfiguruj zdalne runtime'y zamiast lokalnych:

1. W **Settings → PHP → CLI Interpreter** dodaj interpreter **Docker Compose** dla [compose.yaml](compose.yaml), usługi `app`, z PHP pod ścieżką `php`; po `make up` wybierz połączenie z istniejącym kontenerem.
2. W **Settings → PHP → Composer** wybierz ten interpreter i Composer z kontenera (`/usr/local/bin/composer`), następnie zsynchronizuj zależności. Dzięki temu IDE widzi Deployer i funkcje użyte w `deploy.php`.
3. W **Settings → JavaScript Runtime** ustaw zdalny runtime Docker Compose dla usługi `vite` oraz npm z kontenera. Nie klikaj proponowanego hostowego `npm install`.

Jeżeli po konfiguracji IDE nadal wyświetla jedynie powiadomienie o brakującym `vendor` lub `node_modules`, wybierz w nim **Don't show again for this project**. To poprawne dla tego repozytorium: katalogi istnieją w kontenerze, a nie na hoście. W razie zmiany konfiguracji możesz przywrócić takie powiadomienia w **Settings → Appearance & Behavior → Notifications**.

## Układ i odpowiedzialności

| Usługa      | Rola                                                               |
| ----------- | ------------------------------------------------------------------ |
| `app`       | PHP 8.5 FPM; ten sam obraz zawiera CLI, Composer 2 i Node 24       |
| `web`       | Nginx 1.28; public/ i FastCGI, tylko index.php wykonywany jako PHP |
| `vite`      | Vite Plus, HMR i development SSR Inertia; PHP dla Wayfinder        |
| `mysql`     | MySQL 8.4, trwała baza developerska (profil `mysql`, domyślnie)    |
| `postgres`  | PostgreSQL 18, trwała baza developerska (profil `pgsql`)           |
| `redis`     | Redis 8.2 z AOF; cache, sesje, kolejka                             |
| `queue`     | Horizon (`config/horizon.php`), timeout 85 s, 100 s na zatrzymanie |
| `scheduler` | Jeden schedule:work                                                |
| `mailpit`   | Mailpit 1.27, lokalny SMTP i podgląd wiadomości                    |

Dashboard Horizon: `http://localhost:8080/horizon` (tylko administrator, także lokalnie). Readiness: `/health/ready`. SMTP nie ma fallbacku do realnego dostawcy. Baza danych, Redis, SMTP i FPM nie publikują portów hosta. Web, Vite i Mailpit nasłuchują tylko na loopback.

`compose.yaml` opisuje usługi i wolumeny, `docker/local/` zawiera obraz, konfigurację PHP/Nginx i entrypoint. `.dockerignore` ogranicza kontekst budowy do plików runtime — kod, dane i sekrety nie trafiają do obrazu. Runtime jest developerski, nie służy do publikowania produkcji.

Vite współdzieli namespace sieciowy `app`: adres localhost zapisany w `public/hot` działa także dla requestów SSR wykonywanych przez PHP. Restart przez Makefile odtwarza obie usługi razem. Workery PHP-FPM oraz procesy CLI/Node działają jako użytkownik dopasowany do UID/GID hosta. Entrypoint przygotowuje uprawnienia jako root; proces nadrzędny FPM pozostaje root i otwiera logi przed uruchomieniem workerów z ograniczonymi uprawnieniami.

## Konfiguracja, dane i wiele checkoutów

`.env` jest jedyną lokalną konfiguracją aplikacji i Docker Compose; jest ignorowany przez Git. Lokalnie `ADMIN_REQUIRE_TWO_FACTOR=false` upraszcza dostęp do panelu, ale produkcja musi jawnie używać `ADMIN_REQUIRE_TWO_FACTOR=true`. `.env.testing` zawiera bezpieczne, wersjonowane ustawienia testów (SQLite w pamięci, array cache/session i synchroniczna kolejka). Nie kopiuj sekretów produkcyjnych do `.env`. Hasło w przykładzie służy wyłącznie izolowanej bazie lokalnej. Zmiana hasła bazy w env nie zmienia hasła już zainicjowanego użytkownika — wymaga osobnej zmiany w bazie. Silnik wybiera `DB_CONNECTION` (`mysql` + `DB_HOST=mysql`, `DB_PORT=3306` albo `pgsql` + `DB_HOST=postgres`, `DB_PORT=5432`); Makefile uruchamia usługę o profilu równym `DB_CONNECTION` i dokłada profile z `COMPOSE_PROFILES` w `.env`. Zmiana silnika w istniejącym projekcie nie przenosi danych — dane są w osobnych wolumenach `mysql` i `postgres`.

Wolumeny Compose przechowują bazę (MySQL lub PostgreSQL), Redis, storage, bootstrap/cache, vendor i node_modules. Zależności Linux nie mieszają się z macOS; IDE na hoście może nie widzieć nowych paczek z kontenerów. Kod, generowane trasy Wayfinder i public/build pozostają w checkoutcie. Hostowy public/storage jest symlinkiem do storage kontenera, poprawnie rozwiązywanym przez Nginx. Po zatrzymaniu Makefile usuwa public/hot, aby Laravel nie wskazywał na nieczynny Vite.

Drugi checkout: przed setup uruchom `make env`, ustaw w `.env` unikalne `COMPOSE_PROJECT_NAME`, `APP_PORT`, `VITE_PORT`, `MAILPIT_PORT` oraz zgodne `APP_URL`. Potem `make setup`. Nazwa projektu izoluje sieć i wolumeny; porty muszą być wolne. Nie zmieniaj nazwy istniejącego projektu bez wcześniejszego `make down`, bo stare kontenery pozostaną uruchomione.

Nie ma komendy automatycznie kasującej wolumeny. `down` nie usuwa DB, uploadów ani zależności. Migracja danych SQLite i reset bazy są osobnymi świadomymi operacjami. `make test` używa SQLite w pamięci i nie potwierdza wszystkich zachowań produkcyjnych silników — do tego służą `make test-mysql` i `make test-pgsql` (oraz joby CI `tests-mysql` i `tests-pgsql`); `doctor` i setup sprawdzają rzeczywiste połączenie i migracje wybranej bazy. MySQL normalizuje kolumny `json` (sortuje klucze), dlatego modele używają castu `App\Casts\JsonArray`, który porównuje dane bez względu na kolejność kluczy.

## Problemy

- **Cannot connect / permission denied Docker**: uruchom Docker Desktop/Engine i sprawdź dostęp swojego użytkownika do demona.
- **Port is already allocated**: zmień port i powiązany APP_URL w `.env`, następnie `make restart`.
- **Setup przerwany podczas pobierania**: ponów `make setup`; dane i klucz zostaną zachowane.
- **500 lub unhealthy**: `make logs SERVICE=app`, `make logs SERVICE=web`, `make doctor`. Po brakujących zależnościach/migracjach ponów setup.
- **Brak HMR/SSR**: `make logs SERVICE=vite`; używaj localhost; sprawdź zgodność VITE_PORT i restart obu usług. Przy pracy WSL trzymaj repo w linuksowym systemie plików.
- **Brak zmian w workerze**: `make restart`.
- **npm zgłasza brak binariów Linux**: `make deps`; nie kopiuj hostowego node_modules do kontenera.

Obrazy mają przypięte linie wersji, nie digesty. Aktualizacje tych linii pobiera `make build`; zależności aplikacji są instalowane z lockfile. Utrzymanie środowiska obejmuje okresowe przebudowy i `make check`.

Źródła: [Compose — kolejność i gotowość usług](https://docs.docker.com/compose/how-tos/startup-order/), [oficjalny obraz PHP](https://hub.docker.com/_/php), [Vite — opcje serwera](https://vite.dev/config/server-options). Plan produkcji: [środowisko, deployment i logi](docs/foundation/10-local-environment-deployment-and-logs.md).
