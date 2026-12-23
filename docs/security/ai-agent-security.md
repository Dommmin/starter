# Bezpieczeństwo agentów AI

**Zasada nadrzędna:** instrukcja tekstowa dla modelu (prompt, `AGENTS.md`, `CLAUDE.md`) nie jest granicą
bezpieczeństwa. Granicą są uprawnienia procesu, brak sekretów w zasięgu, sandbox, kontrola po stronie serwera
i zatwierdzenie przez człowieka.

## Zagrożenia i kontrole

| Zagrożenie | Kontrola obowiązkowa |
| --- | --- |
| Niezaufana treść (strona, issue, mail, formularz kontaktowy, komentarz) zawiera polecenia | traktować jako dane; agent czytający taką treść nie dostaje narzędzi zapisu ani wysyłki bez akceptacji człowieka |
| Zbyt szerokie narzędzia | zamknięta lista narzędzi; domyślnie tylko odczyt; zapis jako propozycja (szkic) |
| Dostęp do danych | minimum pól; bez danych osobowych w promptach, o ile funkcja tego nie wymaga i właściciel się nie zgodził |
| Sekrety | agent nie czyta `.env` ani kluczy; sekrety wstrzykiwane procesom, nie do kontekstu; skan sekretów w CI |
| Zależności, pluginy, MCP, skille | przypięte wersje; nowe tylko po przeglądzie; lista dozwolonych na projekt |
| Zmiana konfiguracji agenta lub CI | zmiany w `.claude/`, `.codex/`, `.github/`, `deploy/` zawsze z przeglądem człowieka |
| Produkcja | agent nie ma poświadczeń produkcji; deploy tylko przez chronione środowisko CI |
| Brak audytu | log: kto, jaki agent i model, jakie narzędzie, wynik, correlation ID; bez treści sekretów |
| Koszty | limit na przebieg i miesiąc, egzekwowany w kodzie; po przekroczeniu stop, nie ostrzeżenie |

## Zasady dla poszczególnych agentów

**Asystent AI startera**: domyślnie wyłączony (`AI_FEATURES_ENABLED=false`); narzędzia działają z
uprawnieniami zalogowanego użytkownika sprawdzanymi w kodzie; wynik to szkic do akceptacji; budżet miesięczny
(`TokenBudget`) i limit na minutę; `AI_ALLOW_PRIVATE_URLS=false` na produkcji; klucz dostawcy szyfrowany,
zmiana wymaga hasła.

**Claude Code**: praca na osobnej gałęzi/kopii; `deny` na `.env` i klucze, hook `guard-bash.py`; bez
`--dangerously-skip-permissions` na hoście deweloperskim; commit/push/merge tylko na polecenie.
Reguły `deny` dopasowują tekst polecenia i da się je obejść: traktować jako barierę przed pomyłką, nie jako sandbox.

**Codex**: te same zasady; tryb sandbox (read-only dla planowania), bez dostępu do sieci tam, gdzie nie jest
potrzebna; `.codex/config.toml` w repo pod przeglądem.

**engineering-orchestrator**: worktree per zadanie, `allowed_paths`, bramki w sandboxie bez sieci i bez
odczytu HOME, twardy limit uruchomień, `high_risk` czeka na właściciela, brak push/merge/deploy. Sam proces
agenta działa poza sandboxem bramek, więc host orchestratora nie powinien mieć poświadczeń produkcji.

**CI/CD**: `permissions: contents: read`; akcje przypięte do SHA; bez `pull_request_target` z kodem z forka;
sekrety produkcji tylko w środowisku `production` z wymaganą akceptacją; agent w CI nie ma sekretów deployu.

## Rozdział środowisk

| | development | staging | production |
| --- | --- | --- | --- |
| Dane | syntetyczne | syntetyczne lub zanonimizowane | prawdziwe |
| Klucze AI | osobny klucz z niskim limitem | osobny klucz | klucz produkcyjny, niedostępny dla agentów |
| Dostęp agenta | zapis w kopii roboczej | odczyt logów, deploy przez CI | brak |
| Poczta | Mailpit / log | skrzynka testowa | SES |

## Po incydencie z agentem

Unieważnij klucze, które były w zasięgu; zabezpiecz logi przebiegu; sprawdź `git log`/diff i konfigurację
agentów; opisz w `docs/security/` przyczynę i nową kontrolę techniczną (nie tylko nową instrukcję).
