# Edge cache publicznego HTML (Cloudflare)

Data: 2026-12-10. Status: **zakres i wariant CSP A zaakceptowane 2026-12-10** (rozmowa z właścicielem);
szczegóły tego dokumentu do review w PR. Zmiana HIGH-RISK: dotyka CSP, sesji i CSRF.

Baza: `develop` po PR #207.

## Cel

Pierwsze wejście gościa i wizyty crawlerów na publicznych stronach (home, strony CMS, artykuły,
usługi, projekty) dostają HTML z krawędzi Cloudflare (plan Free), bez PHP, SSR i bazy. Zalogowani,
panel, formularze i podglądy działają jak dziś.

Poza zakresem (v1): cache odpowiedzi Inertia XHR (nawigacja po pierwszym wejściu idzie do originu),
cache per odwiedzający, Workers, płatne funkcje Cloudflare, cache po stronie Laravel, ETagi.

Antycel: jakakolwiek odpowiedź zależna od sesji, konta, draftu albo ciasteczka trafia do
współdzielonego cache (`.claude/rules/architecture.md`: „Nie włączaj współdzielonego response cache
dla danych sesyjnych i draftów”). Każda wątpliwość kończy się odpowiedzią niecache'owalną.

## Stan obecny (fakty z kodu)

| Przeszkoda | Gdzie | Skutek dla cache |
| --- | --- | --- |
| Nonce CSP generowany per request | `SetContentSecurityPolicy`, `app.blade.php` (`<script>`, `<style>`, meta) | HTML z cache powtarza ten sam nonce przez cały TTL |
| Motyw z ciasteczka renderowany na serwerze | `HandleAppearance`, klasa `dark` i stała `appearance` w inline skrypcie | jeden wariant HTML dla wszystkich |
| Zgoda cookies w propsach | `CookieConsent::forRequest` (`consent.granted`) | jw. |
| `auth.*`, `sidebarOpen`, flash | `HandleInertiaRequests::share` | dane konta w HTML |
| Sesja `database` i token CSRF w grupie `web` | każda odpowiedź ma `Set-Cookie` | Cloudflare nie cache'uje odpowiedzi z `Set-Cookie`; każdy gość tworzy wiersz sesji |
| Ten sam URL zwraca HTML albo JSON | nagłówek `X-Inertia` | Cloudflare ignoruje `Vary` poza `Accept-Encoding` |
| Komentarze i reakcje w propsach artykułu | `PublicArticleController::show` | liczniki gościa stare do TTL |
| Coming soon (200) i maintenance (503) | `ShowComingSoonPage`, `ShowMaintenancePage` | strona zastępcza nie może trafić do cache |
| Brak zaufanych proxy | `bootstrap/app.php`, `deploy/nginx/starter.conf` | za Cloudflare limity (`throttle:contact` itd.) i audyt widzą IP krawędzi |

Już gotowe: assety Vite i warianty DAM mają `immutable` w Nginx; `appearance` i `cookie_consent` są
nieszyfrowane (czytelne w JS); preferencje dostępności siedzą w `localStorage`; formularze mają
Turnstile i honeypot; sitemap, robots, feed i manifest są bezstanowe.

## Warianty

| Wariant | Plusy | Minusy |
| --- | --- | --- |
| **A. Origin decyduje nagłówkami, Cloudflare tylko wykonuje** (wybrany) | jedna, testowalna w Pest decyzja fail-closed; reguła w Cloudflare jest prosta i wspólna dla wszystkich wdrożeń startera | wymaga uniezależnienia publicznego HTML od odwiedzającego |
| B. Osobna grupa middleware bez sesji dla tras publicznych | wzorzec z kursów | `HandleInertiaRequests` i moduły (komentarze, reakcje) czytają `user()`; dwa zestawy tras, łatwo o rozjazd |
| C. Cache po stronie Laravel (response cache) | bez Cloudflare | nie usuwa sieci ani PHP z TTFB; sprzeczne z regułą architektury |

CSP na stronach cache'owanych:

| Wariant | Plusy | Minusy |
| --- | --- | --- |
| **A. Hashe `sha256` zamiast nonce** (wybrany przez właściciela) | polityka zostaje ścisła, HTML jest statyczny | inline skrypt i styl muszą być stałe; hash liczony przy buildzie lub w teście |
| B. Zamrożony nonce | zero pracy | nonce widoczny w publicznym cache nie chroni przed wstrzyknięciem |

## Projekt

### 1. Decyzja o cache'owalności (`EdgeCacheable`, początek grupy `web`)

Żądanie kwalifikuje się tylko, gdy wszystkie warunki są spełnione:

- `edge-cache.enabled` jest włączone (domyślnie wyłączone) i tryb demo jest wyłączony;
- metoda GET lub HEAD, brak nagłówków `X-Inertia` i `Authorization`;
- nazwa trasy (po zdjęciu prefiksu `localized.`) jest na allowliście w `config/edge-cache.php`:
  `home`, `pages.show`, `articles.index`, `articles.show`, `services.*`, `projects.*`;
- żądanie nie niesie ciasteczka sesji (`session.cookie`) ani `remember_web_*`;
- coming soon i maintenance są wyłączone.

Dla takiego żądania middleware przełącza sesję na sterownik `array` (zero zapisu do bazy), a po
odpowiedzi sprawdza jeszcze raz: status 200, brak zalogowanego użytkownika, brak flash. Wtedy usuwa
wszystkie `Set-Cookie` i ustawia:

```
Cache-Control: public, max-age=0, must-revalidate
Cloudflare-CDN-Cache-Control: max-age=600
Cache-Tag: html
```

Każda inna odpowiedź zostaje bez zmian (`no-cache, private` z Laravel). TTL z konfiguracji,
domyślnie 600 s: tyle najwyżej spóźni się zaplanowana publikacja i licznik reakcji u gościa.

### 2. Publiczny HTML niezależny od odwiedzającego

- Motyw: inline skrypt czyta `appearance` z `document.cookie` zamiast ze stałej z Blade; serwer nie
  dodaje klasy `dark` na trasach z allowlisty.
- Zgoda cookies: `consent.granted` na trasach z allowlisty jest zawsze `null`, baner odczytuje
  ciasteczko po hydracji (bez niezgodności SSR).
- `auth.user` i `can.*` są puste z definicji (brak sesji); zalogowany ma ciasteczko i omija cache.

### 3. CSP (wariant A)

Na odpowiedzi cache'owalnej polityka zawiera `'sha256-…'` stałego inline skryptu i stylu zamiast
nonce; tagi Vite są pokryte przez `'self'`. Hash liczy jedno miejsce w PHP z tego samego źródła, z
którego Blade bierze treść (partial), a test pilnuje zgodności. Odpowiedzi niecache'owane zachowują
nonce bez zmian. Do sprawdzenia w planie: `@fonts`, JSON-LD, skrypt danych strony Inertia v3,
widżet Turnstile i Plausible pod polityką z hashami (CSP jest dziś w trybie Report-Only).

### 4. CSRF dla formularzy na stronie z cache

Strona z cache nie ustawia `XSRF-TOKEN`. Lekka trasa GET w grupie `web` (204, `no-store`) ustawia
ciasteczka; formularze publiczne (kontakt, newsletter) wołają ją przed pierwszym POST, gdy
ciasteczka brak. Ochrona CSRF zostaje włączona, nic nie trafia do `except`.

### 5. Unieważnianie

- Purge po tagu `html` (dostępny na planie Free) w jobie: `ShouldBeUnique`, opóźnienie kilka
  sekund (scala serię zapisów), `tries`/`backoff`/`timeout`, po commicie transakcji.
- Wyzwalacz: każda udana mutacja w panelu (middleware terminujące na trasach `admin.*`), bez listy
  modeli, więc nowe moduły z `app:make-resource` są objęte od razu. Publiczne mutacje zmieniające
  HTML (publikacja komentarza) zgłaszają purge jawnie.
- Komenda `edge-cache:purge` dla importów i dla Deployera: zadanie po przełączeniu wydania, bo
  stary HTML wskazuje na assety poprzedniego builda.
- Bez `CLOUDFLARE_ZONE_ID` i `CLOUDFLARE_API_TOKEN` (uprawnienie Cache Purge) job nic nie robi.

### 6. Cloudflare i Nginx (dokumentacja operatora, dokument 10)

Jedna Cache Rule, „Eligible for cache”, Edge TTL „use cache-control header if present, bypass if not”:

```
http.request.method in {"GET" "HEAD"}
and not any(http.request.headers.names[*] == "x-inertia")
and not http.cookie contains "-session"
and not http.cookie contains "remember_web_"
```

Wyłączone funkcje wstrzykujące inline skrypty (Rocket Loader, Email Obfuscation, automatyczne Web
Analytics): łamią CSP z hashami. Prawdziwe IP klienta: `set_real_ip_from` dla zakresów Cloudflare i
`real_ip_header CF-Connecting-IP` w szablonie vhosta; origin przyjmuje ruch tylko z Cloudflare.

## Etapy (osobne PR do `develop`)

1. Ten dokument.
2. Publiczny HTML niezależny od odwiedzającego, CSP z hashami, trasa CSRF. Bez zmiany cache.
3. `EdgeCacheable`, `config/edge-cache.php`, flaga wyłączona.
4. Purge (job, middleware panelu, komenda, zadanie Deployera) i dokumentacja operatora.

Włączenie flagi na produkcji dopiero po etapach 2–4 i ręcznym smoke (`cf-cache-status: HIT` dla
gościa, `BYPASS`/`DYNAMIC` po zalogowaniu).

## Kryteria akceptacji (testy Pest, etap 3)

- Gość na trasie z allowlisty: nagłówki z punktu 1, zero `Set-Cookie`, zero wierszy w `sessions`.
- Brak nagłówków cache i nietknięte ciasteczka, gdy: flaga wyłączona, jest ciasteczko sesji lub
  `remember_web_*`, żądanie ma `X-Inertia`, trasa spoza allowlisty (panel, logowanie, wyszukiwarka,
  podgląd), status inny niż 200, włączone coming soon, maintenance albo demo.
- Zalogowany nigdy nie dostaje `Cloudflare-CDN-Cache-Control` (test negatywny dla każdej trasy z allowlisty).
- POST formularza kontaktowego po wejściu na stronę z cache przechodzi po pobraniu ciasteczek z trasy CSRF.
- Odpowiedź cache'owalna ma CSP z hashami zgodnymi z treścią inline tagów; pozostałe mają nonce.
- Mutacja w panelu wrzuca na kolejkę dokładnie jeden job purge; nieudana (walidacja, 403) żadnego.

## Ryzyka

- Cache poisoning przez niekluczowane wejście: decyzja nie zależy od nagłówków poza wymienionymi,
  host pilnuje `trustHosts()`; parametry query są częścią klucza Cloudflare.
- Hydracja: baner zgody i motyw odczytywane po stronie klienta wymagają sprawdzenia w przeglądarce
  (FOUC, niezgodność SSR) w obu motywach.
- Wyścig purge z zapisem: job po commicie i z opóźnieniem; TTL jest drugą siatką.

## Ograniczenie weryfikacji

Dokument powstał w sesji bez Dockera i z PHP 8.3 (lockfile wymaga 8.4+), więc żaden test nie został
uruchomiony. Etapy 2–4 wymagają `make check` lokalnie albo CI na PR.
