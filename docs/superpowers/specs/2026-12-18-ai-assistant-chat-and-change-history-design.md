# Projekt: czat asystenta AI z szkicami, cofaniem i czytelną historią zmian

Status: **zatwierdzony przez właściciela 2026-12-18** (z czterema decyzjami poniżej). Nic z tego nie jest zbudowane.
Obszar wysokiego ryzyka (nowe tabele, zapisy treści przez AI, uprawnienia): każda migracja i zasada
poniżej wymaga osobnej, wyraźnej zgody właściciela przed implementacją.

## Po co

Klient małej strony ma sam budować i zmieniać treść, bez wiedzy technicznej i bez strachu, że coś
zepsuje. Dziś AI podpowiada pojedyncze pola (SEO, FAQ, tłumaczenie, tekst alternatywny). Brakuje
miejsca, w którym człowiek pisze polecenie jak w czacie („zrób stronę pracowni ceramicznej z trzema
usługami, menu i FAQ”), a AI tworzy całość jako szkice. Każdą zmianę da się obejrzeć i cofnąć.
Drugi powód: Anthropic i OpenRouter działają i są tanie (ułamki centa na użycie, test 2026-12-18),
więc kosztu nie trzeba się obawiać, ale trzeba wybrać model na podstawie pełnej strony, nie pojedynczego
pola.

Jednocześnie historia zmian w panelu jest mało czytelna: jest tabela audytu, ale trudno porównać, co
się zmieniało w jednym wpisie lub na jednej stronie. Czat bez dobrej historii zwiększałby nieufność, więc
poprawa historii jest częścią projektu.

## Cele

1. Czat w panelu administratora z zapisywaną historią rozmów.
2. AI tworzy i zmienia treści (strony, usługi, artykuły, FAQ, pozycje menu, sekcje strony głównej)
   **wyłącznie jako szkice** (niepublikowane / ukryte).
3. Każda zmiana z czatu trafia do dziennika zmian z danymi „przed” i „po”; cofnięcie pojedynczego kroku i
   całej wiadomości jednym kliknięciem.
4. Historia zmian per rekord (strona, usługa, artykuł, FAQ, pozycja menu): oś czasu z kto/kiedy/co oraz
   porównaniem pól „przed → po”, także dla zmian ręcznych.
5. Protokół porównania modeli na pełnej stronie zrobionej „jak osoba bez doświadczenia”.

## Poza zakresem (v1)

- Publikowanie, usuwanie, zmiana ról/użytkowników, ustawień witryny, kluczy, płatności, newslettera.
- Obrazy (generowanie, wgrywanie, zmiana mediów), wiadomości kontaktowe i dane osobowe w czacie.
- Czatbot dla odwiedzających strony publicznej.
- Praca wielu użytkowników nad jedną rozmową; automatyczne wybieranie modelu.

## Anty-cele (porażka, nawet gdy „działa”)

- AI zmienia lub nadpisuje treść opublikowaną bez wiedzy człowieka.
- Cofnięcie po cichu nadpisuje nowsze ręczne zmiany.
- Audyt zaczyna przechowywać treści stron lub dane osobowe.
- Czat omija uprawnienia panelu (może więcej niż zalogowany użytkownik).

## Ograniczenia

- Standardowy Laravel, monolit, Inertia + React; UI z publicznego API design systemu (ADR-019), bez
  lokalnych obejść; nowy ekran = brief i krytyka zgodnie z `design-craft`.
- Zapisy tylko przez istniejące Actions (`CreatePage`, `UpdatePage`, `CreateMenuItem`, `UpdateHomeSection` itd.)
  z tymi samymi regułami, policy i audytem. Narzędzie agenta nie ma własnej ścieżki do bazy.
- Zamknięta lista narzędzi (allowlist). Treść z bazy i wyniki narzędzi to dane, nie polecenia.
- Ten sam limit tokenów miesięcznych, limit zapytań na minutę i audyt (funkcja, model, tokeny) co dotychczas.
  Do tego twardy limit kroków narzędzi na jedną wiadomość (propozycja: 25).
- Prompty i odpowiedzi nie trafiają do logów aplikacji. Przechowywanie rozmów to osobna decyzja (niżej).
- Nowa tabela audytu nie przechowuje ciał treści (zasada `RecordAuditEvent`).

## Warianty rozważone

**A. Agent z narzędziami + wspólny dziennik zmian (rekomendowany).** Agent (`laravel/ai`, narzędzia, zapamiętywanie
rozmów) wywołuje Actions jako szkice; wrapper zapisuje „przed/po” do dziennika. Zalety: pełna interaktywność
(„zmień ton na luźniejszy”), jeden mechanizm cofania (w v1 tylko dla zmian z czatu; ręczne zmiany obejmuje historia z P1), wykorzystanie
gotowych elementów pakietu. Wady: najwięcej kodu i testów; model może zrobić wiele kroków (stąd limity).

**B. „Plan, potem zastosuj”.** Agent zwraca jeden ustrukturyzowany plan operacji, człowiek go ogląda i zatwierdza,
a system stosuje całość w jednej transakcji. Zalety: prostsze, mniej kroków, tańsze, bezpieczniejsze. Wady: słabo
działa przy iteracjach i poprawkach w rozmowie; człowiek bez doświadczenia musi czytać plan, zamiast widzieć wynik.
Wybrane elementy (podgląd planu przed zapisem szkiców) można dołożyć później do A.

**C. Rozszerzyć `audit_logs` o snapshoty „przed/po”.** Zalety: jedna tabela. Wady: łamie zasadę audytu bez treści i bez
danych osobowych, miesza dane do cofania z danymi do zgodności, trudna retencja. Odrzucone.

Decyzja człowieka: wariant A, zapisy jako szkice (2026-12-18). Audyt zostaje osobno, a czytelność poprawiamy
widokiem nad istniejącymi danymi (patrz niżej).

## Podział na projekty i kolejność

1. **P1. Czytelna historia zmian** (bez AI, bez nowej tabeli; wersje dla wszystkich typów treści w `content_revisions`): oś czasu per rekord (strona, usługa, artykuł,
   FAQ, pozycja menu) na istniejących `audit_logs` i `content_revisions`; porównanie pól „przed → po”; czytelne
   nazwy akcji; filtr po rekordzie, osobie, akcji, dacie; link z wiersza audytu do rekordu; wskaźnik „człowiek/AI”.
   Samodzielna wartość; można zacząć po zatwierdzeniu.
2. **P2. Dziennik zmian i cofanie** (migracja): tabele `change_sets` (wiadomość/akcja, użytkownik, rozmowa,
   czas, `undone_at`) i `change_entries` (typ rekordu, id, operacja create/update, JSON przed/po, `undone_at`).
   Reguły cofania poniżej.
3. **P3. Czat** (migracja tabeli rozmów pakietu `laravel/ai`): ekran „Asystent”, lista rozmów, narzędzia, szkice,
   przyciski cofania, kolejka zadania dla odpowiedzi.
4. **P4. Porównanie modeli** na pełnej stronie (protokół niżej); bez zmian w kodzie.

P1 i P2 są niezależne od siebie; P3 wymaga P2; P4 wymaga P3.

## Reguły cofania (P2)

- Operacja `create` cofana przez przeniesienie do kosza tam, gdzie jest miękkie usuwanie (strony, artykuły), a dla
  usług, FAQ, pozycji menu i sekcji strony głównej przez ukrycie/odpublikowanie (decyzja wykonawcy, bez migracji
  `deleted_at`); AI niczego nie kasuje, więc nic nie ginie trwale.
- Operacja `update` cofana przez przywrócenie wartości „przed”, **tylko jeśli** bieżący stan rekordu nadal równa się
  „po”. Gdy ktoś zmienił rekord później, cofnięcie pokazuje konflikt (co się zmieniło) i wymaga świadomej decyzji;
  nigdy nie nadpisuje po cichu.
- Cofnięcie całej wiadomości idzie w odwrotnej kolejności; zależne kroki (np. pozycja menu wskazująca na stronę)
  cofane razem.
- Samo cofnięcie jest zapisem w dzienniku i w audycie (kto, kiedy, co); cofnięcie można cofnąć.
- Pola z dużą treścią (ciało strony) trzymane w snapshotach dziennika, z retencją (propozycja: 90 dni, potem
  zostają metadane bez treści).

## Narzędzia czatu (P3, v1)

Odczyt: lista i podgląd stron, usług, artykułów, FAQ, menu, sekcji strony głównej (tylko treści publiczne/szkice).
Zapis jako szkic: utwórz/zmień stronę, usługę, artykuł, FAQ (niepublikowane), pozycję menu (ukryta do czasu
publikacji strony), sekcję strony głównej (ukryta). Każde narzędzie sprawdza policy zalogowanego użytkownika.
Czat pokazuje po odpowiedzi listę utworzonych szkiców z linkami do zwykłych formularzy, gdzie człowiek
podgląda i publikuje.

## Czytelna historia zmian (P1) — czego dotyczy

- Dziś: tabela globalna; historia przy rekordzie tylko na części formularzy; ciała stron redagowane.
- Docelowo: zakładka „Historia” na każdym formularzu treści; wpis = kto (osoba / „Asystent AI na polecenie X”),
  kiedy, co zrobił, które pola się zmieniły (stara → nowa wartość tam, gdzie wolno), przy stronach i artykułach
  porównanie wersji z `content_revisions`; w audycie globalnym kolumna „rekord” z linkiem i filtr po rekordzie.

## Protokół porównania modeli (P4)

Trzy polecenia „jak osoba bez doświadczenia”, te same dla każdego modelu, od czystej instalacji:
1. „Zrób stronę dla pracowni ceramiki: o nas, trzy usługi, kontakt, menu i FAQ.”
2. „Dodaj artykuł blogowy o tym, jak wybrać pierwsze warsztaty, i podlinkuj go w menu.”
3. „Zmień ton wszystkich stron na mniej formalny i skróć stronę o nas.”

Ocena: kompletność (strony, usługi, menu, linki działają), poprawność po polsku, znaczniki
`[DO UZUPEŁNIENIA]` zamiast zmyślonych faktów, liczba wiadomości potrzebnych do poprawnego wyniku, tokeny, koszt
(z cennika dostawcy), czas, czy cofnięcie przywraca stan. Modele: Haiku 5.5 i Sonnet 5.5; później 2–3 z OpenRoutera.
Wynik jako tabela w dokumencie planu.

## Decyzje człowieka (zatwierdzone 2026-12-18)

1. Zgoda na migracje: `change_sets`, `change_entries` (P2) i tabela rozmów pakietu `laravel/ai` (P3) — **tak**.
2. Przechowywanie rozmów: rozmowy zawierają polecenia i odpowiedzi (mogą zawierać dane firmy). Propozycja: tylko
   admin widzi swoje rozmowy, retencja 30 dni, ostrzeżenie „nie wpisuj danych osobowych” — **tak**.
3. Retencja snapshotów dziennika zmian: 90 dni, potem metadane bez treści — **tak**.
4. Sekcje strony głównej w v1 jako ukryte szkice — **tak**.

## Zostawione wykonawcy (moje decyzje, do sprawdzenia)

- Odpowiedź czatu jako zadanie w kolejce (Horizon) z odpytywaniem przez interfejs, a nie strumieniowanie, bo
  przeżywa zerwanie połączenia; strumieniowanie można dodać później.
- Nazwy tabel, układ ekranu „Asystent” i etykiety (po briefie designowym).
- Szczegóły limitu kroków (propozycja 25) i zachowanie po jego przekroczeniu.

## Rozstrzygnięcia po przeglądzie wykonawcy (2026-12-18)

Moje decyzje (do sprawdzenia przy czytaniu):

- **Cofanie `create`:** ukrycie/odpublikowanie zamiast kosza dla usług, FAQ, menu i sekcji strony głównej (sprawdzone:
  `SoftDeletes` mają tylko `Page` i `Article`); bez dodatkowej migracji.
- **Brak `CreateService`:** w repo jest tylko `UpdateService`. Dodajemy małą akcję `CreateService` (P3) zamiast
  zapisu bezpośrednio z narzędzia; podobnie ewentualne brakujące akcje (projekty poza v1).
- **Gdzie powstają wpisy dziennika:** w opakowaniu narzędzia czatu (P2/P3), nie w każdej akcji; zmiany ręczne
  nie trafiają do dziennika cofania, tylko do audytu i historii z P1.
- **Wersje językowe:** narzędzie zapisuje jawnie wskazany język (domyślnie język domyślny strony); snapshot obejmuje
  wiersze tłumaczeń i sekcje tego rekordu.
- **Konflikt przy cofaniu:** porównujemy tylko pola zmienione przez dany krok (bez `updated_at` i pozycji). Przy
  konflikcie pokazujemy różnice i dajemy wybór „cofnij mimo to” (osobne potwierdzenie przy każdym wpisie) albo
  „pomiń”; cofnięcie całej wiadomości cofa to, co się da, i wylicza pominięte.
- **Kolejka a użytkownik:** zadanie dostaje `user_id` i przy każdym wywołaniu narzędzia ponownie autoryzuje
  aktualnego użytkownika (zmiana roli/dezaktywacja przerywa); jedna działająca wiadomość na rozmowę; każde wywołanie
  narzędzia ma klucz idempotencji, żeby ponowienie zadania nie dublowało szkiców. Horizon i Redis są już wymagane
  przez starter (`QUEUE_CONNECTION=redis`, kontrola `make doctor`); bez kolejki czat jest wyłączony.
- **Czat a istniejące funkcje:** żyje obok pojedynczych sugestii, nie zastępuje ich. Model w v1 jest globalny
  (`ai_settings`); przełączanie na czas P4 odbywa się zwykłym ustawieniem w panelu (z potwierdzeniem hasła).
- **Pozycje menu:** tworzone jako ukryte; czat w podsumowaniu wymienia, co człowiek ma opublikować (strona i jej
  pozycja menu). Powiązanie „publikacja strony odsłania pozycję menu” NIE jest częścią v1.

Do rozstrzygnięcia przez człowieka (jedno pytanie na raz w rozmowie):

1. ~~Zmiany w już opublikowanych rekordach~~ — **rozstrzygnięte 2026-12-18: model Shopify** (niżej).
2. ~~Zakres P1~~ — **rozstrzygnięte 2026-12-18: pełne porównanie dla wszystkich typów treści** (niżej).

## Model Shopify: zestaw zmian (decyzja człowieka 2026-12-18)

Wzorzec: Shopify Sidekick przygotowuje szkic zmian, sklep na żywo się nie zmienia, właściciel publikuje
lub odrzuca cały zestaw. U nas:

- Jedna wiadomość czatu = jeden **zestaw zmian** (`change_set`). Nowe rekordy powstają jako szkice/ukryte.
- **Zmiana opublikowanego rekordu** nie dotyka wersji na żywo: AI tworzy **kopię roboczą** (dla stron przez
  istniejącą akcję `DuplicatePage`, dla pozostałych typów analogicznie) i zapisuje w zestawie, której wersji
  na żywo dotyczy.
- Po odpowiedzi czat pokazuje **kartę zestawu**: lista zmian z linkami do podglądu i porównaniem „na żywo → kopia”,
  przyciski **„Opublikuj zestaw”** i **„Odrzuć zestaw”**. Klika wyłącznie człowiek; AI nie ma narzędzia publikacji.
- „Opublikuj zestaw”: nowe szkice dostają status opublikowany (pozycje menu odsłaniane razem ze swoją stroną),
  a treść kopii roboczych jest przenoszona do rekordów na żywo (z zachowaniem sluga, adresu i historii wersji),
  po czym kopie trafiają do kosza. Wszystko w jednej transakcji, z wpisem w audycie i w dzienniku zmian.
- „Odrzuć zestaw”: szkice i kopie robocze z zestawu trafiają do kosza/ukrycia; wersje na żywo bez zmian.
- Cofnięcie opublikowanego zestawu przywraca dane „przed” z dziennika (reguły konfliktu jak wyżej).
- Limit: najwyżej 50 zmian w jednym zestawie (jak u Shopify); powyżej tego czat prosi o opublikowanie lub
  odrzucenie bieżącego zestawu przed kolejnymi zmianami.
- Protokół P4, scenariusz 3 („zmień ton wszystkich stron”) działa w tym modelu: powstaje zestaw kopii roboczych.

## Pełne porównanie wersji w P1 (decyzja człowieka 2026-12-18)

- Historia „przed → po” z pełną treścią dla stron, artykułów, usług, FAQ, pozycji menu i sekcji strony głównej.
- Bez nowej tabeli: istniejąca `content_revisions` jest polimorficzna (`subject_type`, `subject_id`, `snapshot` JSON),
  więc wystarczy zapisywać w niej wersje także dla `Service`, `Faq`, `MenuItem` i `HomeSection` (przed każdą zmianą,
  w tej samej transakcji co zapis i audyt), z tym samym limitem liczby zachowanych wersji (`ContentSnapshots::KEEP`).
- Widok: oś czasu z audytu (kto, kiedy, człowiek/AI) połączona z wersjami; porównanie pól obok siebie, a dla długiej
  treści podświetlone różnice; przywrócenie wybranej wersji tam, gdzie już działa (strony, artykuły), a dla nowych
  typów w tym samym mechanizmie.
- Audyt dalej nie przechowuje treści; treść żyje tylko w wersjach.
