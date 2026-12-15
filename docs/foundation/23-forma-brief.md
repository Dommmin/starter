# 23 — Brief FORMY: demo pracowni wnętrz

Stan na 2026-12-15. Status: **zaakceptowany przez właściciela 2026-12-15**. Architektura, kolejność prac i decyzje: [22](22-industry-demos.md). Pełne teksty PL/EN są w [planie PR 5](../superpowers/plans/2026-12-15-forma-pr5-demo-set-plan.md). Marka, osoby i realizacje są fikcyjne.

## Pozycjonowanie

- **Firma:** trzyosobowa pracownia, która projektuje mieszkania, domy i małe lokale oraz pilnuje budowy.
- **Odbiorca strony:** osoba, która kupiła mieszkanie lub dom, ma rzut i boi się remontu bez kontroli.
- **Odbiorca dema:** właściciel pracowni, który ocenia, czy tak może wyglądać jego strona.
- **Jedna główna akcja:** „Umów rozmowę”, czyli formularz kontaktu.
- **Nastrój:** spokojnie, precyzyjnie, materialnie. Światło z północy, tynk, głęboka zieleń lakieru.
- **Unikamy:** luksusowego połysku, kremu z terakotą i szeryfem, haseł typu „tworzymy przestrzenie z duszą”, trzech równych kart.
- **Ton:** konkretny, z lekkim humorem. Zdania o mieszkaniu i budowie, nie o „filozofii”.

Strona nie zawiera opinii klientów, statystyk ani nagród. Wymyślone dowody w materiale sprzedażowym to ryzyko.

## Element zapamiętywany

Pierwszy ekran: zdjęcie na całą szerokość i prawie całą wysokość okna, na nim duży, lekki nagłówek krojem Jost. Cichy podpis marki to podziałka rysunkowa nad stopką. Ruch tylko z istniejących prymitywów, bez efektów tła.

## Struktura

| Strona | Sekcje w kolejności | Rola |
| --- | --- | --- |
| Strona główna | hero ze zdjęciem → realizacje (4, nieregularny układ) → etapy pracy (4) → kontakt | zdjęcie przekonuje, etapy zdejmują obawę |
| Realizacje | duże pierwsze zdjęcie, reszta w dwóch przesuniętych kolumnach | przegląd |
| Szczegół realizacji | okładka → przyklejony tytuł → wstęp → tabela parametrów → zdjęcia i dwa rozdziały → powiązane usługi → kontakt | dowód |
| Usługi | numerowana lista 4 usług, bez zdjęć | oferta w minutę |
| Szczegół usługi | opis → powiązane realizacje → kontakt | przejście do dowodu |
| Studio | hero ze zdjęciem pracowni → zespół (3) → wezwanie do kontaktu | kto przyjdzie do domu |
| Kontakt | formularz z krótką instrukcją | główna akcja |

**Nawigacja:** Realizacje, Usługi, Studio, Kontakt. Na telefonie menu pełnoekranowe. Bez linku logowania.

**Stopka:** te same pozycje, polityka prywatności, adres, e-mail, znak FORMA na całą szerokość i zdanie, że strona jest demonstracyjna.

## Próbka tekstów

| Miejsce | PL | EN |
| --- | --- | --- |
| Nagłówek | Wnętrza, w których wiadomo, gdzie usiąść | Rooms that tell you where to sit |
| Podtytuł | Projektujemy mieszkania, domy i małe lokale. Jeden zespół od pierwszego szkicu do odbioru. | We design apartments, houses and small shops. One team from the first sketch to handover. |
| Akcja główna | Umów rozmowę | Book a call |
| Akcja druga | Zobacz realizacje | See our projects |
| Etapy | Od miarki do odbioru | From tape measure to handover |
| Studio | Trzy osoby, jeden stół | Three people, one table |

## Typografia

| Rola | Krój | Uwagi |
| --- | --- | --- |
| Nagłówki | Jost 300 i 400 | geometryczny, lekki w dużym rozmiarze |
| Tekst, przyciski, menu | Hanken Grotesk 400, 500, 600 | czytelny w małym rozmiarze |

Oba na licencji SIL OFL 1.1, z zestawem `latin-ext` dla polskich znaków. Szeryf zostaje wolny dla LUMIÈRE i LEXORY.

## Paleta

Tokeny semantyczne, wartości w `oklch`. Pełny komplet jest w [planie PR 4](../superpowers/plans/2026-12-15-forma-pr4-theme-plan.md).

| Token | Jasny | Ciemny | Rola |
| --- | --- | --- | --- |
| `--background` | 0.968 0.004 150 | 0.19 0.009 165 | chłodny tynk / noc |
| `--foreground` | 0.23 0.012 165 | 0.93 0.006 150 | atrament / papier |
| `--primary` | 0.37 0.055 163 | 0.82 0.055 155 | zieleń lakieru |
| `--muted-foreground` | 0.46 0.014 165 | 0.73 0.012 160 | podpisy |
| `--accent` | 0.9 0.022 155 | 0.33 0.03 163 | tło wyróżnienia |
| `--surface-emphasis` | 0.27 0.03 165 | 0.28 0.028 165 | ciemny pas |

Według pomocniczego skryptu najniższy kontrast tekstu to 5,5:1, a obramowania pól formularza 3,4:1 (progi: 4,5 i 3). Rozstrzyga `ThemeContrastTest`. Domyślny jest tryb jasny.

## Zachowanie na ekranach

| Szerokość | Oczekiwanie |
| --- | --- |
| 360 | tekst hero czytelny na zdjęciu, nagłówek bez dzielenia słów, realizacje w jednej kolumnie, tabela parametrów bez przewijania w poziomie |
| 768 | realizacje w dwóch kolumnach, nagłówek strony nie zawija się do drugiej linii |
| 1440 | hero na całą szerokość, treść w szerokim kontenerze, tytuł realizacji przyklejony obok zdjęć |

## Design system

Wystarcza publiczne API. Zaakceptowane rozszerzenia z PR 2 i 4:

| Rozszerzenie | Po co | Miejsca użycia |
| --- | --- | --- |
| Nowe `data-slot` w prymitywach | arkusz kompozycji i motywu ma stabilny punkt zaczepienia | Editorial, Industrial, Professional |
| Motyw z własnymi fontami | wygląd dema bez kosztu dla innych stron | FORMA i kolejne dema |
| Motyw `forma` | paleta i kroje | demo FORMA, projekty pracowni i showroomów |

Odłożone, niepotrzebne do startu: powiększanie zdjęć w treści, okładka realizacji bez kadrowania, ukrycie daty „Zaktualizowano” w katalogu, alt zasobu w wielu językach.

## Fotografia

- Światło dzienne, najlepiej z boku. Ślady użycia: krzesło odsunięte od stołu, książka, kubek.
- Aparat na wysokości oczu siedzącej osoby, piony proste, bez rybiego oka.
- Paleta zdjęć: drewno, kamień, biel, zieleń. Bez mocnych żółtych filtrów i bez renderów.
- Bez widocznych logo, znanych dzieł sztuki i rozpoznawalnych mebli projektantów na pierwszym planie. Bez osób w realizacjach.
- Każda realizacja pochodzi z **jednej serii** tego samego wnętrza. To najtrudniejszy warunek. Gdy serii brakuje, lepiej zmienić opis realizacji niż mieszać wnętrza.

### Lista ujęć

Pliki JPEG, nazwa według klucza, np. `forest-cover.jpg`. Minimalne rozmiary: poziom 2400×1600 (3:2), pion 1600×2000 (4:5), kwadrat 1200×1200.

Okładki są kadrowane do 3:2, 4:5 i 16:9, więc najważniejszy element musi leżeć w środku kadru. Zdjęcia `hero` i `studio` potrzebują spokojnego miejsca na tekst.

| Klucz | Seria | Format | Użycie | Alt PL | Alt EN |
| --- | --- | --- | --- | --- | --- |
| `hero` | A | poziom | strona główna, podgląd w social media | Salon z przeszkloną ścianą i widokiem na las | Living room with a glazed wall facing the forest |
| `forest-cover` | A | poziom | okładka: Dom pod lasem | Jadalnia z dębowym stołem przy oknie na ogród | Dining area with an oak table by the garden window |
| `forest-a` | A | pion | treść | Schody z jasnego dębu z metalową balustradą | Pale oak staircase with a metal balustrade |
| `forest-b` | A | pion | treść | Narożnik do czytania z fotelem i lampą | Reading corner with an armchair and a lamp |
| `forest-c` | A | poziom | treść | Kuchnia z ciemnozieloną zabudową i kamiennym blatem | Kitchen with dark green cabinets and a stone worktop |
| `tenement-cover` | B | poziom | okładka: Mieszkanie w kamienicy | Pokój dzienny w kamienicy z wysokimi oknami i sztukaterią | Tenement living room with tall windows and stucco |
| `tenement-a` | B | pion | treść | Przejście między pokojami w amfiladzie | Doorways lined up between the rooms |
| `tenement-b` | B | pion | treść | Odnowiony parkiet i próg z mosiądzu | Restored parquet with a brass threshold |
| `tenement-c` | B | poziom | treść | Sypialnia z zabudową w kolorze ścian | Bedroom with wardrobes in the colour of the walls |
| `mezzanine-cover` | C | poziom | okładka: Kawalerka z antresolą | Kawalerka z antresolą nad częścią kuchenną | Studio flat with a mezzanine above the kitchen |
| `mezzanine-a` | C | pion | treść | Schody na antresolę z szufladami w stopniach | Stairs to the mezzanine with drawers in the steps |
| `mezzanine-b` | C | pion | treść | Składany stół przy oknie | Folding table by the window |
| `mezzanine-c` | C | poziom | treść | Miejsce do spania na antresoli pod oknem dachowym | Sleeping area on the mezzanine under a skylight |
| `ceramics-cover` | D | poziom | okładka: Sklep z ceramiką | Wnętrze sklepu z ceramiką z długim stołem ekspozycyjnym | Ceramics shop interior with a long display table |
| `ceramics-a` | D | pion | treść | Półki z misami w świetle z witryny | Shelves of bowls in the light of the shop window |
| `ceramics-b` | D | pion | treść | Lada z forniru i lampa nad kasą | Veneer counter with a lamp above the till |
| `ceramics-c` | D | poziom | treść | Stanowisko do pakowania na zapleczu sklepu | Packing table at the back of the shop |
| `studio` | – | poziom | hero strony Studio | Stół w pracowni z próbkami drewna, kamienia i tkanin | Studio table with samples of wood, stone and fabric |
| `team-lena` | E | kwadrat | zespół | Portret Leny Modrzyk | Portrait of Lena Modrzyk |
| `team-igor` | E | kwadrat | zespół | Portret Igora Sadlika | Portrait of Igor Sadlik |
| `team-hanna` | E | kwadrat | zespół | Portret Hanny Wirskiej | Portrait of Hanna Wirska |

Seria E to trzy różne osoby w tym samym świetle i na tym samym tle. Podpisujemy je fikcyjnymi nazwiskami, więc licencja musi na to pozwalać. Jeśli nie pozwala, zespół zostaje bez zdjęć.

Teksty i alty opisują zdjęcia, których jeszcze nie ma. Sama podmiana plików nie wymaga zmian w kodzie, ale po wyborze zdjęć trzeba porównać opisy z tym, co na nich widać, i w razie różnic poprawić `FormaImages.php` oraz `FormaContent.php`.

### Licencje: co sprawdza właściciel

- [ ] Użycie komercyjne, także jako portfolio sprzedażowe.
- [ ] Użycie w demie lub szablonie pokazywanym wielu klientom; czy wystarcza licencja standardowa, czy potrzebna jest rozszerzona.
- [ ] Czy zdjęcie może trafić do projektu klienta. Do czasu potwierdzenia przyjmij, że nie.
- [ ] Przechowywanie pliku na serwerze i w repozytorium. Czy repozytorium nie liczy się jako dalsze udostępnianie.
- [ ] Przycinanie, kompresja i konwersja do WebP i AVIF.
- [ ] Wymóg atrybucji i jej miejsce.
- [ ] Zgoda osób na zdjęciach (model release) i podpisanie ich fikcyjnym nazwiskiem.
- [ ] Zgoda właściciela wnętrza (property release) oraz widoczne dzieła sztuki i znaki towarowe.
- [ ] Czy prawo do użycia trwa po zakończeniu subskrypcji.

### Rejestr licencji

`database/demo-images/forma/licences.csv`, w Git, jeden wiersz na plik. Powstaje w PR 7.

```csv
file,source,author,licence,downloaded_at,asset_id,sha256,notes
forest-cover.jpg,<serwis i adres strony zdjęcia>,<autor>,<nazwa i wersja licencji>,2026-12-20,<identyfikator>,<suma>,<atrybucja lub ograniczenia>
```

Suma SHA-256 łączy wpis z konkretnym plikiem. Dowód zakupu i treść licencji z dnia pobrania właściciel trzyma poza repozytorium.

### Przechowywanie

| | Zalecane | Limit |
| --- | --- | --- |
| Jeden plik | do 700 KB | 1,5 MB (większy przerywa zasiew) |
| FORMA, 21 plików | do 15 MB | 31,5 MB |
| 5 dem | do 75 MB | – |
| 10 dem | do 150 MB | – |

Katalog `.git` ma dziś ok. 40 MB. Dziesięć dem powiększyłoby go kilkukrotnie, a każda podmiana zdjęcia zostałaby w historii na stałe. Dlatego pliki leżą poza Git: lokalnie w `database/demo-images/forma/` (ignorowane), na serwerze w katalogu wskazanym przez `DEMO_IMAGES_PATH`.

Format źródłowy: JPEG, sRGB, jakość ok. 80, bez danych EXIF z lokalizacją. Warianty AVIF i WebP w szerokościach 320–1920 tworzy aplikacja.

## Odbiór

Zrzuty z `make e2e SET=forma`, ocena według 8 osi design-craft, każda co najmniej 4/5. Na planszach można ocenić tylko układ i typografię, więc ostateczny odbiór następuje po dostarczeniu zdjęć. Brief nie przeszedł niezależnej krytyki `foundation-designer`; warto ją zlecić na pierwszych zrzutach.
