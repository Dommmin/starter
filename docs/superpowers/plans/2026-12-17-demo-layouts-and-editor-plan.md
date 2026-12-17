# Samodzielne składanie stron i drugi etap projektu pięciu dem

17.12.2026 · **Pierwsza runda do oceny** · starter `eb08d31d` · `starter-demos` `cd29af1`

Punktem wyjścia są także lokalne, niezatwierdzone zmiany pierwszej rundy redesignu.
Same wskazane rewizje ich nie zawierają. Przed implementacją porównać bieżące różnice
w obu repozytoriach i zachować zrzuty odniesienia. Ten dokument nie zatwierdza rozszerzeń
systemu projektowego, migracji ani publikacji.

**Cel dla klienta.** Redaktor tworzy podstronę, wybiera układ na podstawie miniatury,
wstawia treść i zdjęcia, sprawdza widok telefonu, zapisuje i później zmienia układ
bez utraty danych. Nie potrzebuje do tego seedera ani dostępu do kodu.

**Cel dla dem.** Markę da się rozpoznać po widoku usługi, kontakcie i stopce również
po zasłonięciu nazwy. Każda para dem różni się na co najmniej trzech z pięciu osi
z [dokumentu 22](../../foundation/22-industry-demos.md) — kompozycji, typografii,
fotografii, rytmu i nawigacji. Instalacja 8080 pozostaje kontrolą regresji.

## Stan po pierwszej rundzie wykonawczej

- **S1–S2.** Wdrożono wybór układu otwarcia w edytorze, podglądy 360 i 1024 px,
  walidację, powrót do motywu oraz niezależny wygląd osadzeń bloku. Podgląd używa
  miniatury zdjęcia. Brak zdjęcia wyłącza nakładanie nagłówka na treść.
- **S3–S4.** Wdrożono instrukcje kontaktu, pierwszeństwo końcowego przycisku
  w treści usługi oraz trzy układy stopki. Układ dobiera kompozycja i obecność
  godzin otwarcia. Ręczny wybór stopki w ustawieniach pozostaje do uzgodnienia
  wraz ze sposobem zapisu. Nie dodano migracji.
- **D1–D5.** Zaktualizowano treści PL/EN i podstrony w pięciu lokalnych demach.
  Do dalszej pracy pozostają ustawienia katalogów i nawigacji, wspólne źródło cen,
  odnośniki do poszczególnych usług w cenniku gabinetu, piąta pozycja w cenniku SPA
  i szablony S5. Poniższe listy opisują pełne kryteria odbioru.
- **Weryfikacja lokalna.** 116 adresów w sześciu szerokościach od 320 do 1440 px.
  Odbiór wizualny człowieka i pełny przebieg E2E pozostają otwarte. Lokalne podglądy
  zawierają niezatwierdzone zmiany startera. Przypięta rewizja w starter-demos
  nadal wskazuje wcześniejszy kod.

## Stan wyjściowy i granice

- [11 typów sekcji](../../../app/Enums/HomeSectionType.php) obsługuje już treść, zdjęcia,
  akcje, statystyki, realizacje i usługi. Na stronie głównej dany typ występuje raz na
  język. Podstrony w [trybie sekcji](../../../resources/js/pages/admin/pages/sections/index.tsx)
  pozwalają dodawać i przestawiać sekcje, powtarzać typy oraz używać wspólnych bloków.
  Zachować ograniczenie strony głównej w pierwszym etapie.
- [Mapa kompozycji](../../../resources/js/design-system/compositions.ts) ustala domyślne
  układy. Motywy dem dodatkowo zmieniają strukturę wizualną przez selektory CSS.
  Niebieski Parapet i Cicha Godzina korzystają z tej samej kompozycji `editorial`.
  Sama nazwa kompozycji nie wystarczy do odtworzenia ich układów w panelu.
- W całej piątce widać podobny koniec strony — opis po lewej, formularz po prawej,
  potem dane i lista „Informacje”. W dwóch motywach pod nimi wraca wielka nazwa firmy.
  [PublicChrome](../../../resources/js/design-system/primitives/public-chrome.tsx)
  już przekazuje kontakt i godziny do [stopki](../../../resources/js/design-system/primitives/footer.tsx).
  Ponownie wykorzystać te dane. Zmienić hierarchię i dostępne akcje.
- **Starter** odpowiada za typowane warianty, edytor, walidację, dostępność, SSR i testy.
  **starter-demos** przechowuje wybory domyślne marek, dekoracje, fonty, zdjęcia,
  treść i ścieżki E2E w `demos/<zestaw>/`. Katalogi `starter-<zestaw>` służą do podglądu.
  Nie przenosić do startera nazw marek, zasobów ani warunków zależnych od sluga dema.

## Kolejność prac w starterze

Każdy etap ma osobny wynik do oceny. Najpierw pokazać działający przepływ na dwóch
markach, potem rozszerzać kolejne sekcje. Podział na PR-y jest propozycją.

### S1. Warianty otwarcia strony i zgodność wsteczna

- [ ] Zinwentaryzować reguły zmieniające układ w pięciu arkuszach. Przenieść do
  [Hero](../../../resources/js/design-system/primitives/hero.tsx) wspólne decyzje o pozycji
  tekstu, proporcjach i kadrze. Zostawić w motywach krój, paletę i detale marki.
  Usuwać zależności od kolejności zagnieżdżonych elementów dopiero po porównaniu zrzutów.
- [ ] Pokazać w pierwszej kolejności otwarcie pełnoekranowe i portretowe na przykładach
  pracowni oraz SPA. Następnie układ techniczny z liczbami, zdjęcie po lewej i otwarcie
  typograficzne bez zdjęcia. Wykorzystać obecne `split`, `overlay` i pole `stats`.
- [ ] Uzgodnić zamknięty zbiór wartości i zapis opcjonalnego wyboru przy sekcji.
  Domyślnie obowiązuje motyw. Jawny wybór ma pierwszeństwo, o ile motyw go obsługuje.
  Po zmianie motywu zachować zapisany wybór, pokazać w panelu informację o zastępstwie
  i wyrenderować bezpieczny układ. Brak zdjęcia nie może zostawiać pustej kolumny
  ani jasnego menu na jasnym tle.
- [x] Sprawdzić zapis i odczyt przez Laravel Data, walidację i generowane typy TS.
  Stare treści bez pola wariantu renderują się jak wcześniej. Nieznana wartość przy
  zapisie daje błąd pola. Ustalić osobno wpływ na schemat, jeśli istniejący zapis nie wystarczy.

### S2. Wybór wyglądu w panelu

- [x] Rozszerzyć [wspólny formularz](../../../resources/js/pages/admin/home-sections/section-form.tsx)
  dla strony głównej i podstron o „Domyślny motywu”, miniatury, nazwy, opisy różnic
  i podgląd z treścią redaktora na telefonie oraz desktopie. Umożliwić wybór klawiaturą.
- [ ] Pokazywać tylko opcje obsługiwane przez sekcję i motyw. Proponowana kolejność
  to pozycja i kadr zdjęcia, potem szerokość, odstępy, tło i wyrównanie. Preferować
  gotowe zestawienia. Nie wystawiać dowolnego CSS, kolorów, pikseli ani dowolnego HTML.
- [x] Dla bloku współdzielonego oddzielić wygląd konkretnego osadzenia od treści
  wspólnej. Jeżeli obecny model tego nie umożliwia, na początku zachować domyślny
  wygląd bloku i opisać ograniczenie przed rozszerzeniem zapisu.

**Odbiór S1–S2.** Redaktor odtwarza oba otwarcia bez kodu, zmienia wariant, wraca do
domyślnego i otwiera ponownie zapisany formularz. Zdjęcie, linki, statystyki, druga
wersja językowa oraz inne strony korzystające z tego samego bloku pozostają nienaruszone.

### S3. Katalogi, formularze i cenniki

- [ ] Oddzielić wybór wyglądu sekcji od wyglądu systemowych list i szczegółów usług
  oraz realizacji. Te drugie konfigurować raz dla katalogu. Dodać tłumaczone tytuły,
  wprowadzenia i końcową akcję. Zachować obecne trasy, metadane i powiązania.
- [ ] Wykorzystać istniejące warianty list — karty, indeks numerowany, zdjęcia z opisem,
  okładki i nieregularną galerię. Dla szczegółów zacząć od kolumny oraz podziału
  na opis i parametry. Brak zdjęcia, ceny lub powiązań nie pozostawia pustych pól.
- [ ] Dać redaktorowi możliwość zmiany lub wyłączenia „Co dalej” przy formularzu.
  Rozważyć krótki formularz w jednej kolumnie i wariant z instrukcją obok. Zachować
  powiązanie z formularzem, ostrzeżenia, błędy przy polach i potwierdzenie wysłania.
- [ ] Zachować [pakiety do czterech pozycji](../../../app/Data/Home/PricingContentData.php).
  Dla usług zaprojektować listę cen z czasem, jednostką, ceną „od”, uwagą i linkiem.
  Uzgodnić jedno edytowalne źródło danych dla listy i szczegółów. Nie odczytywać kwot
  z opisów. Sprawdzić wpływ na istniejące tabele w treści usług i na migracje.

**Odbiór S3.** Pięć zabiegów SPA mieści się w cenniku bez dopisywania peelingu w akapicie.
Zmiana ceny jest widoczna przy usłudze i w cenniku. Gabinet rozróżnia ceny stałe,
minimalne i dodatki. Poprzednie pakiety nadal działają.

### S4. Nagłówek, stopka i zakończenie strony

- [ ] W ustawieniach witryny dodać wybór spośród układów udostępnionych przez motyw.
  Powiązać przezroczysty nagłówek z pierwszą sekcją, także na podstronie bez zdjęcia.
  Ocenić klasyczny, z centralnym logo, z wyróżnioną akcją i z paskiem informacyjnym.
- [x] Zaprojektować trzy wspólne układy stopki — skrócony, kolumnowy oraz kontaktowy
  z godzinami. Duża nazwa i układ nawigacji to opcje kompozycji. Wykorzystać istniejące
  menu stopki, ustawienia firmy, godziny, lokalizację i linki społecznościowe.
- [ ] Na stronie zawierającej formularz nie powtarzać obok niego wezwania do tej samej
  czynności. Na szczegółach kierować do właściwego formularza lub strony. Zachować
  dostęp do prywatności, ustawień cookies, wyglądu i pozostałych aktywnych funkcji.
  Nie wyświetlać pustych grup, nieaktywnych map ani zmyślonych numerów telefonu.

### S5. Kolejne sekcje i szablony

| Kolejność | Propozycja i dwa miejsca użycia | Sposób realizacji do oceny |
| --- | --- | --- |
| 1 | Tekst ze zdjęciem i galeria — Studio, Miejsce | Powtarzalne sekcje na podstronach, podpisy i teksty alternatywne z biblioteki mediów |
| 2 | Wyróżniona usługa lub realizacja — masaż we dwoje, dom pod lasem | Wybór opublikowanego rekordu zamiast kopiowania opisu. Obsłużyć wycofanie publikacji |
| 3 | Proces i liczby — harmonogram budowy, przebieg przeglądu | Najpierw warianty cech i istniejące statystyki. Osobna sekcja liczb dopiero przy potrzebie niezależnego położenia |
| 4 | Zespół, FAQ, opinie i CTA — kancelaria, gabinet | Lista osób lub portrety, FAQ w jednej lub dwóch kolumnach, pojedynczy cytat, pas kontaktowy |
| 5 | Godziny i lokalizacja — gabinet, SPA | Wstawianie danych witryny także w treści strony |
| Później | Logotypy partnerów i porównanie przed/po | Odłożyć do czasu uzyskania konkretnych materiałów i dwóch uzasadnionych zastosowań każdego wariantu |

Po sprawdzeniu sekcji dodać opcjonalny start z szablonu — pusta strona, o firmie,
kontakt, oferta, cennik, zespół, przebieg współpracy, strona usługi i portfolio.
Szablon wstawia edytowalne sekcje do nowej strony. Nie nadpisuje istniejącej treści,
nie publikuje automatycznie i nie zawiera danych branżowego dema.

## Druga runda w starter-demos

Zakres obejmuje PL i EN, wszystkie rekordy katalogów oraz odpowiadające im strony
w menu. Podane ścieżki identyfikują polskie widoki. Prace nad treścią i doborem
zdjęć można zacząć niezależnie od S1–S5. Warianty wdrażać po udostępnieniu ich w starterze.

### D1. Niebieski Parapet · forma

- [ ] **Realizacje i ich szczegóły.** Zostawić album jako główną ścieżkę. Pod zdjęciem
  otwierającym pokazać metraż, miejsce, rok i zakres. W galerii przeplatać całe wnętrza
  z detalami. Zakończyć kolejnym projektem i linkiem do powiązanej usługi.
- [ ] **Usługi, /pl/studio i /pl/kontakt.** Indeks z zakresem przekazywanych materiałów.
  Na stronie studia pokazać proces na przykładzie rzutu lub próbek. Przy kontakcie
  poprosić o lokalizację, metraż i etap prac. Wyraźnie wskazać, że rzut można dosłać.
- [ ] **Nawigacja i stopka.** Transparentne menu nad zdjęciem, zwykłe na pozostałych
  stronach. Stopka jak podpis pod albumem — Kraków, e-mail pracowni, skróty do
  realizacji i studia. Zachować duży logotyp tylko tutaj, sprawdzić łamanie na telefonie.

### D2. Domy Wrzosiec · nordhaus

- [ ] **Usługi i realizacje.** Rozdzielić dziś podobne siatki. Usługi jako zakresy robót
  z warunkami rozpoczęcia. Realizacje jako dziennik z miejscem, metrażem i czasem.
  Na szczegółach opisać zastany stan, wykonane prace i odbiór. Ograniczyć powtórki zdjęć.
- [ ] **/pl/firma i /pl/wycena.** Pokazać odpowiedzialność kierownika i ekipy. Wycena
  zaczyna się od danych działki, projektu i terminu. Ujednolicić nazwy etapów oraz
  informację o odpowiedzi w ciągu trzech dni roboczych.
- [ ] **Nawigacja i stopka.** Wyróżnić „Wycena”. Na dole zwarty pas z obszarem działania,
  kontaktem i odnośnikami do zakresów robót. Na stronie wyceny pominąć ponowny przycisk.

### D3. Miętowa Szóstka · dentalis

- [ ] **Usługi i /pl/cennik.** Przy usługach pokazać czas i koszt przed opisem.
  Na szczegółach oddzielić przebieg od dopłat. Połączyć każdą pozycję z właściwą usługą.
- [ ] **/pl/gabinet i /pl/wizyta.** Zdjęcia miejsca, zadania zespołu i przygotowanie do
  pierwszej wizyty. Na telefonie umieścić wybór wizyty przed dłuższymi objaśnieniami.
  Zachować prośbę o niewpisywanie historii leczenia.
- [ ] **Nawigacja i stopka.** Skróty „Cennik” i „Umów wizytę”. Stopka recepcji z godzinami,
  dniami zamknięcia, kontaktem i dojazdem, jeśli skonfigurowano prawidłowy cel.

### D4. Wierzbiec Olsza · lexora

- [ ] **Usługi i szczegóły.** Uporządkować indeks według rodzaju sprawy. W szczegółach
  wyeksponować zakres pomocy, przygotowanie do rozmowy i rozliczenie. Zastąpić ogólną
  zachętę do wyceny właściwym zaproszeniem do opisania sprawy.
- [ ] **/pl/kancelaria i /pl/kontakt.** Przedstawić osoby i odpowiedzialność w krótkich
  notach. Skrócić wstęp do formularza, pozostawić widoczne zasady pierwszej rozmowy,
  ograniczenia dotyczące nazwisk i dokumentów oraz informację o braku zlecenia przez formularz.
- [ ] **Nawigacja i stopka.** Nagłówek jak na papierze firmowym. W stopce krótki blok
  korespondencyjny, indeks spraw, prywatność i zastrzeżenie o charakterze treści.

### D5. Cicha Godzina · lumiere

- [ ] **Usługi i /pl/cennik.** Karta pięciu zabiegów. Czas, cena i liczba osób w jednym
  wierszu, na telefonie w czytelnej grupie. Szczegóły pokazują przygotowanie, przebieg
  i czas dodatkowy. Sprawdzić zgodność kwoty za dwie osoby na wszystkich ekranach.
- [ ] **/pl/miejsce i /pl/rezerwacja.** Przeprowadzić gościa od wejścia przez szatnię
  do gabinetu. W formularzu odróżnić prośbę o termin od potwierdzonej wizyty. Pokazać
  czas odpowiedzi i zachować ostrzeżenie dotyczące danych zdrowotnych.
- [ ] **Nawigacja i stopka.** Ocenić centralny logotyp z dyskretną rezerwacją.
  Zamiast powtórzonej wielkiej nazwy zamknąć stronę godzinami, adresem i kontaktem
  do recepcji. Zachować spokojny rytm i czytelność w obu motywach.

## Treść i odbiór

- [ ] Dla każdej marki sprawdzić menu, treść, opisy SEO, podpisy, zdjęcia i komunikaty po
  wysłaniu. Usunąć powtarzalne formułki, sztuczne liczniki i widoczne dane typu
  „ul. Przykładowa” lub „00-000”. Pominąć niepotrzebne pola. Zachować bezpieczne adresy
  demonstracyjne i oznaczenie fikcyjności. Nie wymyślać rekomendacji, wyników ani uprawnień.
- [ ] Na stronach prawnych zachować czytelny wspólny układ i oprawę marki. Oddzielić
  demonstracyjną treść od szablonów dla klientów. W widocznych wersjach demo nie zostawiać
  surowych znaczników typu `[[NAZWA FIRMY]]`. Treść prawna wymaga osobnej weryfikacji.
- [ ] Przed zmianami DS przedstawić właścicielowi decyzję, dwa miejsca użycia, zachowanie
  light/dark, RWD i dostępność zgodnie z [ADR-019](../../foundation/05-design-system-and-frontend.md).
  Dla każdej marki wykonać brief i zrzuty według [design-craft](../../../.agents/skills/foundation-ui/references/design-craft.md).
- [ ] Sprawdzić zapis, odczyt, brakujące dane, zmianę motywu, stare rekordy i izolację
  języków. Testy seederów izolują oba dyski mediów. Przy odświeżaniu podglądów nie
  resetować baz ani nie nadpisywać edycji klienta. Nie zakładać, że ponowny seed zmieni wpisy.
- [ ] Uruchomić odpowiednie testy Pest, `make npm ARGS='run types:check'`,
  `make npm ARGS='run check:ui-contract'`, `make check` i `make e2e SET=<zestaw>`
  w złożonej instalacji. Sprawdzić SSR, działanie linków, mediów, menu, formularzy
  i błędów walidacji. Po E2E przywrócić lokalny podgląd i sprawdzić `scripts/local.sh status`.
- [ ] Porównać pełne strony i osobne kadry stopek przy 1440 i 375 px w obu trybach,
  sprawdzić też 320, 360, 768 i 1024 px. Objąć wszystkie ścieżki PL/EN z katalogów
  i menu. Poprzednie 116 adresów stanowi punkt odniesienia, nie limit. Sprawdzić
  klawiaturę, focus, kontrast, powiększenie, ograniczenie ruchu oraz brak kolizji
  z pływającym przyciskiem dostępności.
- [ ] Ocenić osobno hierarchię, rytm, typografię, treść, interakcje, spójność marki,
  telefon i dostępność w skali 1–5. Wynik poniżej 4 wymaga poprawki lub opisanej
  przeszkody po dwóch rundach. Do decyzji człowieka pokazać zestawienie przed i po,
  demonstrację ręcznego utworzenia strony oraz listę nierozwiązanych ograniczeń.

**Rekomendowany pierwszy odbiór:** S1–S2 na pracowni i SPA oraz projekty ich dwóch
stopek. Obie marki korzystają z tej samej kompozycji, więc najszybciej pokażą,
czy redaktor faktycznie może uzyskać dwa różne efekty z dostępnych narzędzi.

## Stan 2026-12-17

Zrobione (bez commitów): układ `list` sekcji Cennik z linkami do usług, dane kontaktowe i własne
kroki przy formularzu, nowe strony główne gabinetu, SPA i kancelarii, poprawki układu pięciu dem.
Sprawdzone zrzutami strony główne, cennik i strony z formularzem: PL przy 320, 375, 768, 1024
i 1440 px, EN przy 375 i 1440 px, ciemny motyw przy 1440 px. Nowe sekcje tych stron są
zapisane w bazach podglądów 8101–8105.

Podstrony z D1–D5 (listy i szczegóły usług, realizacje, strony o firmie) poprawione i sprawdzone
zrzutami: PL przy 320, 375, 768, 1024 i 1440 px, EN przy 375 i 1440 px, ciemny motyw przy
1440 px. Nowe opisy usług i realizacji są w seederach i w bazach podglądów.

Otwarte: E2E, jedno źródło ceny
(dziś cena jest w sekcji Cennik, w opisie i w treści usługi), ogólny wstęp na listach usług
i realizacji (brak pola w panelu) oraz nowy `STARTER_REF` w starter-demos po
scaleniu zmian startera.
