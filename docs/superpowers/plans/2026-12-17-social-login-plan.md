# Logowanie przez social (Google, GitHub) — starter i blog

> **Dla wykonawców:** `superpowers:subagent-driven-development` albo `superpowers:executing-plans`.
> Kroki mają checkboxy. Plan jest szkicem do oceny. Auth to zakres HIGH-RISK: każdy krok
> oznaczony **[ZGODA]** wymaga jawnej zgody na konkretny zakres przed implementacją.

**Cel:** czytelnik bloga i klient aplikacji loguje się kontem Google albo GitHub;
funkcja jest modułem startera (domyślnie wyłączonym) i działa na blogu z tymi samymi adresami
zwrotnymi co dziś.

**Architektura:** Laravel Socialite obsługuje przepływ OAuth. Tożsamość zewnętrzna to osobna tabela
`social_identities` (nie kolumny w `users`, **bez zapisywania tokenów dostępu**). Jedna Action
`ResolveSocialUser` decyduje: zalogować, powiązać albo odmówić. Moduł `social_login` w
`config/modules.php`, jak `comments` i `article_api`.

**Stack:** Laravel 13, Fortify, `laravel/socialite`, Inertia v3 + React, Pest.

**Spec:** [doc 02 — bezpieczeństwo](../../foundation/02-security-and-access.md) (social login „wyłącznie po
analizie potrzeby”, linkowanie konta wymaga potwierdzenia tożsamości, ADR-026 komentarze tylko od
zweryfikowanych kont), [plan bloga](2026-12-17-demo-showcase-and-blog-migration-plan.md).

## Stan zastany (sprawdzony 2026-12-17)

- **Starter:** brak Socialite (`composer.json` ma tylko Fortify), brak kolumn OAuth, są passkeys,
  2FA i flaga `APP_REGISTRATION_ENABLED`. Logowanie: `routes/auth.php`, `app/Actions/Fortify/CreateNewUser.php`.
- **Stary blog (produkcja):** `laravel/socialite`, trasy `/auth/{google|facebook|github}` (po migracji zostają Google i GitHub) i
  `/auth/{provider}/callback`, `SocialLoginController`. **Żaden z 3 użytkowników nie ma `google_id`,
  `facebook_id` ani `github_id`** (0/0/0, wszyscy mają hasło) — nie ma tokenów do przeniesienia.
  Decyzja: **tokeny OAuth porzucamy** (nie są potrzebne do logowania), co zamyka wcześniejsze pytanie.
- **Luka w starym kodzie, której nie kopiujemy:** `User::updateOrCreate(['email' => …])` wiąże konto po
  samym adresie e-mail zwróconym przez dostawcę, bez sprawdzenia, czy jest zweryfikowany. To prowadzi do
  przejęcia konta (także administratora). Stary kod zapisuje też `*_token` w otwartym tekście.
- **Dane:** callback bloga na produkcji ma stałe adresy; aby nie zmieniać konsol Google/GitHub/Facebook,
  nowa aplikacja utrzymuje identyczne ścieżki `/auth/{provider}/callback` (bez prefiksu języka).

## Globalne ograniczenia

- Social login nie daje dostępu do panelu: konto utworzone przez dostawcę ma rolę czytelnika, bez ról
  `admin`/`editor`/`viewer`; panel nadal wymaga 2FA (`ADMIN_REQUIRE_TWO_FACTOR`).
- **Nigdy** nie wiążemy po samym e-mailu. Tożsamość i e-mail dostawcy muszą być zweryfikowane.
- Nie zapisujemy `access_token`/`refresh_token`; zapisujemy `provider`, `provider_user_id`, e-mail z chwili linku.
- Sekrety (`*_CLIENT_ID/SECRET`) tylko w `.env` serwera, nie w repozytorium ani w panelu (etap 1).
- Nowa zależność i migracja: osobna zgoda. Nowy komponent UI: najpierw propozycja DS (ADR-019).
- Komunikaty błędów po polsku/angielsku/niemiecku w `lang/{pl,en,de}`; bramka i18n musi przejść.

## Review Focus (przypadki, które psują się najczęściej)

1. Dostawca zwraca **niezweryfikowany** albo pusty e-mail (GitHub bez publicznego e-maila: pobierać główny zweryfikowany z `/user/emails`, zakres `user:email`) → konto nie powstaje, komunikat.
2. E-mail z dostawcy **zgadza się z istniejącym kontem administratora** → brak auto-linku, brak logowania.
3. Konto utworzone przez dostawcę ma losowe, nieznane hasło (kolumna `users.password` jest NOT NULL); odłączenie dostawcy nie zamyka dostępu, bo zweryfikowany e-mail pozwala ustawić hasło przez „Nie pamiętam hasła” — reguły „nie ostatni sposób logowania” nie potrzeba, w zadaniu 5 tylko test, że odłączenie + reset hasła działa.
4. Dwa konta lokalne i jedna tożsamość dostawcy (próba ponownego linku) → unikalny `(provider, provider_user_id)`.
5. Przejęta sesja podpina cudzego dostawcę (stały dostęp): linkowanie i **odłączanie** wymagają świeżego potwierdzenia hasła
   (okno `auth.password_timeout`, jak `password.confirm`); sprawdzane na starcie i w callbacku (przegląd bezpieczeństwa 2026-12-17).
   Powiadomienie e-mail o podpięciu dostawcy: **propozycja do decyzji**, nie zrobione.
6. Wygasły/podmieniony `state`, anulowanie na ekranie dostawcy, błąd sieci → powrót do `/login` z komunikatem, bez 500.

---

## Zadanie 1: zależność, konfiguracja i moduł **[ZGODA: zależność]**

**Pliki:**
- Modify: `composer.json`, `composer.lock` (`laravel/socialite`, wersja z oficjalnego źródła, licencja MIT — zweryfikować)
- Modify: `config/services.php` (`google`, `github`: `client_id`, `client_secret`, `redirect` = `config('app.url').'/auth/{provider}/callback'`)
- Modify: `config/modules.php` (`'social_login' => (bool) env('MODULE_SOCIAL_LOGIN', false)`), `.env.example` (zmienne bez wartości)
- Test: `tests/Feature/Auth/SocialLoginModuleTest.php`

- [ ] **Krok 1:** test `social_login routes return 404 when the module is off` i `redirect goes to the provider when on` (Socialite zmockowany `Socialite::shouldReceive`); czerwony.
- [ ] **Krok 2:** `make composer ARGS='require laravel/socialite'` po zgodzie; wpisać konfigurację; przechodzi.
- [ ] **Krok 3:** commit `feat(auth): add social login module switch`.

## Zadanie 2: model tożsamości **[ZGODA: migracja]**

**Pliki:**
- Create: `database/migrations/…_create_social_identities_table.php` (expand-only)
- Create: `app/Models/SocialIdentity.php`, `database/factories/SocialIdentityFactory.php`
- Modify: `app/Models/User.php` (`socialIdentities(): HasMany`)
- Test: `tests/Feature/Auth/SocialIdentityTest.php`

**Interfejsy:**
- Tabela `social_identities`: `id`, `user_id` (FK `users`, `cascadeOnDelete`), `provider` string(20),
  `provider_user_id` string(191), `email` string(254) null, `created_at`, `updated_at`;
  `unique(provider, provider_user_id)`, `unique(user_id, provider)`.
- Produkuje: `SocialIdentity::query()->where(...)`, `User::socialIdentities()`.

- [ ] **Krok 1:** test `a provider identity is unique across users` i `deleting a user deletes its identities`; czerwony.
- [ ] **Krok 2:** migracja + model + factory; zielony na SQLite i `make test-mysql`.
- [ ] **Krok 3:** commit `feat(auth): store social identities apart from users`.

## Zadanie 3: Action decydująca `ResolveSocialUser`

**Pliki:**
- Create: `app/Actions/Auth/ResolveSocialUser.php`
- Test: `tests/Feature/Auth/ResolveSocialUserTest.php`

**Interfejsy:**
- `handle(string $provider, SocialiteUser $remote, ?User $authenticated): SocialLoginResult`
- `SocialLoginResult` (enum `LoggedIn|Linked|Created|NeedsPasswordLogin|Rejected`) z `?User $user`.
- Reguły: (1) tożsamość istnieje → `LoggedIn`; (2) zalogowany użytkownik → `Linked` (jedna tożsamość na dostawcę);
  (3) brak zweryfikowanego e-maila u dostawcy → `Rejected`; (4) e-mail zgadza się z istniejącym kontem →
  `NeedsPasswordLogin` (bez logowania i bez linku; także zawsze dla kont z rolą panelu); (5) w przeciwnym razie
  `Created` konto z `email_verified_at = now()`, losowym hasłem `Str::random(64)` (nikt go nie zna) i bez ról panelu.

- [ ] **Krok 1:** pięć testów, po jednym na regułę, plus test z Review Focus 2 (e-mail admina → `NeedsPasswordLogin`, brak sesji); czerwone.
- [ ] **Krok 2:** implementacja w jednej transakcji; `Created` nie nadaje ról; zielone.
- [ ] **Krok 3:** commit `feat(auth): resolve social users without linking by email`.

## Zadanie 4: kontroler, trasy i odporność na błędy

**Pliki:**
- Create: `app/Http/Controllers/Auth/SocialLoginController.php` (`redirect(string $provider)`, `callback(string $provider)`)
- Modify: `routes/auth.php` (`/auth/{provider}` i `/auth/{provider}/callback`, `where('provider','google|github')`, middleware `module:social_login`, `throttle`)
- Test: `tests/Feature/Auth/SocialLoginFlowTest.php`

- [ ] **Krok 1:** testy: anulowanie u dostawcy (`InvalidStateException`/`?error=access_denied`) → `/login` z komunikatem, brak 500;
  niedozwolony dostawca → 404; zalogowany użytkownik → powiązanie; `Created` wymusza opcjonalne 2FA tak jak zwykłe logowanie; czerwone.
- [ ] **Krok 2:** kontroler wywołuje `ResolveSocialUser`, mapuje wynik na przekierowanie i `flash`; po `Created` zdarzenie `Registered` (jak Fortify); zielone.
- [ ] **Krok 3:** commit `feat(auth): add social login routes and callback`.

## Zadanie 5: interfejs (logowanie, rejestracja, profil) **[ZGODA: propozycja DS]**

**Pliki:**
- Create: `resources/js/components/auth/social-login-buttons.tsx` (zależy od propozycji prymitywu DS)
- Modify: strony `login` i `register` w `resources/js/pages/auth`, ustawienia profilu (sekcja „Połączone konta” z odłączaniem)
- Modify: `app/Http/Controllers/Settings/…` (`DELETE /settings/social/{provider}` z regułą „nie ostatni sposób logowania”)
- Test: `resources/js/components/auth/social-login-buttons.accessibility.test.tsx`, `tests/Feature/Settings/SocialUnlinkTest.php`

- [ ] **Krok 1:** zaproponować właścicielowi DS wariant przycisku „Kontynuuj z …” (konkretne miejsca: login, register, profil); po akceptacji dalej.
- [ ] **Krok 2:** test dostępności (nazwa dostępna, focus, brak ikon bez etykiety) i test PHP odłączania (Review Focus 3); czerwone.
- [ ] **Krok 3:** implementacja; przyciski tylko dla włączonych dostawców (props z `HandleInertiaRequests`, bez sekretów).
- [ ] **Krok 4:** `make check`; commit `feat(auth): show social login buttons and connected accounts`.

## Zadanie 6: komentarze i inne moduły widzą konto społecznościowe

**Pliki:** Modify: sprawdzenia „zweryfikowane konto” w `comments`/`reactions` jeśli wymagają `hasVerifiedEmail()`.
Test: `tests/Feature/Comments/SocialAccountCommentTest.php`.

- [ ] **Krok 1:** test: konto `Created` z `email_verified_at` może komentować (ADR-026) i nie ma dostępu do `/admin`; czerwony → zielony.

## Zadanie 7: wdrożenie w blogu

**Pliki (repozytorium `dominik-dev`):** `.env.example`, deploy `shared/.env` (sekrety — człowiek).

- [ ] **Krok 1:** po scaleniu startera do bloga (etap A planu bloga) włączyć `MODULE_SOCIAL_LOGIN=true`.
- [ ] **Krok 2:** człowiek przenosi `GOOGLE_*` i `GITHUB_*` (Facebook porzucony) ze starego `shared/.env` do nowej aplikacji; adresy zwrotne bez zmian
  (ścieżki jak dziś), więc konsole dostawców zostają.
- [ ] **Krok 3:** konwerter bazy (`blog:import-legacy`) **nie** przenosi kolumn `*_token`/`*_id` (0 rekordów, wszystkie puste).
- [ ] **Krok 4:** ręczny smoke po wdrożeniu: logowanie Google i GitHub, powiązanie, odłączenie, odmowa dla e-maila admina.

### Stan zadania 7 (2026-12-17)

- Próbny merge `upstream/feat/social-login-foundation` do gałęzi bloga `chore/sync-starter-2026-12`
  przeszedł bez konfliktów (przerwany, blog bez zmian). Blog nie ma własnego kodu social ani
  tras `/auth/*`, więc nic nie koliduje.
- Kolejność: (1) scalenie #274 do `develop` startera, (2) ponowny `merge upstream/develop` w blogu
  + `make check`, (3) migracja `social_identities` na kopii bazy (addytywna), (4) człowiek: aplikacje
  OAuth, sekrety `GOOGLE_*`/`GITHUB_*` w `shared/.env`, `MODULE_SOCIAL_LOGIN=true`, (5) smoke z kroku 4.
- Krok 3 (importer) to ograniczenie dla `blog:import-legacy`: nie czytać `google_id`/`facebook_id`/
  `github_id` ani `*_token` ze starej bazy (0 rekordów, wszystkie puste).
- Do przepięcia na produkcji: stary blog ma te same adresy zwrotne, więc konsole dostawców zostają.

---

## Samoocena

- **Pokrycie:** przepływ (Z3 zrobione 2026-12-17, Z4), model danych (Z2), UI (Z5), integracja z komentarzami (Z6), blog (Z7), moduł i zależność (Z1).
- **Nowe względem starego bloga:** brak auto-linku po e-mailu, brak zapisu tokenów, tożsamości w osobnej tabeli, moduł domyślnie wyłączony.
- **Decyzje właściciela:** (a) dostawcy: **Google i GitHub** (decyzja 2026-12-17; Facebook odpada — niezweryfikowane e-maile, osobna aplikacja Meta); (b) konto powstające z social: rola „czytelnik” bez dostępu do panelu;
  (c) do potwierdzenia: etap 2 — wpisywanie kluczy dostawców w panelu zamiast `.env` (szyfrowana tabela jak `ai_settings`) — osobna migracja i zgoda.
- **Granice agenta:** zakładanie aplikacji OAuth u dostawców, sekrety i wdrożenie robi człowiek.
