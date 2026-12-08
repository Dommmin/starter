# Zaplombowany `.env` produkcji w GitHub Environment (W1)

Status: propozycja do decyzji właściciela, 2026-12-08. Dokument nie jest zgodą na implementację.
Zmienia decyzję właściciela z 2026-11-10 opisaną w [dokumencie 10](../../foundation/10-local-environment-deployment-and-logs.md)
w części „Konfiguracja produkcji w GitHub Environment”.

## Problem

Dziś `shared/.env` powstaje z szablonu `deploy/env/production.env.example` plus nadpisania ze zmiennych
i sekretów GitHub Environment. Renderer (`scripts/deploy/managed-env.php`) zapisuje wyłącznie klucze
obecne w szablonie albo w `deploy/env/optional.keys`, więc każdy nowy klucz przechodzi przez PR, a właściciel
nie widzi całego pliku w jednym miejscu.

Wariant „cały `.env` w variables” odpada: sekrety aplikacji (`APP_KEY`, `DB_PASSWORD`, `HEALTH_TOKEN`,
klucze dostawców AI, `CONTACT_WEBHOOK_SECRET`) byłyby plaintextem, niemaskowanym w logach
([Variables](https://docs.github.com/en/actions/concepts/workflows-and-actions/variables): „variables render
unmasked in your build outputs”), a `.env` z aplikacji to konfiguracja developerska
(`APP_ENV=local`, `APP_DEBUG=true`, `DB_HOST=mysql`).

## Cel

- Jeden artefakt w GitHubie zawiera **cały** produkcyjny `.env`, jest widoczny i edytowalny przez właściciela,
  a sekrety nie występują w postaci jawnej.
- Bez zmian: tryby `off|check|apply`, raport różnic wyłącznie z nazwami kluczy, walidacja round-trip
  przez `phpdotenv`, brak `toJSON(secrets)` w kroku renderowania (zizmor `overprovisioned-secrets`).

## Propozycja

- Zmienna Environment `MANAGED_ENV_SEALED` — base64 zaplombowanego pliku `.env`.
- Sekret Environment `MANAGED_ENV_SEAL_KEY` — 32 losowe bajty w base64, przekazywany **wyłącznie** do kroku
  renderowania jako jedna nazwana zmienna (tak jak po PR #173).
- Szyfrowanie: libsodium `crypto_secretbox` (XSalsa20-Poly1305, 24-bajtowy nonce, 16-bajtowy MAC)
  w PHP 8.5 — bez nowego binarnego narzędzia na runnerze. Potwierdzone w kontenerze aplikacji:
  `sodium: yes`, `secretbox: yes`, PHP 8.5.11.
- Nowy skrypt `scripts/deploy/env-seal.php` z komendami `seal` (jawny plik + klucz → blob) i `open`
  (blob + klucz → jawny plik). Używany lokalnie przez operatora i w kroku deployu.
- Krok deployu: `open` → walidacja → `$RUNNER_TEMP/managed.env` → `DEPLOY_ENV_FILE`.
  `deploy.php` (`deploy:managed_env`) pozostaje bez zmian.

## Walidacja po odszyfrowaniu

- `phpdotenv` parse i round-trip (jak dziś).
- Brak `__PLACEHOLDER__` w wartościach.
- `APP_ENV=production` i `APP_DEBUG=false` — tani strażnik przed wysłaniem konfiguracji dev.
- Allowlista szablon + `optional.keys`: **decyzja właściciela** (patrz „Nierozstrzygnięte”).

## Konsekwencje

- Zmiana konfiguracji produkcji przestaje przechodzić przez PR. Bramką staje się deploy w trybie `check`
  (raport nazw kluczy) oraz zatwierdzenie środowiska GitHub.
- Utrata klucza oznacza utratę konfiguracji: wymagana jawna kopia poza GitHubem i procedura rotacji.
- Blob w zmiennej jest widoczny w UI i niemaskowany w logach, ale bez klucza nieużyteczny.
- Limity zmiennych: 48 KB na zmienną, 100 zmiennych na środowisko, 256 KB łącznie na uruchomienie
  ([Variables reference](https://docs.github.com/en/actions/reference/workflows-and-actions/variables#limits-for-configuration-variables)).
  Szablon ma 2,6 KB, więc zapas jest wielokrotny.
- `production.env.example` zostaje źródłem bootstrapu dla `scripts/server/provision.sh`; zaplombowany plik
  dotyczy wyłącznie trybu managed.

## Warianty szyfrowania

| Wariant | Plusy | Minusy |
| --- | --- | --- |
| libsodium w PHP (rekomendowany) | bez nowego narzędzia, istniejący runtime i testy | własny skrypt do utrzymania |
| `age` pinowany SHA-256 | standard, łatwy audyt | pobieranie binarki w deployu, osobny format klucza |
| `gpg` symetryczny | preinstalowany na runnerze | keyring, wolniejsze, więcej ruchomych części |

## Migracja

1. PR #173 (nazwane sekrety zamiast `toJSON(secrets)`) — warunek wstępny, zmergowany do `develop` 2026-12-08 (`0e5bd2e`).
2. PR W1: `env-seal.php`, krok workflow, testy jednostkowe i `tests/ai/test_configuration.py`, aktualizacja dokumentu 10.
3. Operator: `seal` produkcyjnego `.env`, ustawienie `MANAGED_ENV_SEALED` i `MANAGED_ENV_SEAL_KEY`,
   deploy `check`, potem `apply`.
4. Po stabilizacji: usunięcie ścieżki per-klucz albo pozostawienie jej jako fallback — decyzja właściciela.

## Weryfikacja

- Testy jednostkowe `seal`/`open`: round-trip, zły klucz, naruszony blob, pusty blob, odrzucenie `APP_DEBUG=true`.
- `tests/ai/test_configuration.py`: brak `toJSON(secrets)`, obecność `MANAGED_ENV_SEALED` i `MANAGED_ENV_SEAL_KEY`.
- actionlint i zizmor czyste; `check` na stagingu przed pierwszym `apply`.

## Nierozstrzygnięte

- Czy po odszyfrowaniu zostaje allowlista (szablon + `optional.keys`), czy tylko walidacja strukturalna?
- Czy ścieżka per-klucz znika od razu, czy zostaje fallbackiem na jeden release?
- Gdzie leży jawna kopia i klucz poza GitHubem, kto i kiedy rotuje klucz?
- Czy `MANAGED_ENV_SEALED` ma być zmienną Environment (widoczna w UI, zgodna z celem), czy sekretem?
