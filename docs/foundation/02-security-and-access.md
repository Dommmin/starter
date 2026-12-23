# Bezpieczeństwo i dostęp

## Cel

Zapewnić sprawdzalny zestaw kontroli dla małej aplikacji klienta. To proponowany threat model, nie wynik pentestu istniejącej aplikacji. Brak kodu i konfiguracji oznacza brak podstaw do deklarowania zgodności lub bezpieczeństwa wdrożenia.

## Decyzje i uzasadnienie

### ADR-008: sesja serwerowa, Fortify, MFA administratora

Status: proponowany; obowiązkowa akceptacja człowieka dla zmian bezpieczeństwa wynika z wymagań użytkownika. E-mail/hasło, reset i weryfikacja e-mail z oficjalnego scaffoldu; TOTP i recovery codes dla admina. Rejestracja publiczna wyłączona. Dodanie admina przez kontrolowaną procedurę z jednorazowym zaproszeniem lub ustanowieniem hasła; bez hasła w seederze, logach i PR. MFA nie może być wyłącznie opcją ukrytą w ustawieniach: middleware blokuje panel do potwierdzenia konfiguracji, a dostępne są jedynie enrollment/logout/recovery. [Fortify](https://laravel.com/framework/docs/13.x/fortify).

Alternatywy: zewnętrzny IdP (mniej odpowiedzialności za auth, koszt i zależność); passkeys (odporność na phishing, proces odzyskiwania i urządzenia); magic link (zależność od skrzynki); OTP e-mail/SMS (limity, koszt, phishing). Social login wyłącznie po analizie potrzeby; account linking wymaga potwierdzenia istniejącej tożsamości, nie samej zgodności adresu. TOTP nie jest odporny na phishing, dlatego nie traktować go jako końca rozwoju auth.

### ADR-009: minimalne dane, jawna autoryzacja i audyt

Status: proponowany. Uprawnienia poprzez Laravel policies, default deny, oddzielne operacje publikacji i zarządzania kontami. Uprawnienia są sprawdzane względem bazy danych przez `User::hasPermission()` (`spatie/laravel-permission`, ADR-024), a role `admin`, `editor`, `viewer` pozostają stałym zestawem z seeda. Od 2026-12-22 (decyzja właściciela) panel pozwala tworzyć role własne z zamkniętego zestawu uprawnień: `roles.manage` ma `admin`, role może tworzyć także klient, ale nikt nie nadaje więcej, niż sam ma; role wbudowane i własna rola są tylko do odczytu; bez dowolnych uprawnień spoza zestawu. Zmiana uprawnień od razu unieważnia odpowiedni cache; odebranie dostępu nie czeka na ponowny login. Cache uprawnień żyje najwyżej minutę (`config/permission.php`), bo żądanie, które czytało przed commitem, może zapisać stare dane już po unieważnieniu. Identyfikatory nie stanowią zabezpieczenia przed IDOR. Administrator nie dostaje automatycznie dostępu do sekretów infrastruktury.

Role panelu (enum `UserRole`, decyzja właściciela 2026-10-16; od 2026-12-07 przechowywane w bazie, ADR-024): `admin` — wszystko, w tym użytkownicy, audyt, ustawienia, formularze kontaktowe i usuwanie; `editor` — tworzy, edytuje i publikuje treści, czyta wiadomości kontaktowe; `viewer` — tylko odczyt: dashboard, listy treści i mediów, edytory w trybie tylko do odczytu, podgląd szkiców i pobieranie mediów, bez wiadomości kontaktowych (dane osobowe), użytkowników, audytu i ustawień. Polityki sprawdzają uprawnienie per operacja (`{resource}.{ability}`) przez `User::hasPermission()`, a warunki modelowe (własność rekordu, domyślny formularz, własne konto) pozostają w politykach; każda zmiana viewera kończy się 403 bez skutku w danych (`ViewerRoleTest`, `PermissionMatrixTest`). Wymóg 2FA obejmuje wszystkie role panelu.

### ADR-024: role i uprawnienia w bazie (`spatie/laravel-permission`)

Status: decyzja właściciela 2026-12-07 (faza 1.1 w [20 — moduły startera](20-starter-modules-and-blog-migration.md)); zakres zaakceptowany przed implementacją.

Decyzja: `spatie/laravel-permission` 8.6.0 (MIT, PHP ^8.3, Laravel 12/13) przechowuje role i uprawnienia w bazie. Uprawnienia są zamkniętym zestawem `App\Enums\Permission` (`{resource}.{ability}` oraz `panel.access` i `horizon.view`). Zasoby generowane przez `app:make-resource` rejestrują swój kebab-plural w `config/permissions.php`, a idempotentny `RolePermissionSeeder` (`syncPermissions`, reset cache uprawnień) nadaje je rolom: `admin` dostaje wszystko poza uprawnieniami zastrzeżonymi (`Permission::reserved()`), `editor` wszystko poza `export` i poza `delete` cudzych rekordów, `viewer` tylko odczyt. `User::hasPermission()` jest jedynym punktem sprawdzenia; uprawnienie nieistniejące w bazie jest odrzucane. Od 2026-12-22 rola obowiązuje w każdym środowisku, także w `local`; rolę nadaje `app:user-role` (`make artisan ARGS='app:user-role email@example.com admin'`). `auth.user.role` pochodzi z akcesora `role` (pierwsza rola konta), a kolumna `users.role` została usunięta migracją po backfillu.

Alternatywy: statyczny enum ról z własnymi metodami `isAdmin()`/`canEditContent()` (mniej kodu, ale każda zmiana zakresu roli to przebudowa logiki i brak audytu uprawnień); własna tabela ról i pivotów (duplikacja paczki).

Konsekwencje: dochodzą tabele `roles`, `permissions` i pivoty oraz cache uprawnień, który trzeba unieważniać po zmianie ról (seeder, `PermissionRegistrar`) i który żyje najwyżej minutę. Każda zmiana `App\Enums\Permission` lub `config/permissions.php` wymaga ponownego uruchomienia `RolePermissionSeeder`. Zmiana zakresu roli wbudowanej to zmiana kodu i seeda. Decyzja właściciela 2026-12-22: administrator (`roles.manage`), także po stronie klienta, tworzy w panelu role własne; nadaje tylko uprawnienia, które sam ma, a zapis i usunięcie wymagają potwierdzenia hasła i trafiają do audytu (`SaveRole`, `DeleteRole`, `RoleManagementTest`). Seeder nie zmienia ról własnych. Uprawnienie zastrzeżone `themes.advanced` (własny CSS i pełny zestaw kolorów motywu) nie należy do żadnej roli i nie ma go w edytorze ról; nadaje je i odbiera tylko `app:user-permission {email} themes.advanced [--revoke]`, bezpośrednio kontu, z wpisem `user.permission_changed` w audycie. Zwykły administrator nie edytuje ani nie usuwa konta, które je ma, a zmiana roli go nie odbiera. Dowód: `tests/Feature/PermissionMatrixTest.php` (macierz ról, odrzucenie nieznanego uprawnienia, idempotentność seedera, uprawnienia zasobów generowanych, pojedyncza rola) oraz istniejące testy odmowy.

### ADR-025: treści markdown — referencje sprawdzane przy zapisie, sanityzacja przy renderze

Status: decyzja właściciela 2026-12-08 (faza 1.2 w [20 — moduły startera](20-starter-modules-and-blog-migration.md)); zakres zaakceptowany przed implementacją.

Decyzja: treść artykułu lub strony zapisana jako markdown jest zwykłym stringiem w `body_markdown`; serwer jej nie ufa i nie poprawia jej składni. Przy zapisie reguła `App\Rules\MarkdownDocument` sprawdza to, czego nie da się sprawdzić przy renderze: limit 200 000 bajtów, maksymalnie 100 obrazów oraz to, że każdy obraz jest referencją `media:<id>` wskazującą istniejący, czysty asset z wariantami. Linki nie są sprawdzane przy zapisie — o tym, co dostaje odwiedzający, decyduje renderer. Render jest zamknięty podwójnie: `react-markdown` działa bez `rehype-raw`, więc surowy HTML w źródle jest ignorowany, a `rehype-sanitize` z własnym schematem przepuszcza w `href` tylko `http`, `https` i `mailto` oraz atrybut `data-media-id` dla obrazów DAM. Obraz, którego id nie ma w mapie wariantów (usunięty asset, plik odrzucony przez skan), nie renderuje się wcale — w HTML nie ma pustego znacznika ani adresu URL zasobu.

Alternatywy: walidacja i sanityzacja markdown po stronie serwera do HTML (jak dla Tiptap) — duplikuje renderer i rozjeżdża się z podglądem redaktora; samo `rehype-sanitize` bez walidacji referencji (osierocone obrazy i cudze id w treści); zapisywanie w treści adresów URL obrazów (omija DAM, wygaszanie wariantów i skan).

Konsekwencje: składnia markdown nie jest walidowana po stronie serwera — błędny markdown renderuje się tak, jak rozumie go `remark`, a redaktor widzi ten sam wynik w podglądzie. Edytor w panelu zmienia wyłącznie źródło markdown, więc nie przepisuje treści na inną notację. Dowód: `tests/Unit/MarkdownDocumentTest.php`, `tests/Unit/MarkdownTextTest.php`, `tests/Feature/Content/MarkdownImageTest.php`, `resources/js/design-system/primitives/markdown-field.accessibility.test.tsx`.

### ADR-026: komentarze tylko od zweryfikowanych kont, pierwszy komentarz moderowany

Status: decyzja właściciela 2026-12-08 (faza 1.3 w [20 — moduły startera](20-starter-modules-and-blog-migration.md), [projekt](../superpowers/specs/2026-12-08-comments-module-design.md)); zgoda obejmuje schemat (`comments`, `comment_mentions`, `articles.comments_enabled`, `users.comment_notifications`), uprawnienia `comments.view_any|moderate|delete` i publiczną rejestrację we wdrożeniach z komentarzami.

Decyzja: moduł jest domyślnie wyłączony (`MODULE_COMMENTS`). Komentują tylko zalogowane konta z potwierdzonym adresem; gości nie ma. Treść to zwykły tekst do 2000 znaków, renderowany z escapowaniem, bez klikalnych linków. Komentarz publikuje się od razu, gdy konto ma uprawnienie `comments.moderate` albo co najmniej jeden zatwierdzony i żadnego ukrytego komentarza; w pozostałych przypadkach czeka w kolejce. Wzmianki i podpowiedzi obejmują wyłącznie autorów widocznych komentarzy w tej dyskusji; payload nie zawiera adresów e-mail. Ochrona przed spamem: limit 5 na minutę i 30 na godzinę na konto, pole-pułapka, odrzucenie powtórki tej samej treści w tym samym wątku w 60 s; moderatorzy dostają maile tylko do trzeciego oczekującego komentarza jednego konta. Autor nie usunie własnego ukrytego komentarza (inaczej cofnąłby karę kolejki), a usunięcie cudzego komentarza, także ze strony artykułu, trafia do audytu. Maile nie zawierają treści komentarza. Usunięcie konta, z panelu lub przez właściciela, czyści treść i autorstwo jego komentarzy także przy wyłączonym module.

Alternatywy: komentarze gości (spam i nowe dane osobowe), obie drogi z przełącznikiem (podwójne reguły i testy), usługa zewnętrzna (przekazanie danych czytelników).

Konsekwencje: wdrożenie z komentarzami musi włączyć rejestrację (`APP_REGISTRATION_ENABLED=true`), czyli przyjąć publiczne zakładanie kont i działającą pocztę; `ops:doctor` ostrzega, gdy moduł działa bez rejestracji. Cel, podstawę i retencję danych czytelników ustala administrator danych. Moderacja wymaga roli z uprawnieniem także w `local` (rolę nadaje `app:user-role`). Dowód: `tests/Feature/Comments/`, `tests/Feature/Admin/CommentModerationTest.php`, `tests/e2e/comments.spec.ts`.

### ADR-027: reakcje tylko od zweryfikowanych kont, publicznie same liczby

Status: decyzja właściciela 2026-12-08 (faza 1.4, [projekt](../superpowers/specs/2026-12-08-reactions-module-design.md)); zgoda obejmuje tabelę `reactions`.

Decyzja: moduł domyślnie wyłączony (`MODULE_REACTIONS`). Głos oddaje tylko zalogowane konto z potwierdzonym adresem, jeden na obiekt, z limitem 30 żądań na minutę i tylko na to, co publicznie widać. Strona dostaje liczby i własny głos, nigdy listę głosujących. Usunięcie konta, komentarza lub trwałe usunięcie artykułu usuwa głosy. Bez nowych uprawnień.

Konsekwencje: wdrożenie z reakcjami musi włączyć rejestrację, jak przy komentarzach. Dowód: `tests/Feature/Reactions/`, `tests/e2e/comments.spec.ts`.

### ADR-030: opcjonalny Cloudflare Turnstile w formularzach publicznych

Status: decyzja właściciela 2026-12-09; zgoda obejmuje tabelę `turnstile_settings`, szyfrowany klucz tajny i rozszerzenie CSP o `challenges.cloudflare.com` tylko przy włączonym Turnstile.

Decyzja: Turnstile jest domyślnie wyłączony i włącza się wyłącznie kluczem witryny i kluczem tajnym zapisanymi w panelu (*Status techniczny → Ochrona przed spamem*; zapis i usunięcie wymagają ponownego podania hasła). Klucz tajny trafia do osobnej tabeli zaszyfrowany `APP_KEY`, nie wraca do przeglądarki, nie trafia do cache ani do audytu (`turnstile_settings.updated` zapisuje klucz witryny i sam fakt zmiany sekretu). Widżet obejmuje formularz kontaktowy, zapis do newslettera i komentarze; weryfikacja idzie po stronie serwera przez `siteverify`, bez nowej zależności. Brak tokenu to błąd walidacji przy formularzu (odwiedzający z zablokowanym skryptem może zareagować); token odrzucony przez Cloudflare dostaje tę samą odpowiedź co pozostałe sygnały spamu (formularz kontaktowy i komentarze: sukces bez zapisu; newsletter: sukces bez wywołania dostawcy). Awaria działa otwarcie: gdy Cloudflare nie odpowiada (timeout 5 s, 5xx, nieoczekiwana odpowiedź) albo odrzuca naszą konfigurację (`invalid-input-secret`, `internal-error`), zgłoszenie przechodzi, a pozostałe zabezpieczenia (pole-pułapka, czas wypełnienia, limity) nadal działają; zdarzenie trafia do logu bez tokenu i sekretu. Konsekwencja: gdy sam skrypt widżetu nie załaduje się u odwiedzającego (blokada, awaria Cloudflare), formularz pokaże błąd o brakującej weryfikacji.

Alternatywy: stała captcha w `.env` (zmiana wymaga wdrożenia), reCAPTCHA/hCaptcha (więcej danych odwiedzających), awaria zamknięta (awaria Cloudflare blokuje formularze). Dowód: `tests/Feature/Turnstile/TurnstileTest.php`, `resources/js/design-system/primitives/turnstile-field.test.tsx`.

## Threat model

Zasoby: konta i sesje, treści przed publikacją, dane kontaktowe, przyszłe dokumenty klienta, backupy, obrazy, sekrety deployu i dostępność. Aktorzy: gość, bot, editor, admin, developer, agent AI, dostawca, atakujący z przejętym kontem lub zależnością. Granice zaufania: Internet → proxy → Laravel → DB/queue/storage; aplikacja → mail/monitoring; PR → CI → GHCR → hosting; dokumenty i wyniki narzędzi → agent. Osobne środowiska i osobne projekty klientów nie współdzielą credentiali.

| Zagrożenie / ścieżka                                         | Priorytet        | Kontrola                                                                      | Dowód i właściciel                                      |
| ------------------------------------------------------------ | ---------------- | ----------------------------------------------------------------------------- | ------------------------------------------------------- |
| Editor zmienia ID i publikuje cudzy/chroniony zasób          | P0               | Policy, ograniczony query scope, jawne pola zapisu                            | Test 403/404 oraz brak zmiany DB; backend reviewer      |
| Bot przejmuje konto, resetuje hasło lub brute-force TOTP     | P0               | Limity, ogólne odpowiedzi, MFA, alerty                                        | Feature/E2E reset/MFA/429; security reviewer            |
| Treść strony/formularza uruchamia skrypt                     | P0               | Sanitizer rich textu, zamknięty schema Tiptap, CSP                            | Payload XSS nie wykonuje się; frontend reviewer         |
| Zgłoszenia zalewają skrzynkę/kolejkę                         | P0               | Limity per IP i globalne, deduplikacja, rozmiar payloadu                      | Test burst, metryka backlog; operator                   |
| Agent/PR przejmuje sekret produkcji                          | P0               | Brak credentiali u agenta/PR, chronione workflows, approval                   | Próba deployu agenta odrzucona; właściciel GitHub       |
| Pakiet/skrypt instalacyjny lub obraz jest złośliwy           | P0               | Pinning, review scripts/plugins, audyty, archiwum z manifestem i sumą SHA-256 | Raport supply-chain; reviewer CI                        |
| Uszkodzona migracja lub awaria DB niszczy dane               | P0               | Expand/contract, backup poza hostem, restore drill                            | Odtworzenie i pomiar RTO/RPO; operator                  |
| Plik polyglot/SVG/PDF/ZIP wykonuje kod lub wyczerpuje zasoby | Przed uploadem   | Kwarantanna, allowlista, izolowane konwersje i skan                           | Test pliku niebezpiecznego, timeoutu skanera; security  |
| Webhook odtworzony lub import URL prowadzi do SSRF           | Przed integracją | Podpis, deduplikacja, ograniczenia egress                                     | Zły podpis/replay/prywatny IP odrzucony; backend        |
| Log, backup lub zewnętrzny AI ujawnia PII                    | P0               | Redakcja, szyfrowanie, retencja, minimalny dostęp                             | Przegląd próbek i próbne usuwanie; administrator danych |

## Mapowanie OWASP Top 10

Stosujemy aktualną edycję [OWASP Top 10:2025](https://owasp.org/Top10/2025/). Poniższe kontrole są projektem dla tego startera, nie certyfikacją OWASP.

| Kategoria                | Kontrola w tym planie                                                         |
| ------------------------ | ----------------------------------------------------------------------------- |
| A01 — kontrola dostępu   | Policies, negatywna macierz ról, scope zapytań i plików; ochrona SSRF         |
| A02 — konfiguracja       | Debug off, HTTPS, prywatne DB, brak otwartych dashboardów, bezpieczne cookies |
| A03 — łańcuch dostaw     | Lockfile, audyty, przegląd plugins/scripts, przypięte actions i obrazy        |
| A04 — kryptografia       | TLS, bezpieczne haszowanie haseł, osobne klucze i kopie szyfrowane            |
| A05 — injection          | Parametryzacja SQL, allowlista sortowania, escaping, brak dowolnych poleceń   |
| A06 — projekt            | Threat model i analiza nadużyć dla każdego nowego procesu                     |
| A07 — auth               | MFA, sesje, reset, rate limits, anti-enumeration                              |
| A08 — integralność       | Podpis webhooka/artefaktu, deduplikacja, kontrola importów                    |
| A09 — logi i alerty      | Audit, redakcja, alarm i przypisany operator                                  |
| A10 — sytuacje wyjątkowe | Fail closed, timeouts, retry z limitem, transakcje i odzyskiwanie             |

## Auth, sesje i urządzenia

- Hasła: minimum 8 i maksimum 128 znaków (decyzja właściciela D11 z 2026-10-12, zgodna z `Password::defaults()`), z małą i wielką literą, cyfrą oraz symbolem; menedżery haseł i wklejanie są dozwolone. Produkcja odrzuca hasło obecne w wycieku przez `Password::uncompromised()`; zapytanie korzysta z modelu k-anonimowości. Nie wymuszać sztucznych cyklicznych zmian; zmiana przy kompromitacji. Używać hashera Laravel, parametry sprawdzić pomiarem obciążenia. Nie implementować własnej kryptografii.
- Rate limiting startowo: login 5 prób/min dla kombinacji znormalizowany identyfikator + IP oraz limit IP; reset 3/15 min dla identyfikatora i limit globalny; TOTP 5/min dla wyzwania/sesji; kontakt 5/10 min/IP plus budżet globalny. To propozycje do testu NAT/DoS, nie domyślne wartości Laravel.
- Unikać trwałej blokady po kilku próbach, bo umożliwia DoS na cudze konto. Stosować narastające opóźnienie i czasowe ograniczenia; ręczne zawieszenie konta osobną operacją z audytem.
- Reset/rejestracja zwracają ogólny komunikat i zbliżone zachowanie czasowe dla istniejącego i nieistniejącego adresu. Dostarczenie asynchroniczne nie powinno ujawniać istnienia konta. Token resetu jednorazowy, wygasa; po resecie unieważnienie pozostałych sesji.
- TOTP aktywne dopiero po weryfikacji kodu; recovery code jednorazowy i chroniony na dysku zgodnie z mechanizmem Fortify. Brak kodów w logach, monitoringu i analityce. Zmiana MFA, hasła, e-maila i recovery codes wymaga świeżego potwierdzenia tożsamości. Awaryjne odzyskanie admina przez nazwanych ludzi, z weryfikacją i audytem.
- Regeneracja ID sesji przy loginie; unieważnienie sesji i odświeżenie CSRF po logout. Startowo idle admina 30 min, maksymalna sesja 12 h, brak remember-me dla admina. UI listy urządzeń P1; możliwość centralnego odebrania wszystkich sesji P0. Opis urządzenia i IP orientacyjny, z minimalną retencją.
- Cookies sesyjne: Secure, HttpOnly, SameSite=Lax, możliwie host-only. Token cookie wymagający odczytu JS nie dostaje mechanicznie HttpOnly. Każda integracja cross-site wymaga osobnej analizy; CORS domyślnie bez dodatkowych originów. `SESSION_ENCRYPT=true` szyfruje dane sesji przed zapisem; jego pierwsze włączenie unieważnia istniejące sesje, więc jest elementem planowanego release'u.

### Globalne domyślne zabezpieczenia Laravel

`AppServiceProvider` ustanawia wspólne reguły runtime. Poza produkcją `Model::shouldBeStrict(true)` odrzuca lazy loading relacji, ciche odrzucanie atrybutów spoza fillable oraz odczyt atrybutu niepobranego z bazy. Dzięki temu N+1 i błędy projekcji są wykrywane przed releasem; zapytania nadal ładują relacje jawnie przez `with(...)`. `Model::automaticallyEagerLoadRelationships()` pozostaje nieaktywne globalnie: może ograniczyć N+1, lecz niejawnie zwiększa ilość danych i pamięci, dlatego wymaga osobnej decyzji dla konkretnego obszaru.

`DB::prohibitDestructiveCommands(true)` działa wyłącznie na produkcji i blokuje przypadkowe polecenia Artisan niszczące dane. Laravel standardowo nie flashuje `current_password`, `password` ani `password_confirmation` po błędzie walidacji; nowe pola sekretne trzeba jawnie dopisać do `Exceptions::dontFlash()`. `#[SensitiveParameter]` stosujemy w własnych metodach przyjmujących hasła, tokeny lub klucze, ale nie zastępuje to redakcji logów.

## Web, pliki i sekrety

CSRF na wszystkich stanowych operacjach web, także uploadach; brak mutacji przez GET. Webhook może mieć wyłączenie CSRF wyłącznie na konkretnej trasie i z własną weryfikacją podpisu. Rich text P0 korzysta z zamkniętego schema Tiptap; backend waliduje strukturę i sanitizuje HTML przez zatwierdzony sanitizer z allowlistą elementów, atrybutów i protokołów URL. Zakaz dowolnego HTML/JS z CMS. SQL parametryzowany; nazwy sortowania i kolumn z allowlisty. Masowe przypisanie wyłącznie z pól dopuszczonych, nigdy `request()->all()` dla uprzywilejowanych modeli.

CSP: zacząć od pomiaru Report-Only na stagingu, przejść do enforce przed produkcją. Własne originy, nonce/hash dla wymaganych skryptów, `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`, restrykcyjne form-action i connect-src. Nie dodawać globalnego unsafe-inline/unsafe-eval, żeby uciszyć raport. Nagłówki: nosniff, Referrer-Policy, Permissions-Policy dopasowane do funkcji. HSTS dopiero po gotowym TLS; includeSubDomains/preload tylko przy kontroli wszystkich subdomen. Zaufane proxy/hosty jawne, aby nie podrobić adresu resetu lub rate limitu.

Wdrożone: middleware `SetContentSecurityPolicy` wysyła politykę z `config/csp.php` jako Report-Only (nonce per request przez `Vite::useCspNonce()`, bez `unsafe-inline`/`unsafe-eval`); origin skonfigurowanego Plausible (`services.plausible.script_url`, tylko https) trafia automatycznie do `script-src` i `connect-src`; przejście na enforce to `CSP_REPORT_ONLY=false` po czystym raporcie na stagingu.

P0 obejmuje wyłącznie upload do adminowego DAM. Każdy plik ma limit 50 MB, uprawnienie do uploadu i pobrania, limit requestu zgodny w proxy/PHP/aplikacji, losową nazwę oraz kontrolę MIME po zawartości, rozszerzeniu i — gdy dotyczy — dekoderze. Plik jest prywatny: kwarantanna → skan antymalware z aktualnymi sygnaturami → status clean albo rejected. Awaria lub brak skanera pozostawia plik niedostępny. Obrazy dostają asynchroniczne warianty po usunięciu EXIF; PDF/Office/archiwa, SVG i inne ryzykowne formaty nie są automatycznie previewowane ani konwertowane bez osobnej, izolowanej ścieżki i limitów CPU/RAM/czasu. Pliki wykonywalne i HTML nie stają się publiczne. Uploady zwykłych użytkowników są poza P0. [OWASP File Upload](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html).

Pobrania prywatne przez policy i krótko ważny signed URL; publiczne media z osobnego origin bez cookies sesji, poprawny Content-Type, dokumenty jako attachment. Usunięcie rekordów sprząta oryginały i warianty asynchronicznie; retencja kwarantanny np. 24 h i alert. Limity przestrzeni per klient.

`.env` nie trafia do Git, obrazu, build cache ani agenta. `.env.example` zawiera jedynie nazwy i fikcyjne wartości. Sekrety w zarządzanym magazynie hostingu, oddzielne dla środowisk. Runtime DB bez DDL; migrator osobną tożsamością. Klucze do backupu niezależne od APP_KEY. Rotacja APP_KEY ma plan: zabezpieczenie poprzednich kluczy, obsługa starego szyfrogramu, re-encryption, test odczytu i unieważnienie sesji według potrzeby; nie wykonywać `key:generate` podczas zwykłego deployu. Rotacja po wycieku obejmuje wszystkie kopie i systemy zależne.

## PII, RODO i audit

Projekt techniczny wspiera minimalizację, eksport i usuwanie, ale cel i podstawę przetwarzania ustala administrator danych. Przed klientem: rejestr kategorii danych, procesorzy i umowy, regiony, retencja, obsługa żądań i incydentów. [Tekst rozporządzenia](https://eur-lex.europa.eu/eli/reg/2016/679/oj).

Propozycje retencji do zatwierdzenia, nie wymogi prawne: zgłoszenia kontaktowe 90 dni po zamknięciu, logi techniczne 14 dni, audit admina 180 dni, backupy 30 dni. Ograniczyć adresy IP i treść pól w logach. Eksport po potwierdzeniu tożsamości, przez prywatny plik o krótkim TTL; usunięcie uwzględnia relacje, media, indeksy, cache i procesory. Legal hold obsługiwany jawnie. Backupy wygasają wg retencji; po restore należy ponownie zastosować rejestr żądań usunięcia, aby nie przywrócić usuniętych danych do działania.

Audit P0: logowanie/odmowy, zmiana auth/MFA, nadanie/odebranie dostępu, publikacja/usunięcie strony, operacje administracyjne. Lista dopuszczonych pól before/after; nigdy hasła, tokeny, pełne formularze kontaktowe. Zapis krytycznej mutacji i audytu w jednej transakcji; audyty nieudanych prób osobno. Aplikacja nie oferuje edycji audytu. Activitylog sam nie gwarantuje niezmienności wobec administratora DB — jeśli klient wymaga odporności na manipulację, P1 obejmuje kopię append-only poza aplikacją i ograniczenia tożsamości DB.

## GitHub Organization, Actions i GHCR

Organizacja: MFA, minimalne role, przegląd członków i integracji, dwóch nazwanych opiekunów odzyskiwania dostępu. Chroniony główny branch: PR, required checks, review człowieka, ponowne review po istotnej zmianie, brak force push/deletion; ochrona workflow i CODEOWNERS przez uprawnienia i review. Agent bez bypass i admina. Deploy keys tylko jeśli niezbędne, per repo i read-only; nie są tokenem do pobierania GHCR.

CI dla PR bez sekretów produkcji i write tokena; brak uruchamiania niezaufanego head PR w uprzywilejowanym `pull_request_target`. Actions przypięte do pełnych SHA; input PR nigdy wstawiany jako kod shell. P0: archiwum kodu/vendor/bundle z manifestem, skanem i sumą SHA-256; publikacja tylko po zaufanym merge, hosting pobiera read-only. Usługi natywne z minimalnymi uprawnieniami; GHCR i obrazy nie należą do P0. OIDC tam, gdzie dostawca wspiera, z ograniczeniem repo/ref/environment; w przeciwnym razie osobny ograniczony i rotowany credential. [GitHub secure use](https://docs.github.com/en/actions/reference/security/secure-use).

Production environment musi wymagać człowieka, chronionego ref i ujawniać credentials dopiero po approval. **Sprawdzić plan GitHub:** required reviewers nie są dostępni dla każdego prywatnego repo. Jeśli plan nie wspiera tej kontroli, produkcja pozostaje manualnym wdrożeniem człowieka przez osobną tożsamość hostingu albo niezależną bramką dostawcy. `workflow_dispatch` sam nie jest approval. [Ograniczenia environments](https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/manage-environments).

### ADR-028: własna lista newslettera, zgoda przez potwierdzenie, MailerLite jako kopia

Status: decyzja właściciela 2026-12-08 (faza 1.5 w [20 — moduły startera](20-starter-modules-and-blog-migration.md), [projekt](../superpowers/specs/2026-12-08-newsletter-module-design.md)); zgoda obejmuje schemat (`newsletter_subscribers`, `newsletter_settings`, `article_translations.newsletter_sent_at`) i uprawnienia `newsletter.view_any|delete|export|update|send` tylko dla administratora.

Decyzja: moduł domyślnie wyłączony (`MODULE_NEWSLETTER`). Wysyłka tylko po potwierdzeniu (double opt-in); odpowiedź zapisu nie zdradza, czy adres jest na liście. Linki z maili są podpisane, a samo otwarcie niczego nie zmienia (skanery poczty). Wyjątek od CSRF obejmuje wyłącznie podpisane wypisanie (one-click z klienta poczty) i webhook MailerLite weryfikowany HMAC-SHA256 surowego body. Klucz API i sekret webhooka są szyfrowane i nie wracają do przeglądarki; audyt nie zawiera adresów subskrybentów. Bez adresów IP i śledzenia otwarć.

Alternatywy: MailerLite jako źródło prawdy (brak listy, importu i panelu).

Konsekwencje: administrator danych ustala treść zgody, politykę prywatności i retencję. Po usunięciu subskrybenta w panelu adres jest w MailerLite oznaczany jako wypisany, nie kasowany. Dowód: `tests/Feature/Newsletter/`, `tests/Feature/Admin/NewsletterTest.php`.

## Ryzyka

Pozostają phishing TOTP, nadużycie konta admina, podatności nieznane skanerom i ryzyko dostawcy. Automatyczne testy nie oceniają podstaw prawnych, sensu uprawnień ani całego threat modelu. Zmiany migracji, płatności, ról, sekretów i policies bezpieczeństwa wymagają wyraźnej, zapisanej akceptacji zakresu przez człowieka przed zmianą.

## Checklista

Automatycznie w CI:

- [ ] Testy auth/MFA/IDOR/CSRF/walidacji i sanitizacji wejścia.
- [ ] Skan sekretów, zależności PHP/JS i finalnego obrazu; brak niezaakceptowanych high/critical.
- [ ] Testy braku prywatnych pól w props, logach, cache i błędach.
- [ ] Testy uploadów/webhooków jeśli funkcja jest aktywna.

Ręcznie przed produkcją:

- [ ] Review threat modelu, ról, odzyskiwania MFA i konfiguracji hostingu.
- [ ] Sprawdzenie faktycznej ochrony branch/environment i odmowy uprawnień agenta.
- [ ] Test restore, próbki logów, e-mail resetu, cookies i nagłówki.
- [ ] Retencja, procesorzy, zgody analityki i procedura żądań użytkowników zaakceptowane.
- [ ] Odbiór bezpieczeństwa przez wskazanego człowieka zapisany przy release.

## Otwarte pytania

Jaki model danych klienta i ich wrażliwość? Kto zatwierdza role i odzyskuje MFA? Czy potrzebne są passkeys/SSO? Jaka retencja i region procesorów? Jaki plan GitHub i kto ma uprawnienia do produkcji? Szczegółowe wartości limitów wymagają pomiaru na docelowym ruchu.

## SMS (SMSAPI)

Status: decyzja właściciela 2026-12-16; zgoda obejmuje tabelę `sms_settings` i szyfrowany token SMSAPI ustawiany w panelu.

Decyzja: token i nazwa nadawcy są zapisywane w *Status techniczny → SMS* (zapis, usunięcie i wysyłka testowa wymagają ponownego podania hasła). Token jest szyfrowany `APP_KEY`, nie wraca do przeglądarki, nie trafia do cache ani audytu (`sms_settings.updated` zapisuje nazwę nadawcy i sam fakt zmiany tokenu). Wysyłka idzie przez `SmsSender` wbudowanym klientem HTTP, bez nowej zależności i bez ponowień. Poza produkcją sterownik `mail` kieruje SMS na `<numer>@sms.test` (Mailpit); prawdziwe wiadomości wymagają `SMS_DRIVER=smsapi` albo `APP_ENV=production`.

Zakres: poza wiadomością testową (limit 5 na minutę) nic nie wysyła SMS-ów. Wysyłka wyzwalana przez odwiedzającego (np. potwierdzenie formularza) wymaga osobnej decyzji: kolejka, limit na numer i dzienny, ochrona przed nadużyciem i treść bez tekstu od użytkownika. Marketing SMS wymaga uprzedniej zgody odbiorcy.
