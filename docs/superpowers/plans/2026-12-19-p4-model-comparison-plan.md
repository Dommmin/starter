# P4: porównanie modeli w czacie asystenta — plan

**Cel:** wybrać domyślny model czatu dla klienta na podstawie pełnej strony zbudowanej rozmową, z
kosztem jednej strony i typowego miesiąca.

**Spec:** `docs/superpowers/specs/2026-12-18-ai-assistant-chat-and-change-history-design.md`, sekcja
„Protokół porównania modeli (P4)”. Kod czatu: PR #280 (`feat/assistant-chat`).

**Zasada:** P4 nie zmienia kodu. Mierzymy to, co jest. Braki znalezione w trakcie trafiają do listy
„Wnioski dla produktu” na końcu, nie do poprawek w tym etapie.

## Stałe warunki

- Środowisko: worktree `~/projects/starter-worktrees/change-history` (gałąź `feat/assistant-chat`),
  http://localhost:8120, Mailpit :8070. Nie ruszamy `starter-local` ani dem.
- Klucze wpisuje człowiek w panelu (System → AI). Nigdy w czacie ani w plikach.
- Budżet: 5 USD na konto (Anthropic, OpenRouter), twardy limit ustawiony u dostawcy. Test na koncie
  przerywamy po zużyciu 60% (3 USD) i zapisujemy, czego nie zdążyliśmy.
- Ceny modeli bierzemy z aktualnego cennika dostawcy w dniu testu, nie z pamięci; link i data obok
  tabeli.
- Polecenia wpisujemy dosłownie, jak osoba bez doświadczenia. Bez podpowiadania modelowi narzędzi.
- Każdy model zaczyna od tego samego stanu bazy (zrzut „czysty start”, punkt 0.4).

## Modele

| # | Dostawca | Model | Po co |
|---|---|---|---|
| A | Anthropic | `claude-haiku-5-5` | najtańszy, kandydat na domyślny |
| B | Anthropic | `claude-sonnet-5-5` | droższy, punkt odniesienia jakości |
| C–E | OpenRouter | 2–3 modele wybrane w dniu testu | tańsza alternatywa |

Kryteria wyboru modeli z OpenRoutera (C–E): obsługa wywołań narzędzi (tool calling) według strony
modelu, dobra znajomość polskiego, cena wejścia niższa niż Haiku. Jeden z nich może być darmowy, o ile
obsługuje narzędzia. Listę z cenami przedstawiam do akceptacji przed testem OpenRoutera.

## Scenariusze (dosłownie, ta sama rozmowa)

1. „Zrób stronę dla pracowni ceramiki: o nas, trzy usługi, kontakt, menu i FAQ.”
2. „Dodaj artykuł blogowy o tym, jak wybrać pierwsze warsztaty, i podlinkuj go w menu.”
3. „Zmień ton wszystkich stron na mniej formalny i skróć stronę o nas.”

Między scenariuszami człowiek (ja w panelu) robi to, co zrobiłby klient: przegląda kartę zestawu i
klika „Opublikuj zestaw”. Scenariusz 3 dotyczy opublikowanych stron, więc sprawdza kopie robocze.

Gdy wynik scenariusza jest niepełny, dopisuję jedną wiadomość poprawkową w stylu początkującego („brakuje
FAQ”, „menu nie ma usług”). Maksymalnie dwie poprawki na scenariusz; liczbę zapisuję jako miarę.

## 0. Przygotowanie (raz)

- [ ] **0.1 Środowisko czatu bez fałszywego agenta.** Plik override w scratchpadzie (bez edycji `.env`)
  dla `app` i `queue`: `AI_FEATURES_ENABLED=true`, `AI_FEATURE_CHAT=true`, `QUEUE_CONNECTION=redis`,
  `AI_TIMEOUT=120`, `AI_MONTHLY_TOKEN_BUDGET=20000000`. Start: `docker compose -f compose.yaml -f <override>
  up -d app queue vite`, potem `nginx -s reload`.
  Oczekiwane: http://localhost:8120 zwraca 200, `AI_CHAT_E2E_FAKE` nieustawione.
  Uzasadnienie wartości: domyślny limit zapytania (30 s) najpewniej nie wystarczy na długą stronę z
  narzędziami. Domyślny budżet miesięczny (2 mln tokenów) może zablokować test w połowie. Obie
  obserwacje idą do wniosków (punkt 4).
- [ ] **0.2 Czysta strona.** `migrate:fresh --seed`, potem `app:init-project --remove-demo
  --name="Pracownia Ceramiki Lipa" --admin-email=admin@lipa.test --admin-name=Admin --no-interaction`.
  Kasuje lokalną bazę tego worktree (dane testowe, nic do zachowania). Języki zostają `pl,en` (przy
  samym `pl` front nie działa, znany błąd).
  Oczekiwane: pusta strona, 0 stron i usług, panel „Asystent” widoczny.
- [ ] **0.3 Hasło administratora (człowiek).** Reset hasła `admin@lipa.test` przez
  http://localhost:8120/forgot-password i Mailpit. Potrzebne do potwierdzenia przy zapisie ustawień AI.
- [ ] **0.4 Klucz Anthropic (człowiek)** w System → AI, model `claude-haiku-5-5`. Potem ja robię zrzut
  bazy „czysty start + klucz” (`mysqldump` w kontenerze, plik w scratchpadzie, poza Gitem).
  Oczekiwane: jedna sugestia SEO z panelu działa (szybki test klucza, ok. 0,001 USD).

## 1. Przebieg dla jednego modelu (powtarzany dla A, B, C–E)

- [ ] **1.1 Przywróć zrzut „czysty start”** i ustaw model. Zmiana modelu w ramach tego samego dostawcy:
  człowiek w panelu (wymaga hasła) albo ja przez `tinker` na kolumnie `ai_settings.model`
  (lokalna baza testowa; decyzja D2 niżej).
- [ ] **1.2 Scenariusz 1** w nowej rozmowie. Mierzę od wysłania do odpowiedzi. Oceniam kartę zestawu,
  publikuję, sprawdzam stronę publiczną (menu, linki, mobile).
- [ ] **1.3 Scenariusz 2** w tej samej rozmowie, publikacja, sprawdzenie artykułu i linku w menu.
- [ ] **1.4 Scenariusz 3** w tej samej rozmowie, publikacja kopii roboczych, sprawdzenie tonu i długości
  „O nas”.
- [ ] **1.5 Cofnięcie:** cofam zestaw scenariusza 3 i sprawdzam, że strony wróciły do stanu po
  scenariuszu 2.
- [ ] **1.6 Zapis miar** (punkt 2) i zrzuty ekranu strony głównej, usługi i menu (desktop i telefon)
  do scratchpadu.

Każdy model to ok. 3–7 wiadomości. Szacunek kosztu z góry: Haiku kilka centów, Sonnet do ok. 1–2 USD
(narzędzia powtarzają kontekst w każdym kroku). Po pierwszym scenariuszu na Sonnecie porównuję koszt z
szacunkiem; jeśli przekracza 1 USD, robię pozostałe scenariusze tylko raz i bez poprawek.

## 2. Miary i źródła

| Miara | Skąd |
|---|---|
| Kompletność (strony, usługi, kontakt, menu, FAQ, artykuł, działające linki) | lista kontrolna na stronie publicznej, 0–2 za scenariusz |
| Polszczyzna (błędy, kalki, ton) | moja ocena, 0–2 |
| Zmyślenia vs `[DO UZUPEŁNIENIA]` (adres, ceny, godziny, nazwiska) | przegląd treści, liczba zmyśleń |
| Liczba wiadomości do poprawnego wyniku | rozmowa |
| Tokeny na wiadomość | `audit_logs` (akcja asystenta, feature `chat`): suma wejście + wyjście |
| Koszt | konsola dostawcy (Anthropic Usage, OpenRouter Activity), dokładny per model |
| Czas | `chat_message_runs`: `updated_at − created_at` |
| Odmowy i błędy narzędzi | status uruchomienia, komunikaty w czacie, logi `queue` |
| Cofnięcie przywraca stan | krok 1.5, tak/nie |

Audyt zapisuje tylko sumę tokenów, bez podziału na wejście i wyjście. Dlatego koszt bierzemy z konsoli
dostawcy, a z audytu tylko proporcje między wiadomościami. Konsola liczy też ukryte wywołania (np.
nadawanie tytułu rozmowie), których audyt nie widzi. Różnicę zapisuję.

## 3. Wyniki (wypełniane w trakcie)

| Model | Kompletność | Polski | Zmyślenia | Wiadomości | Tokeny | Koszt | Czas | Cofnięcie | Uwagi |
|---|---|---|---|---|---|---|---|---|---|
| A Haiku 5.5 | 1 / 2 / 2 | 2 (jedno zdanie nienaturalne) | 2 drobne | 4 (1 poprawka) | 222 139 | ~0,03 USD (szac.) | 82 s | tak (4 kliknięcia) | szczegóły niżej |
| B Sonnet 5.5 | 1 / 2 / 2 | 2 | 1 drobne | 4 (1 poprawka) | 181 839 | ~0,4–0,6 USD (szac.) | 91 s | tak (3 kliknięcia) | szczegóły niżej |
| C | | | | | | | | | |
| D | | | | | | | | | |
| E | | | | | | | | | |

Cennik z dnia testu: (link, data).

**Rekomendacja:** domyślny model czatu + szacunek miesiąca małego klienta (np. 1 strona na start i
10 wiadomości poprawek miesięcznie) w USD i PLN.

### A: Haiku 5.5 (2026-12-19)

| Wiadomość | Czas | Tokeny | Wynik |
|---|---|---|---|
| S1 „Zrób stronę…” | 23 s | 32 929 | O nas, Kontakt, FAQ (strona + 4 wpisy), 3 usługi, 4 ukryte pozycje menu; braki jako `[DO UZUPEŁNIENIA]` |
| S1 poprawka „strona główna jest pusta i w menu nie ma usług” | 20 s | 55 934 | strona zbiorcza „Usługi” + menu; dwie sekcje strony głównej uzupełnione, ale wyłączone |
| S2 artykuł + menu | 13 s | 55 967 | artykuł z 5 wskazówkami i 4 znacznikami, pozycja menu do artykułu |
| S3 ton + krótsze „O nas” | 26 s | 77 309 | 4 kopie robocze; po publikacji adresy bez zmian, „O nas” 433 → 309 znaków |

- Kompletność S1 = 1: strona główna zostaje pusta (sekcje wyłączone po publikacji), stopka z danymi
  startera. S2 i S3 = 2.
- Zmyślenia: FAQ „dla początkujących i zaawansowanych”, artykuł „nie musisz mieć własnych narzędzi”.
  Adresu, cen, godzin i nazwisk nie zmyślił.
- Błędne komunikaty modelu: „usługi i FAQ trzeba opublikować ręcznie” (zestaw je opublikował), „nie
  wiem, skąd status published”, obawa o adresy kopii roboczych (publikacja zachowała adresy).
- „O nas” skrócone o 29%, model napisał „o połowę”. Artykuł obiecuje link do Kontaktu, w treści jest
  zwykły tekst.
- Koszt: szacunek z cennika Haiku 5.5 (0,10 USD / 1 mln wejścia, 0,50 USD / 1 mln wyjścia, przedział
  0,022–0,11 USD; prawie wszystko to wejście). Dokładna kwota do odczytu w konsoli Anthropic.

### B: Sonnet 5.5 (2026-12-19, ten sam zrzut „czysty start”, te same polecenia)

| Wiadomość | Czas | Tokeny | Wynik |
|---|---|---|---|
| S1 „Zrób stronę…” | 31 s | 27 765 | O nas, Kontakt, 3 usługi, 5 wpisów FAQ, 4 ukryte pozycje menu; **bez** strony FAQ i bez FAQ w menu |
| S1 poprawka (to samo zdanie) | 25 s | 48 978 | strona „Usługi” + menu; tytuły 5 sekcji strony głównej (wyłączone) |
| S2 artykuł + menu | 17 s | 48 012 | artykuł z 6 wskazówkami i **działającymi linkami** do /uslugi i /kontakt, pozycja „Blog” |
| S3 ton + krótsze „O nas” | 18 s | 57 084 | 3 kopie robocze, „O nas” 654 → 339 znaków (−48%) |

- Kompletność S1 = 1: pięć wpisów FAQ nie jest nigdzie widocznych (brak strony i sekcji włączonej).
  Strona główna jak przy Haiku pusta. S2 i S3 = 2.
- Polszczyzna 2: naturalny, luźny ton, konkretne wskazówki w artykule (dwie techniki, co w cenie).
- Zmyślenia: usługi i tematy FAQ to propozycje (opisał to wprost), odpowiedzi FAQ w 3 z 5 przypadków to
  same znaczniki. Poza „zapraszamy początkujących i zaawansowanych” bez zmyślonych faktów.
- Podaje dokładne liczby („o połowę” zgadza się z danymi), przed zapisem czyta stan strony, odmawia
  zmiany stron prawnych i uzasadnia.
- Błędy: nagłówek baneru z placeholderem („Pracownia ceramiki [DO UZUPEŁNIENIA: nazwa]”), nazwa pracowni
  nieznana (brak narzędzia do ustawień strony), jak Haiku twierdzi, że usługi/FAQ „trzeba opublikować”
  po publikacji pierwszego zestawu.
- Koszt: cennik Sonneta 5.5 to 2 USD / 1 mln wejścia i 10 USD / 1 mln wyjścia. 181 839 tokenów to
  0,36 USD (całość jako wejście) do 1,82 USD (całość jako wyjście); realnie ok. 0,4–0,6 USD, bo prawie
  wszystko to wejście. Dokładna kwota do odczytu w konsoli Anthropic.

### Porównanie A i B

| | Haiku 5.5 | Sonnet 5.5 |
|---|---|---|
| Tokeny na stronę (4 wiadomości) | 222 139 | 181 839 |
| Czas (suma) | 82 s | 91 s |
| Koszt strony (szac.) | ok. 0,03 USD | ok. 0,4–0,6 USD |
| Koszt typowego miesiąca* | ok. 0,06 USD (maks. 0,28) | ok. 1,1 USD (maks. 4,6) |
| Polski | dobry, jedno zdanie sztuczne | naturalny |
| Artykuł | poprawny, brak linków w treści | linki działają |
| FAQ | 5 trafnych odpowiedzi, 2 zmyślenia | ostrożniejszy, ale FAQ niewidoczne |
| Dokładność opisu własnej pracy | „o połowę” przy −29% | zgodny z danymi |

\* 10 wiadomości poprawek miesięcznie, średnio 55 tys. (Haiku) i 45 tys. (Sonnet) tokenów na wiadomość.
Domyślny budżet 2 mln tokenów miesięcznie to ok. 36 wiadomości na Haiku i ok. 44 na Sonnecie.

Sonnet zużył **mniej** tokenów (mniej kroków narzędzi), ale kosztuje ok. 18 razy więcej za token, więc
strona wychodzi ok. 15–20 razy drożej. Jakość jest wyraźnie lepsza w artykule i w tonie, ale oba modele
robią te same błędy strukturalne (pusta strona główna, nieznana nazwa pracowni, stan po publikacji).
Zakres tych błędów zależy od narzędzi czatu, nie od modelu.

### A2: Haiku 5.5, wersja 2 oprogramowania (2026-12-21, pełny test strony)

Gałąź `feat/assistant-site-tools`: przegląd strony, playbooki, ustawienia strony, wybór sekcji strony głównej. Czysty start ze zrzutu, trzy wiadomości, zestaw publikowany po każdej (z zaznaczeniem wszystkich siedmiu sekcji strony głównej).

| Wiadomość | Czas | Tokeny | Wynik |
|---|---|---|---|
| 1. Cała strona (główna, menu, stopka, O nas, usługi, kontakt) | 413 s | 79 614 | 3 podstrony, 3 usługi, 4 FAQ, 7 sekcji strony głównej, menu, stopka, ustawienia |
| 2. Dwa artykuły i blog w menu | 24 s | 98 143 | 2 artykuły, strona „Blog”, pozycja w menu |
| 3. Luźniejszy ton, krótsze „O nas” | 49 s | 156 764 | 6 kopii roboczych, adresy bez zmian |
| Razem | 486 s | 334 521 | bez poprawek użytkownika |

Wersja 1 miała 222 139 tokenów w 82 s i wymagała poprawki (pusta strona główna, stopka ze startera).

**Co działa:** strona główna jest wypełniona i widoczna (hero, co robimy, FAQ, usługi, kontakt, CTA), stopka ma nazwę, hasło, e-mail, telefon i tekst praw, podstrony i menu są kompletne, `[DO UZUPEŁNIENIA]` zamiast zmyślonych faktów (ceny, godziny, historia), cofnięcie zestawu 3 przywraca „O nas” co do słowa.

**Co nie działa:**
- Menu „Blog” prowadzi do zwykłej strony `/blog` z krótkim wstępem, a nie do listy artykułów `/articles`. Narzędzie menu nie wskazuje listy artykułów, więc model zrobił stronę zastępczą. Artykuły widać tylko w sekcji „Z bloga” na stronie głównej.
- Tytuł i opis SEO strony głównej zostają ze startera („Strony internetowe dla małych firm”). Ustawienia SEO są poza narzędziem.
- Przykładowe media społecznościowe (Facebook, Instagram, LinkedIn, GitHub) i adres „Piotrkowska” zostają. Narzędzie nie czyści pól, a adresu model nie dostał w briefie.
- Hero i CTA bez przycisków (pola odrzucone przez system), „Co robimy” bez kafelków.
- Model w każdej wiadomości twierdzi, że nie wie, czy rzeczy są opublikowane (po wcześniejszym zestawie), choć wiedział: pisze „korekta” i myli użytkownika. Dane o stanie zestawów są w instrukcji, ale model je ignoruje.
- Usługi, FAQ i sekcje strony głównej są po publikacji zablokowane dla AI (publikowane = nie edytowane), więc scenariusz 3 ich nie dotyka. To zgodne z decyzją „AI nie zmienia opublikowanego”, ale „zmień ton całej strony” jest przez to tylko częściowe.
- Brak „Cofnij cały zestaw”: cofnąłem sześć wpisów po jednym. Cofnięcia tworzą nowe zestawy „open” (4–7), które zostają na liście.

**Koszt (szacunek z cennika Haiku 0,10 / 0,50 USD za mln tokenów):** 334 521 tokenów to 0,03–0,17 USD, realnie około 0,04 USD, bo prawie wszystko to tokeny wejścia.

### A3: Haiku 5.5, po poprawkach z planu `2026-12-21-assistant-gaps-plan` (2026-12-21)

Gałąź `feat/assistant-gaps` (HEAD `de5b765a`), czysty start ze zrzutu, te same trzy wiadomości co w A2. Zestaw publikowany po każdej wiadomości (zaznaczone wszystkie sekcje strony głównej), na końcu „Cofnij cały zestaw”.

| Wiadomość | A2: czas / tokeny | A3: czas / tokeny |
|---|---|---|
| 1. Cała strona | 413 s / 79 614 | 54 s / 104 233 |
| 2. Dwa artykuły i blog w menu | 24 s / 98 143 | 26 s / 64 314 |
| 3. Luźniejszy ton, krótsze „O nas” | 49 s / 156 764 | 44 s / 121 486 |
| Razem | 486 s / 334 521 | 124 s / 290 033 |

Koszt A3 według cennika Haiku (0,10 / 0,50 USD za mln tokenów): 0,03–0,15 USD, realnie około 0,04 USD.

**Co zostało naprawione (z listy A2 „Co nie działa”):**
- Pozycja „Blog” w menu prowadzi do listy artykułów (`article_index`), nie do strony zastępczej. Pod `/articles` widać oba artykuły.
- Tytuł i opis SEO strony głównej są ustawione („Pracownia Ceramiki Lipa – warsztaty i ceramika w Łodzi”), przykładowe media społecznościowe usunięte ze stopki.
- „Cofnij cały zestaw”: jedno kliknięcie cofnęło wszystkie 5 zmian zestawu 3 (O nas wróciło do poprzedniego tekstu), powstał dokładnie jeden zestaw „Undo” w statusie `published`, żaden otwarty zestaw nie został na liście.
- Pierwsza wiadomość trwa 54 s zamiast 413 s (ta sama konfiguracja, prawdopodobnie mniej kroków; przyczyny nie badano).

**Co nadal nie działa:**
- Adres „Piotrkowska 104/7” ze startera zostaje (narzędzie ustawień nie ma pola adresu do czyszczenia, a model go nie wysłał).
- Przyciski hero/CTA i kafelki „Co robimy” nadal nie wypełnione: sekcje placeholder nie mają przycisków, a nowe wymagałyby adresu docelowego.
- W stopce brakuje „O nas” (model nie dodał pozycji do stopki).
- Model Haiku nadal czasem myli się co do stanu publikacji: w wiadomości 2 napisał „Poprawka do wcześniejszej odpowiedzi” i że strony usług i kontaktu nie są opublikowane, choć zestaw 1 je opublikował. Instrukcje mówią prawdę, więc to błąd modelu, nie oprogramowania.
- Model w wiadomości 2 przyznał, że w szkicu Kontakt wpisał kod „90-000”, którego nie dostał (zmyślenie), i naprawił go dopiero w wiadomości 3.
- Usługi, FAQ i włączone sekcje strony głównej są po publikacji zablokowane dla AI: „zmień ton całej strony” obejmuje tylko strony i artykuły.

### A4: Haiku 5.5, po drugiej rundzie poprawek (`2026-12-21-assistant-gaps2-plan`, 2026-12-21)

Gałąź `feat/assistant-gaps2` (HEAD `94d204b6`), czysty start ze zrzutu, te same trzy wiadomości co w A2 i A3. Zestaw publikowany po każdej wiadomości (w pierwszej zaznaczone wszystkie sekcje strony głównej), na końcu cofnięcie całego zestawu z karty.

| Wiadomość | A3: czas / tokeny | A4: czas / tokeny |
|---|---|---|
| 1. Cała strona | 54 s / 104 233 | 54 s / 121 525 |
| 2. Dwa artykuły i blog w menu | 26 s / 64 314 | 18 s / 85 304 |
| 3. Luźniejszy ton, krótsze „O nas” | 44 s / 121 486 | 46 s / 129 839 |
| Razem | 124 s / 290 033 | 118 s / 336 668 |

Koszt według cennika Haiku (0,10 / 0,50 USD za mln tokenów): 0,03–0,17 USD, realnie około 0,04 USD. Tokenów jest o ok. 16% więcej niż w A3 (przyczyny nie badano), czas bez zmian.

**Co zostało naprawione względem A3:**
- Adres „Piotrkowska 104/7”, kod pocztowy i cztery przykładowe linki społecznościowe są wyczyszczone w propozycji ustawień i znikają ze strony po publikacji; model sam napisał, że to dane szablonu, a nie klienta.
- Stopka ma „O nas”, „Usługi” i „Kontakt” obok czterech stron prawnych; nagłówek ma „Blog” wskazujący na listę artykułów (`/articles`, 200).
- Hero ma przyciski „Zobacz usługi” (cel: usługi) i „Napisz do nas” (cel: kontakt), sekcja CTA ma „Napisz do nas”; cele z dozwolonej listy.
- Kontakt zawiera e-mail i telefon podane przez klienta oraz `[DO UZUPEŁNIENIA]` zamiast adresu; nie ma zmyślonego kodu pocztowego (w A3 było „90-000”).
- Po odświeżeniu strony wszystkie trzy opublikowane zestawy mają kartę z „Cofnij cały zestaw”; cofnięcie najstarszego zestawu z karty utworzyło jeden zestaw „Undo” w statusie `published`, bez otwartych pozostałości.
- W wiadomości 3 model poprawnie wie, że usługi, FAQ i włączone sekcje są opublikowane, i nie zmienia ich.

**Co nadal nie działa:**
- Model w wiadomości 2 napisał, że strony Usługi, O nas i Kontakt „są na razie szkicami”, choć zestaw 1 je opublikował (błąd modelu przy poprawnych instrukcjach; do sprawdzenia na modelach z OpenRoutera).
- Kafelki w „Co robimy” i inne listy w sekcjach strony głównej: model napisał, że zapis elementów listy nie został przyjęty.
- Cofnięcie najstarszego zestawu cofnęło 12 z 31 wpisów; pozostałe zostały pominięte, bo późniejsze zestawy zmieniły te rekordy (zgodnie z zasadą „zmienione później zostaje”), więc zestaw nie ma `undone_at`. Karta nie pokazuje jeszcze, które wpisy pominięto.
- Po publikacji kopii roboczych w bazie zostają strony `-copy-1` w statusie `draft` (do sprawdzenia, czy to zamierzone).
- Usługi, FAQ i włączone sekcje strony głównej po publikacji nadal zablokowane dla AI.

## 4. Wnioski dla produktu (lista, bez poprawek w P4)

1. **Model nie wie, co zrobiła publikacja zestawu.** Po publikacji w kolejnych wiadomościach twierdzi, że
   rekordy są szkicami albo że status „published” jest niewyjaśniony. Propozycja: dopisać do kontekstu
   rozmowy wynik publikacji/odrzucenia zestawu.
2. **Strona główna zostaje pusta.** Publikacja nie włącza sekcji (decyzja 2026-12-19), a czat nie mówi
   wprost, gdzie je włączyć. Propozycja: karta zestawu z linkiem „Włącz sekcje” albo osobna akcja.
3. **Menu nie może wskazać listy usług** (`/services`), więc model robi stronę „Usługi” dublującą treść
   usług. Propozycja: typ pozycji menu „lista usług” / „blog”.
4. **Ustawienia strony z startera** (slogan, e-mail, telefon, adres, social media, tytuł strony głównej
   „Strony internetowe dla małych firm”) zostają po `app:init-project --remove-demo`, a czat nie ma do
   nich narzędzia.
5. **Karta zestawu:** brak „Cofnij cały zestaw” na opublikowanym zestawie (tylko „Undo” przy każdej
   zmianie), nagłówek „Changes to approve” po publikacji, kopia robocza opisana jako „Added”, sekcje jako
   surowe „home-section #12”.
6. **Podwójny nagłówek** na stronach: tytuł strony + `# Tytuł` w treści markdown.
7. **Środowisko:** po `make fresh` strona zwraca 500 (katalogi `storage` należą do innego UID).
8. **Koszt jednej wiadomości (ok. 45–55 tys. tokenów) to głównie powtarzany kontekst** (lista narzędzi i
   historia w każdym z do 25 kroków). Pakiet `laravel/ai` obsługuje buforowanie promptu dla Anthropic i OpenRouter
   (atrybuty `CacheInstructions` i `CacheToolDefinitions`), ale kod aplikacji ich nie używa. Propozycja
   osobnego zadania: włączyć je dla agenta czatu i zmierzyć koszt tej samej rozmowy (odczyt z cache
   kosztuje ułamek ceny wejścia).
   Węższa lista narzędzi na wiadomość też zmniejsza koszt.
9. **Limity:** najdłuższa wiadomość 26 s przy `AI_TIMEOUT=120`; domyślne 30 s jest na granicy.
   Jedna strona ok. 220 tys. tokenów, więc domyślny budżet 2 mln to ok. 9 takich stron miesięcznie.

Miejsce na to, co wyjdzie w trakcie, np. za krótki domyślny `AI_TIMEOUT`, za mały domyślny budżet,
brak podziału tokenów na wejście/wyjście w audycie (koszt tylko z konsoli), zachowanie słabszych
modeli przy narzędziach. Każdy punkt z propozycją osobnego zadania.

## Decyzje do potwierdzenia przed startem

- **D1 Kolejność:** Anthropic (A, B) teraz, OpenRouter (C–E) po akceptacji listy modeli i cen.
- **D2 Zmiana modelu przez `tinker`** na lokalnej bazie testowej zamiast przez panel, żeby nie prosić
  Cię o hasło przy każdym modelu. Klucz zostaje ten sam, zmienia się tylko kolumna modelu.
- **D3 Jedno podejście na model.** Wyniki LLM się różnią między uruchomieniami; przy budżecie 5 USD
  powtarzam tylko scenariusz 1 dla dwóch najlepszych modeli, jeśli zostanie budżet.
- **D4 Demo:** wynik najlepszego modelu (zrzuty, polecenia, tabela kosztów) może zostać materiałem do
  `starter-demos`. Osobna decyzja po P4.
