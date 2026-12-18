# Wysyłka newslettera przez Amazon SES (SMTP): plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Właściciel włącza w panelu newslettera wysyłkę przez Amazon SES (SMTP); odbicia i skargi z SES blokują adresy.

**Architecture:** Wszystkie maile newslettera dziedziczą po `NewsletterMail`, więc tam jedno miejsce wybiera mailer, nadawcę i nagłówek SES. Mailer `newsletter-ses` jest konfigurowany w locie z `NewsletterSetting` i czyszczony (`Mail::purge`), żeby worker widział zmiany bez restartu. Webhook SNS weryfikuje podpis przez `openssl` i zmienia status subskrybenta (`Bounced`/`Complained`), bez nowej tabeli.

**Tech Stack:** Laravel 13, PHP 8.5, Pest (SQLite), Inertia v3 + React, Wayfinder, spatie/typescript-transformer.

**Spec:** `docs/superpowers/specs/2026-12-18-newsletter-ses-sending-design.md` (zaakceptowana 2026-12-18).

## Global Constraints

- Bez nowych zależności (bez `aws/aws-sdk-php`); SES przez mailer `smtp`: host `email-smtp.<region>.amazonaws.com`, port `587`.
- Migracja addytywna `newsletter_settings`, dokładnie 9 kolumn: `delivery` string(20) default `app`, `ses_region` string(30) null, `ses_smtp_username` text null, `ses_smtp_password` text null, `ses_configuration_set` string(64) null, `ses_sns_topic_arn` string(256) null, `ses_rate_per_second` unsignedSmallInteger default 10, `from_name` string(100) null, `from_address` string(254) null.
- Sekrety (`ses_smtp_username`, `ses_smtp_password`): cast `encrypted`, w `$hidden`, nigdy w propsach, logach, audycie (`RecordAuditEvent::redacted()`), komunikatach błędów.
- Tylko maile newslettera idą przez SES; reset hasła, kontakt, raporty bez zmian.
- Webhook pobiera wyłącznie `https://sns.<region>.amazonaws.com…` (regex hosta `^sns\.[a-z0-9-]+\.amazonaws\.com$`), zarówno `SigningCertURL` (ścieżka kończy się `.pem`), jak i `SubscribeURL`.
- `ses_rate_per_second`: 1–50. Ponawianie maili newslettera: `retryUntil` 24 h, bez `tries`.
- Kod tylko w starterze; blog dostaje go synchronizacją. UI wyłącznie z publicznego API DS (ADR-019), bez nowych tokenów/wariantów.
- Pracuj w izolowanym worktree z własnym `COMPOSE_PROJECT_NAME` (inne sesje commitują w `~/projects/starter`); jedna gałąź `feat/newsletter-ses`, jeden zbiorczy PR do `develop` (commity per task). Agent nie pushuje ani nie merge'uje bez polecenia.
- Przed użyciem API Laravel, którego nie ma jeszcze w repo (`Limit::perSecond`, `middleware()` na powiadomieniu kolejkowanym, `Mail::purge`, klucze mailera `smtp`), sprawdź dokumentację Laravel 13 (Boost `search-docs` albo Context7).
- Po zmianach PHP: `make composer ARGS='exec pint -- --dirty --format agent'`.

## Review Focus

1. SNS wysyła body z `Content-Type: text/plain; charset=UTF-8` → kontroler parsuje surowe body (`json_decode($request->getContent())`), nie `$request->json()`. Test w Task 4.
2. Błąd SMTP SES zawiera login (np. `Failed to authenticate on SMTP server with username "AKIA…"`) → komunikat „wyślij test” ma login i hasło zamienione na `***`. Test w Task 6.
3. Zmiana ustawień SES przy działającym workerze → następny mail używa nowego hosta/loginu. Test w Task 2.
4. Zapis formularza z pustym hasłem SES przy włączaniu `ses`, gdy hasło jest już zapisane → walidacja przechodzi, hasło zostaje. Test w Task 5.
5. Powiadomienie o odbiciu z wieloma odbiorcami, w tym nieznanym adresem → znane adresy zmieniają status, nieznany pomijany, odpowiedź 200. Test w Task 4.

---

### Task 1: Schemat, statusy i tryb wysyłki

**Files:**
- Create: `database/migrations/2026_12_18_120000_add_ses_delivery_to_newsletter_settings_table.php`
- Create: `app/Enums/NewsletterDelivery.php`
- Modify: `app/Enums/NewsletterStatus.php`, `app/Models/NewsletterSetting.php`, `database/factories/NewsletterSettingFactory.php`, `lang/{pl,en,de}/admin.php` (grupa `newsletter`), `app/Http/Controllers/Newsletter/NewsletterActionController.php:41`
- Test: `tests/Feature/Newsletter/SesSettingsModelTest.php`

**Interfaces:**
- Produces: `enum NewsletterDelivery: string { App = 'app'; Ses = 'ses'; }` (`#[TypeScript]`); `NewsletterStatus::Bounced = 'bounced'`, `NewsletterStatus::Complained = 'complained'`; `NewsletterSetting` casts: `delivery` → `NewsletterDelivery`, `ses_smtp_username`/`ses_smtp_password` → `encrypted`, `ses_rate_per_second` → `integer`; factory state `ses()` (region `eu-central-1`, login `AKIATESTUSER`, hasło `test-smtp-password`, rate 10).

- [ ] **Step 1: Test** `the SES secrets are encrypted at rest and hidden`: `NewsletterSetting::factory()->ses()->create()`; surowa wartość `DB::table('newsletter_settings')->value('ses_smtp_password')` ≠ `test-smtp-password`; `toArray()` nie ma kluczy `ses_smtp_username`, `ses_smtp_password`; `delivery` jest `NewsletterDelivery::Ses`. Drugi test: `NewsletterSetting::current()->delivery === NewsletterDelivery::App` bez wiersza (domyślna wartość przez atrybut modelu `$attributes`).
- [ ] **Step 2:** `make test ARGS='--filter=SesSettingsModelTest'` → FAIL (brak kolumn).
- [ ] **Step 3:** Migracja (9 kolumn z Global Constraints, `down()` usuwa je), enum, casty, `$hidden`, `$attributes = ['delivery' => 'app', 'ses_rate_per_second' => 10]`, PHPDoc `@property`, stan factory. Statusy w enumie. Etykiety `bounced` („Adres odbity”/„Bounced”/„Unzustellbar”) i `complained` („Zgłoszony jako spam”/„Marked as spam”/„Als Spam gemeldet”) w grupie `admin.newsletter` (filtr i kolumna w `index.tsx` biorą je z `t(\`admin.newsletter.${status}\`)`). W `NewsletterActionController::showUnsubscribe` status `Bounced`/`Complained` traktuj jak `Unsubscribed` (brak przycisku).
- [ ] **Step 4:** `make artisan ARGS='migrate'`, `make artisan ARGS='typescript:transform --no-interaction'`, test → PASS; `make test ARGS='--filter=Newsletter'` → PASS.
- [ ] **Step 5:** Commit `feat(newsletter): add SES delivery settings and undeliverable statuses`.

### Task 2: Mailer newslettera, nadawca, tempo i ponowienia

**Files:**
- Create: `app/Services/Newsletter/NewsletterMailer.php`
- Modify: `app/Notifications/Newsletter/NewsletterMail.php`, `app/Notifications/Newsletter/SubscriptionConfirmed.php`, `app/Providers/AppServiceProvider.php` (limiter)
- Test: `tests/Feature/Newsletter/SesMailerTest.php`

**Interfaces:**
- Consumes: Task 1 (`NewsletterSetting`, `NewsletterDelivery`).
- Produces:
  - `NewsletterMailer::mailer(): ?string`: `null` przy `App`; przy `Ses` ustawia `config('mail.mailers.newsletter-ses')` (`transport` smtp, `scheme` smtp, `host`, `port` 587, `username`, `password`, `timeout` 10), robi `Mail::purge('newsletter-ses')` i zwraca `'newsletter-ses'`. Ustawienia czyta przy każdym wywołaniu (bez cache w pamięci procesu).
  - `NewsletterMailer::from(): array{address: string, name: string}`: `from_address`/`from_name` albo `config('mail.from.*')`.
  - `NewsletterMailer::configurationSet(): ?string`: tylko przy `Ses`.
  - `NewsletterMailer::smtpConfig(string $region, string $username, string $password): array<string, mixed>`, wspólne z Task 6.
  - Stała `NewsletterMailer::RATE_LIMITER = 'newsletter-mail'`.
- `NewsletterMail::mail()` ustawia `->mailer(...)`, gdy nie `null`, `->from(address, name)` i w `withSymfonyMessage` nagłówek `X-SES-CONFIGURATION-SET`, gdy jest. `tries` usunięte, `retryUntil(): DateTime` = now + 24 h, `backoff` = `[60, 900, 3600]`, `middleware()` zwraca `[new RateLimited(NewsletterMailer::RATE_LIMITER)]`. Limiter w `AppServiceProvider`: `Limit::perSecond(NewsletterSetting::current()->ses_rate_per_second)`.
- `SubscriptionConfirmed::shouldSend()` tylko dla `Active` (jak w `NewArticle`).

- [ ] **Step 1: Testy:**
  - `newsletter mails go through SES and other mails do not`: przy `ses()` `(new ConfirmSubscription($url))->toMail($subscriber)->mailer === 'newsletter-ses'` i `config('mail.mailers.newsletter-ses.host') === 'email-smtp.eu-central-1.amazonaws.com'`, a powiadomienie spoza newslettera (np. reset hasła) nie ma `mailer`.
  - `a settings change reaches the next mail without a restart`: dwa `toMail()` w jednym teście, między nimi `update(['ses_region' => 'eu-west-1'])` → host `email-smtp.eu-west-1.amazonaws.com`.
  - `the app delivery keeps the default mailer`: `mailer` null.
  - `the sender comes from the panel or falls back to the app`: `from_address` ustawione → `MailMessage::$from`; puste → `config('mail.from.address')`.
  - `the configuration set header is added only for SES`: render wiadomości przez callbacki `withSymfonyMessage` na `new Email()`.
  - `a confirmed mail is not sent after leaving`: `shouldSend` false dla `Unsubscribed`/`Bounced`.
  - `newsletter mails retry for a day and are rate limited`: `retryUntil()` ≈ now+24h, `middleware()[0] instanceof RateLimited`.
- [ ] **Step 2:** `make test ARGS='--filter=SesMailerTest'` → FAIL.
- [ ] **Step 3:** Implementacja według Interfaces.
- [ ] **Step 4:** Test → PASS; `make test ARGS='--filter=Newsletter'` → PASS (`DeliveryTest`, `SubscriptionTest` bez regresji).
- [ ] **Step 5:** Commit `feat(newsletter): send newsletter mails through configurable SES mailer`.

### Task 3: Trwałe statusy odbicia i skargi

**Files:**
- Create: `app/Actions/Newsletter/MarkUndeliverable.php`
- Modify: `app/Actions/Newsletter/Unsubscribe.php`, `app/Http/Controllers/Webhooks/MailerLiteWebhookController.php`
- Test: `tests/Feature/Newsletter/UndeliverableTest.php`

**Interfaces:**
- Produces: `MarkUndeliverable::handle(NewsletterSubscriber $subscriber, NewsletterStatus $status, bool $sync = true): void`: przyjmuje tylko `Bounced`/`Complained` (inaczej `InvalidArgumentException`), ustawia status i `unsubscribed_at = now()`, przy `$sync` `SyncNewsletterSubscriber::dispatch($email, false)`; idempotentne.
- `Unsubscribe::handle` nic nie robi dla `Unsubscribed`, `Bounced`, `Complained`.
- MailerLite: `subscriber.bounced` → `Bounced`, `subscriber.spam_reported` → `Complained` (przez `MarkUndeliverable`, `sync: false`); `subscriber.unsubscribed` bez zmian.

- [ ] **Step 1: Testy:**
  - `a bounced reader is not turned into unsubscribed by a later unsubscribe`;
  - `MailerLite bounce and spam map to the new statuses` (podpis HMAC jak w `DeliveryTest`);
  - `a new sign-up from a bounced address asks for confirmation again` (`Subscribe` → `Pending`, `ConfirmSubscription` wysłane; decyzja ze specu);
  - `fan-out skips bounced and complained readers` (`Notification::assertNothingSentTo`).
- [ ] **Step 2:** FAIL → **Step 3:** implementacja → **Step 4:** `make test ARGS='--filter=Newsletter'` PASS.
- [ ] **Step 5:** Commit `feat(newsletter): keep bounced and complained readers blocked`.

### Task 4: Webhook SES (SNS)

**Files:**
- Create: `app/Services/Newsletter/SnsMessageVerifier.php`, `app/Actions/Newsletter/RecordSesFeedback.php`, `app/Http/Controllers/Webhooks/SesWebhookController.php`
- Modify: `routes/web.php` (obok MailerLite), `bootstrap/app.php` (`preventRequestForgery` except `webhooks/ses`), `tests/Feature/Architecture/RoutesAuthTest.php` (wpis `'POST webhooks/ses' => 'webhook SES/SNS weryfikowany podpisem certyfikatu AWS (moduł newsletter)'`)
- Test: `tests/Feature/Newsletter/SesWebhookTest.php`

**Interfaces:**
- Consumes: `MarkUndeliverable` (Task 3), `NewsletterSetting::ses_sns_topic_arn` (Task 1).
- Produces:
  - `SnsMessageVerifier::verify(array $payload, string $topicArn): bool`: temat równy, host i ścieżka certyfikatu jak w Global Constraints, klucze do podpisu zależne od `Type` (jak igrit `NewsletterTrackingService::isValidSnsMessage`), `SignatureVersion` 1 → SHA1, 2 → SHA256, certyfikat `Cache::remember` 24 h, `Http::timeout(10)`.
  - `SnsMessageVerifier::isAwsUrl(string $url): bool`.
  - `RecordSesFeedback::handle(array $notification): void`: `notificationType` albo `eventType`; `Bounce` z `bounceType = Permanent` → `Bounced` dla każdego `bouncedRecipients[].emailAddress`; `Complaint` → `Complained`; adresy lowercase + trim, nieznane pominięte; `sync: true`.
  - Trasa `POST /webhooks/ses`, nazwa `webhooks.ses`, middleware `['module:newsletter', 'throttle:120,1']`. Kontroler: pusty temat w ustawieniach → 404; `json_decode($request->getContent(), true)`; nieważny → 403; `SubscriptionConfirmation` → `GET SubscribeURL` tylko gdy `isAwsUrl`; `Notification` → `RecordSesFeedback` z `json_decode($payload['Message'])`; odpowiedź 200 `{"message":"ok"}`.
- [ ] **Step 1: Testy** (helper w pliku testu: `openssl_pkey_new` + samopodpisany cert przez `openssl_csr_new`/`openssl_csr_sign`, `Http::fake(['sns.eu-central-1.amazonaws.com/*' => cert PEM])`, podpis `openssl_sign`; żądania wysyłane jako `$this->call('POST', route('webhooks.ses'), server: ['CONTENT_TYPE' => 'text/plain; charset=UTF-8'], content: json_encode($payload))`):
  - `a permanent bounce blocks every known recipient` (dwóch znanych + jeden nieznany → 200, dwóch `Bounced`);
  - `a complaint marks the reader` (`Complained`), `a transient bounce changes nothing`;
  - `signature version 2 is accepted`;
  - `a wrong topic, a foreign certificate host or a bad signature change nothing` (dataset, 403, brak zmian, brak `Http` do obcego hosta przez `Http::assertNotSent`);
  - `the subscription is confirmed only on an AWS address` (`SubscribeURL` `https://evil.example/…` nie jest pobierany);
  - `without a topic in the settings the webhook is off` (404).
- [ ] **Step 2:** FAIL → **Step 3:** implementacja → **Step 4:** `make test ARGS='--filter="SesWebhookTest|RoutesAuthTest"'` PASS.
- [ ] **Step 5:** Commit `feat(newsletter): handle SES bounces and complaints from SNS`.

### Task 5: Zapis ustawień SES

**Files:**
- Modify: `app/Http/Requests/Admin/Newsletter/UpdateNewsletterSettingsRequest.php`, `app/Actions/Newsletter/UpdateNewsletterSettings.php`, `app/Http/Controllers/Admin/Newsletter/NewsletterSettingsController.php`
- Create: `app/Enums/SesRegion.php` (allowlista regionów SES z SMTP; co najmniej `eu-central-1`, `eu-west-1`, `eu-west-2`, `eu-west-3`, `eu-north-1`, `eu-south-1`, `us-east-1`, `us-east-2`, `us-west-2`; lista do potwierdzenia w dokumentacji AWS)
- Test: `tests/Feature/Admin/NewsletterSesSettingsTest.php`

**Interfaces:**
- Reguły: `delivery` required `Rule::enum(NewsletterDelivery)`; `ses_region` `Rule::enum(SesRegion)`, required_if `delivery=ses`; `ses_smtp_username` / `ses_smtp_password` nullable, `min:8|max:255|regex:/^\S+$/`, wymagane przy `ses` tylko wtedy, gdy brak zapisanej wartości (`after()` z `NewsletterSetting::current()`); `ses_configuration_set` `regex:/^[A-Za-z0-9_-]{1,64}$/`; `ses_sns_topic_arn` `regex:/^arn:aws:sns:[a-z0-9-]+:\d{12}:[A-Za-z0-9_-]{1,256}$/`; `ses_rate_per_second` `integer|between:1,50`; `from_name` `max:100`; `from_address` `email:rfc|max:254`.
- Akcja: sekrety dopisane do `SECRETS` (puste pole = bez zmiany, audyt `redacted()`); reszta pól do listy zwykłych z `RecordAuditEvent::change`.
- Propsy `edit()`: `delivery`, `sesRegion`, `hasSesUsername`, `hasSesPassword`, `sesConfigurationSet`, `sesSnsTopicArn`, `sesRatePerSecond`, `fromName`, `fromAddress`, `defaultFrom` (`config('mail.from.address')`), `regions` (wartości enumu), `sesWebhookUrl` (`route('webhooks.ses')`).
- [ ] **Step 1: Testy:**
  - `SES needs a region and credentials`;
  - `an empty password keeps the stored one when SES is switched on` (Review Focus 4);
  - `SES secrets never reach the page or the audit` (`AssertableInertia` bez wartości, `AuditLog` bez `test-smtp-password`);
  - `editors cannot change delivery` (403, bez zmian);
  - `the topic ARN and region are validated` (dataset złych wartości).
- [ ] **Step 2:** FAIL → **Step 3:** implementacja → **Step 4:** `make test ARGS='--filter=Newsletter'` PASS.
- [ ] **Step 5:** Commit `feat(newsletter): store SES delivery settings from the panel`.

### Task 6: „Wyślij test”

**Files:**
- Create: `app/Actions/Newsletter/SendSesTestMail.php`, `app/Http/Requests/Admin/Newsletter/SendSesTestMailRequest.php`, metoda `test` w `NewsletterSettingsController`
- Modify: `routes/admin.php` (`POST /newsletter/settings/test`, nazwa `newsletter.settings.test`, `can('updateSettings', NewsletterSubscriber::class)`, `password.confirm`, `throttle:5,1`)
- Test: `tests/Feature/Admin/NewsletterSesTestMailTest.php`

**Interfaces:**
- Consumes: `NewsletterMailer::smtpConfig()` (Task 2), reguły SES z Task 5 (bez `delivery`).
- Produces: `SendSesTestMail::handle(string $region, string $username, string $password, array{address: string, name: string} $from, string $to): ?string`: zwraca `null` przy sukcesie albo komunikat błędu z podmienionymi `$username` i `$password` na `***`. Mailer tymczasowy `newsletter-ses-test` (config + `Mail::purge`), `Mail::mailer(...)->raw(...)`. Wyjątek `TransportExceptionInterface` łapany, nic innego.
- Kontroler: puste sekrety uzupełnia zapisanymi; `to` = e-mail zalogowanego; nic nie zapisuje; sukces → toast; błąd → `back()->withErrors(['ses_test' => ...])`.
- [ ] **Step 1: Testy:**
  - `a test mail uses the typed values without saving them`: po żądaniu `config('mail.mailers.newsletter-ses-test.host')` to host z wpisanego regionu, `newsletter_settings` bez zmian, mail zarejestrowany przez `Mail::fake()` (jeśli fake nie obejmuje `raw` na nazwanym mailerze, wysyłaj `Mailable` zamiast `raw`);
  - `the SMTP error is shown without secrets` (sterownik `smtp` nadpisany w teście przez `Mail::extend('smtp', ...)` transportem, rzucający `TransportException('Failed to authenticate on SMTP server with username "AKIATESTUSER"…')` → błąd zawiera `***`, nie zawiera `AKIATESTUSER`) (Review Focus 2);
  - `stored secrets fill empty fields`; `editors cannot send a test` (403).
- [ ] **Step 2:** FAIL → **Step 3:** implementacja → **Step 4:** PASS, `make artisan ARGS='wayfinder:generate'`.
- [ ] **Step 5:** Commit `feat(newsletter): test SES credentials from the panel`.

### Task 7: Sekcja „Wysyłka” w panelu

**Files:**
- Modify: `resources/js/pages/admin/newsletter/settings.tsx`, `lang/{pl,en,de}/admin.php` (grupa `newsletter`)
- Test: brak nowego testu zachowania (logika w Task 5–6); kontrola `ui-contract` i ręczna weryfikacja

**Interfaces:**
- Consumes: propsy z Task 5, trasy Wayfinder `update` i `test` z `@/routes/admin/newsletter/settings`.
- Pola (istniejące prymitywy z importów strony: `SelectField`, `TextField`, `PasswordField`, `FormActions`): sposób wysyłki (`app`/`ses`); przy `ses`: region, login (`PasswordField`, podpowiedź `secretKept`/`secretMissing`), hasło, configuration set, temat SNS, tempo; zawsze: nazwa i adres nadawcy (placeholder = `defaultFrom`), adres webhooka SES tylko do odczytu, przycisk „Wyślij test na mój adres” (osobny `useForm` lub `router.post` z wartościami formularza), błąd `ses_test` przy przycisku. Podpowiedź: domena nadawcy musi być zweryfikowana w SES, a wyjście z sandboxa SES zależy od AWS.
- [ ] **Step 1:** Implementacja + teksty PL/EN/DE.
- [ ] **Step 2:** `make npm ARGS='run types:check'`, kontrola `ui-contract` z `make check` → PASS.
- [ ] **Step 3:** Ręcznie w przeglądarce (`make up`, `/admin/newsletter/settings`): przełączenie na SES pokazuje pola, zapis z pustym hasłem zachowuje sekret, test z fałszywym loginem pokazuje błąd bez loginu; zrzuty light i dark, mobile 375 px.
- [ ] **Step 4:** Commit `feat(newsletter): add SES delivery section to newsletter settings`.

### Task 8: Weryfikacja całości

- [ ] `make check` → PASS (pint, phpstan, lint, ui-contract, testy).
- [ ] `make test` → PASS; `make test-mysql` → PASS (migracja na MySQL).
- [ ] `git status --short`, `git diff --cached` tylko pliki tego planu; opis PR: co, dlaczego, komendy z wynikiem, zgody (migracja 9 kolumn, sekrety, webhook; 2026-12-18), instrukcja konfiguracji AWS dla właściciela (weryfikacja domeny + DKIM, dane SMTP, temat SNS z subskrypcją HTTPS na `sesWebhookUrl`, Configuration Set z eventami Bounce/Complaint albo powiadomienia na tożsamości), czego nie sprawdzono (prawdziwe SES).
