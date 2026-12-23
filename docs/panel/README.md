# Panel administracyjny — instrukcja

Instrukcja dla osób, które prowadzą stronę zbudowaną na starterze: administratora i redaktora. Opisuje, co można zmienić w panelu `/admin`, kto może to zrobić i jak. Zrzuty ekranów pochodzą z lokalnego demo („Pracownia Nowak”, `make fresh`) i z panelu w języku polskim; u klienta nazwy i treści będą inne, układ ekranów ten sam.

## Spis treści

- [Logowanie i konto](#logowanie-i-konto)
- [Role i uprawnienia](#role-i-uprawnienia)
- [Pulpit](#pulpit)
- [Wyszukiwanie i zapisane widoki](#wyszukiwanie-i-zapisane-widoki)
- [Strona główna](#strona-główna)
- [Strony](#strony)
- [Artykuły](#artykuły)
- [Reakcje](#reakcje)
- [Komentarze](#komentarze)
- [Newsletter](#newsletter)
- [Ramki wezwań do działania](#ramki-wezwań-do-działania)
- [Serie artykułów](#serie-artykułów)
- [Tagi](#tagi)
- [FAQ](#faq)
- [Import CSV](#import-csv)
- [Media](#media)
- [Nawigacja](#nawigacja)
- [Kosz](#kosz)
- [Kontakt — wiadomości](#kontakt--wiadomości)
- [Formularze kontaktowe](#formularze-kontaktowe)
- [Ustawienia strony](#ustawienia-strony)
- [Stan techniczny i start strony](#stan-techniczny-i-start-strony)
- [Użytkownicy](#użytkownicy)
- [Dziennik audytu](#dziennik-audytu)
- [Czego nie zrobisz w panelu](#czego-nie-zrobisz-w-panelu)

## Logowanie i konto

1. Wejdź na `/login` i zaloguj się e-mailem i hasłem. Nowe konto dostaje zaproszenie mailem z linkiem do ustawienia hasła (patrz [Użytkownicy](#użytkownicy)); samodzielna rejestracja jest domyślnie wyłączona.
2. Po zalogowaniu osoba z rolą przechodzi do `/admin`. Konto bez roli trafia na stronę główną, a panel odpowiada mu błędem 403.
3. **Ustawienia konta** (link na dole menu panelu) mają zakładki:
   - **Profil** — imię i nazwisko, e-mail, usunięcie własnego konta,
   - **Bezpieczeństwo** — zmiana hasła, logowanie dwuetapowe (2FA, kody z aplikacji typu Authenticator i kody zapasowe) oraz klucze dostępu (passkeys); przed wejściem panel prosi o potwierdzenie hasła,
   - **Wygląd** — jasny, ciemny lub systemowy motyw panelu.
   Język panelu zmienisz przełącznikiem języka w nagłówku ustawień konta.

![Ustawienia konta — profil](img/26-konto-profil.jpg)

> Administratorzy powinni włączyć 2FA. Na produkcji `ADMIN_REQUIRE_TWO_FACTOR=true` czyni je obowiązkowym; pulpit i lista kontrolna startu pokazują administratorów bez 2FA.

## Role i uprawnienia

Są trzy wbudowane role; ich zakres jest stały. Własne role administrator tworzy w module **Role**: nadaje nazwę i wybiera dostęp do sekcji, nie większy niż sam ma. Rolę konta ustawia w module [Użytkownicy](#użytkownicy). Każda rola to zestaw uprawnień zapisany w bazie danych (np. `pages.update`, `articles.publish`, `users.delete`); panel sprawdza uprawnienie przy każdej operacji, a nie tylko widoczność przycisku.

| Moduł | Administrator | Redaktor | Podgląd (tylko odczyt) |
|---|---|---|---|
| Pulpit, wyszukiwanie, podgląd szkiców | ✓ | ✓ | ✓ |
| Strona główna — edycja sekcji, widoczność, kolejność | ✓ | ✓ | podgląd |
| Strony, artykuły — tworzenie, edycja, publikacja | ✓ | ✓ | podgląd |
| Strony, artykuły — usuwanie, kosz | ✓ | — | — |
| Komentarze (moduł `comments`) — moderacja, usuwanie | ✓ | ✓ | podgląd |
| Newsletter (moduł `newsletter`) — lista, eksport, wysyłka, ustawienia | ✓ | — | — |
| Tagi, FAQ — tworzenie i edycja | ✓ | ✓ | podgląd |
| FAQ — kolejność | ✓ | ✓ | podgląd |
| Strony, artykuły, FAQ — duplikowanie | ✓ | ✓ | — |
| Tagi, FAQ — usuwanie, import CSV | ✓ | — | — |
| Media — przesyłanie, tekst alternatywny | ✓ | ✓ | podgląd |
| Media — usuwanie | ✓ | — | — |
| Nawigacja — wszystko | ✓ | ✓ | podgląd |
| Projekty, usługi — lista | ✓ | ✓ | ✓ |
| Projekty, usługi — tworzenie i edycja | ✓ | ✓ | — |
| Projekty, usługi — usuwanie | ✓ | — | — |
| Przekierowania — lista, edycja, import CSV | ✓ | — | — |
| Kontakt — czytanie wiadomości | ✓ | ✓ | — |
| Kontakt — status i notatki wiadomości | ✓ | ✓ | — |
| Kontakt — ponowna wysyłka, usuwanie, eksport CSV | ✓ | — | — |
| Formularze kontaktowe | ✓ | — | — |
| Ustawienia strony, stan techniczny, start strony | ✓ | — | — |
| Użytkownicy, dziennik audytu | ✓ | — | — |

Operacje spoza uprawnień roli są w panelu niedostępne, a serwer i tak je odrzuca.

> **Tryb zaawansowany motywów** (wszystkie kolory i własny CSS) jest poza rolami, także poza rolą administratora. Nadaje go osoba, która wdraża stronę: na serwerze `php artisan app:user-permission email@example.com themes.advanced`, lokalnie `make artisan ARGS='app:user-permission email@example.com themes.advanced'`. Odbiera go ta sama komenda z `--revoke`. Edycja motywów wymaga też roli z dostępem do ustawień strony.
>
> Odebranie uprawnienia nie zmienia wyglądu strony. Jeśli ma wrócić do prostych ustawień, najpierw kliknij w edytorze motywu **Przywróć domyślne** i zapisz albo wybierz inny motyw. Gdy ktoś przejął takie konto, odbierz mu też rolę: `php artisan app:user-role email@example.com none`. Dopóki konto ma to uprawnienie, zwykły administrator nie zrobi tego w panelu.

> **Lokalnie:** role działają tak samo jak na serwerze. Konto bez roli nie ma dostępu do panelu; rolę nadasz komendą `make artisan ARGS='app:user-role email@example.com admin'` (`admin`, `editor`, `viewer` albo `none`).

## Pulpit

Pierwszy ekran panelu: liczba wiadomości z formularza, opublikowanych i zaplanowanych artykułów, plików do przejrzenia, lista „Wymaga uwagi” (np. niedostarczone wiadomości, pliki odrzucone przez skaner, administratorzy bez 2FA), wykres wiadomości dziennie (przycisk **Pokaż jako tabelę** dla czytników ekranu), stan treści i ostatnie zmiany. Przyciski **Nowy artykuł** i **Nowa strona** prowadzą prosto do formularzy.

![Pulpit](img/01-pulpit.jpg)

## Wyszukiwanie i zapisane widoki

- **⌘K / Ctrl+K** albo pole **Szukaj…** w menu otwiera paletę: przejście do modułu oraz wyszukiwanie stron, artykułów, tagów, FAQ, mediów i (dla administratora) użytkowników. Wyniki uwzględniają uprawnienia roli.
- Listy (strony, artykuły, FAQ, media, kontakt, dziennik) mają filtry, sortowanie i paginację. Przycisk **Widoki** zapisuje bieżący zestaw filtrów pod nazwą, żeby wracać do niego jednym kliknięciem.

![Paleta wyszukiwania](img/22-wyszukiwarka.jpg)

## Strona główna

Strona główna składa się z gotowych sekcji. W każdym języku masz własne treści, widoczność i kolejność.

Dostępne sekcje: **Baner główny**, **Funkcje**, **Portfolio**, **Zespół**, **Cennik**, **Opinie**, **FAQ**, **Najnowsze artykuły**, **Wezwanie do działania**, **Formularz kontaktowy**. Każda sekcja występuje raz; nowych typów sekcji nie dodasz w panelu.

1. Otwórz **Strona główna** i wybierz **Język**.
2. **Kolejność:** w bloku „Kolejność sekcji” przesuwaj sekcje strzałkami w górę i w dół; zmiana zapisuje się od razu.
3. **Widoczność:** w tabeli sekcji przełącznik „Pokazuj … na stronie głównej” ukrywa lub pokazuje sekcję.
4. **Treść:** kliknij nazwę sekcji. Pola zależą od typu, np. baner ma nadtytuł, nagłówek, opis, obraz z biblioteki, do 4 liczb (statystyk) i dwa przyciski z wyborem celu (formularz, lista artykułów, strona, sekcja). Sekcje z elementami (funkcje, realizacje, osoby, pakiety, opinie) mają przycisk **Dodaj…** i limit elementów.
5. Kliknij **Zapisz**. Pod formularzem jest **Historia zmian** tej sekcji.

![Lista sekcji strony głównej](img/02-strona-glowna.jpg)
![Edycja sekcji — baner główny](img/03-sekcja-edycja.jpg)

Treść sekcji to zwykły tekst; formatowanie, kolory i układ wynikają z design systemu.

## Strony

Strony treści serwisu (np. „O nas”, „Usługi”, polityka prywatności) pod adresem `/{slug}` w każdym języku.

1. **Strony → Nowa strona** (albo kliknij istniejącą).
2. Zakładki u góry to języki. Język domyślny jest wymagany, pozostałe opcjonalne — pusty tytuł oznacza brak tej wersji językowej.
3. Wypełnij **Tytuł**, **Slug** (małe litery, cyfry i myślniki, np. `polityka-prywatnosci`), **Opis meta** (dla wyszukiwarek, do 320 znaków) i **Treść**. Treść nowej wersji językowej jest markdownem, a przełącznik **Wizualny / Źródło** nad polem zmienia tylko sposób edycji, nie zapisany format. W trybie źródła piszesz surowy markdown i pod polem widzisz podgląd; w trybie wizualnym edytujesz ten sam tekst w edytorze z paskiem narzędzi (nagłówki, listy, cytaty, linki, kod, obrazy z biblioteki mediów). Gdy treść zawiera element, którego edytor wizualny nie obsłuży (np. tabelę, surowy HTML albo przypis), przycisk **Wizualny** jest wyłączony, a pod polem pojawia się powód — taką treść edytuj w trybie źródła. Wersja zapisana wcześniej jako dokument Tiptap zachowuje swój edytor; formaty nie są ze sobą konwertowane.
4. Ustaw **Status**: *Szkic* (niewidoczny publicznie) albo *Opublikowana*.
5. **Zapisz zmiany**. Przy edycji **Podgląd: <język>** otwiera ostatnio zapisaną wersję w nowej karcie, także szkic (podgląd nie trafia do wyszukiwarek).

**Duplikuj stronę** (przycisk w edycji albo **Duplikuj** w menu akcji wiersza) tworzy kopię ze wszystkimi wersjami językowymi i od razu otwiera jej edycję. Każda wersja dostaje wolny slug z dopiskiem `-copy-N` w swoim języku (np. `o-nas-copy-1`), status *Szkic* i brak daty publikacji, więc kopia jest niewidoczna publicznie, dopóki jej nie opublikujesz. Przekierowania starych slugów oryginału nie są kopiowane. Oryginał zostaje bez zmian, dziennik audytu zapisuje, z której strony powstała kopia, a niezapisane zmiany w formularzu nie trafiają do kopii.

Zmiana sluga opublikowanej strony tworzy automatyczne przekierowanie 301 ze starego adresu. Administrator usuwa stronę przyciskiem **Usuń stronę** — trafia ona do [kosza](#kosz). Edycja jest chroniona przed nadpisaniem: jeśli ktoś zapisał stronę w międzyczasie, panel pokaże konflikt zamiast nadpisać jego zmiany.

![Lista stron](img/04-strony.jpg)
![Edycja strony](img/05-strona-edycja.jpg)

## Artykuły

Blog / aktualności pod `/articles`. Formularz jak przy stronach, z dodatkami:

1. **Artykuły → Nowy artykuł**.
2. Dla każdego języka: **Tytuł**, **Slug**, **Zajawka** (na liście artykułów, do 500 znaków), **Opis meta** (gdy pusty — używana jest zajawka), **Treść**, **Status**. **Treść** działa jak przy stronach: przełącznik **Wizualny / Źródło**, podgląd w trybie źródła i powód, gdy tryb wizualny jest niedostępny.
3. **Data publikacji:** puste pole = publikacja od razu; przyszła data **planuje** publikację (artykuł pojawi się sam o tej dacie, a do tego czasu ma status „Zaplanowany”).
4. **Okładka** i **Tagi** są wspólne dla wszystkich języków.
5. **Zapisz zmiany**, sprawdź **Podgląd**.

Lista ma filtr statusu (opublikowane / zaplanowane / szkice) i języka treści.

**Duplikuj artykuł** działa jak przy stronach: kopia ze wszystkimi wersjami językowymi jako szkic bez daty publikacji, ze slugami `-copy-N` w każdym języku, bez przekierowań oryginału. Okładka i tagi są zachowane.

![Lista artykułów](img/06-artykuly.jpg)
![Edycja artykułu](img/07-artykul-edycja.jpg)

## Reakcje

Moduł opcjonalny, domyślnie wyłączony (`MODULE_REACTIONS=true` w `.env`). Zalogowani czytelnicy z potwierdzonym adresem oceniają artykuły, a przy włączonych komentarzach także komentarze. Publicznie widać tylko liczby; w panelu nie ma osobnego ekranu. Serwis potrzebuje włączonej rejestracji.

## Komentarze

Moduł opcjonalny, domyślnie wyłączony (`MODULE_COMMENTS=true` w `.env`). Komentują tylko zalogowani czytelnicy z potwierdzonym adresem e-mail, więc serwis potrzebuje włączonej rejestracji.

- Pierwszy komentarz konta czeka na akceptację. Po zaakceptowaniu kolejne publikują się od razu; ukrycie któregoś komentarza cofa konto do kolejki.
- **Komentarze** pokazują domyślnie kolejkę oczekujących. Filtr **Status** przełącza na zaakceptowane, ukryte lub wszystkie.
- Komentarze artykułu przeniesionego do kosza znikają z listy i wracają po jego przywróceniu.
- Akcje wiersza: **Zatwierdź** (publikuje i wysyła maile o odpowiedzi i wzmiankach), **Ukryj** (komentarz znika ze strony, można go przywrócić), **Otwórz artykuł**, **Usuń** (bez możliwości cofnięcia).
- W formularzu artykułu przełącznik **Pozwól dodawać komentarze** zamyka dyskusję: istniejące komentarze zostają, formularz znika.
- Konta czytelników bez dostępu do panelu znajdziesz w **Użytkownicy**, filtr **Rola → Brak dostępu do panelu**.

## Newsletter

Moduł opcjonalny, domyślnie wyłączony (`MODULE_NEWSLETTER=true` w `.env`). Potrzebuje działającej poczty i kolejki. Widzą go tylko administratorzy.

- Zapis w stopce wymaga potwierdzenia linkiem z maila. Niepotwierdzone adresy znikają po 30 dniach.
- Lista: filtr **Status**, wyszukiwanie po adresie, **Eksportuj CSV** (pyta o hasło), **Usuń** w menu wiersza.
- Nowy artykuł: w edycji artykułu panel **Wyślij subskrybentom**. Każdą wersję językową wyślesz raz, tylko po publikacji, do subskrybentów tego języka.
- **Ustawienia:** klucz API i ID grupy MailerLite (opcjonalna kopia listy), sekret webhooka oraz **plik powitalny** z biblioteki mediów. W MailerLite dodaj webhook na pokazany adres dla zdarzeń `subscriber.unsubscribed`, `subscriber.bounced` i `subscriber.spam_reported`.

## Wyszukiwarka na stronie

Moduł domyślnie włączony (`MODULE_SEARCH=false` w `.env` wyłącza go razem z przyciskiem w nagłówku). Nie ma ustawień w panelu.

- Odwiedzający klika lupę w nagłówku i dostaje podpowiedzi w trakcie pisania (od 2 znaków); Enter albo „Pokaż wszystkie wyniki” otwiera stronę `/search`, która działa też bez JavaScriptu.
- Szuka w opublikowanych stronach, artykułach, projektach i usługach, tylko w języku bieżącej wersji strony. Szkice, artykuły zaplanowane na później i niepublikowane projekty nigdy nie pojawiają się w wynikach.
- Strony i artykuły są przeszukiwane po tytule, opisie lub zajawce i treści w Markdown. Treść pisana w edytorze tekstu sformatowanego nie jest przeszukiwana, tylko tytuł i opis.
- Wyniki wewnątrz grupy nie są sortowane wg trafności. Literówki i odmiany słów (np. „usługa” a „usługi”) nie są rozpoznawane; to granica silnika `database`.
- Slug `search` jest zarezerwowany, więc strona CMS o tym adresie nie będzie dostępna. Zmień jej slug przed włączeniem modułu.

## Ramki wezwań do działania

**Ramki CTA → Dodaj ramkę:** tytuł, tekst, napis i adres przycisku (ścieżka, np. `/kontakt`, albo `https://…`). Język domyślny jest wymagany; pozostałe wypełnij w całości albo zostaw puste, wtedy czytelnicy w tym języku ramki nie zobaczą. Pod artykułem pojawia się włączona ramka pasująca do jego tagów (przy kilku — z najniższą liczbą w „Kolejność”), a gdy żadna nie pasuje, ramka domyślna.

## Serie artykułów

**Serie → Dodaj serię:** nazwa w każdym języku (wymagana w domyślnym). Artykuł przypisujesz w jego formularzu, podając numer części. Usunąć serię może tylko administrator; artykuły zostają i tracą numer części.

## Tagi

Kategorie artykułów, po których odwiedzający filtrują listę artykułów.

1. **Tagi → Dodaj tag**, wpisz nazwę w każdym języku i adres filtra (np. `poradniki`).
2. Przypisujesz je w formularzu artykułu.
3. Administrator może usuwać tagi i importować je z CSV ([Import CSV](#import-csv)).

![Tagi](img/08-tagi.jpg)

## FAQ

Pytania i odpowiedzi wyświetlane w sekcji FAQ strony głównej.

1. **FAQ → Dodaj pytanie**: pytanie, odpowiedź, język (albo wszystkie), kolejność i przełącznik „Opublikowane”. Puste pole „Kolejność” stawia pytanie na końcu listy (także pytania z generatora AI i z importu CSV bez pozycji).
2. Filtr „Opublikowane” na liście pokazuje tylko widoczne pytania.
3. **Duplikuj** (menu akcji wiersza albo przycisk w edycji) tworzy kopię pytania: nieopublikowaną, na końcu kolejności, i od razu otwiera jej edycję. Oryginał zostaje bez zmian, a dziennik audytu zapisuje, z którego pytania powstała kopia. Niezapisane zmiany w formularzu nie trafiają do kopii.
4. **Zmień kolejność** otwiera listę wszystkich pytań w jednej kolejności dla wszystkich języków; przy każdym pytaniu widać jego język (albo „Wszystkie języki”) i stan publikacji. Przesuwaj pytania strzałkami w górę i w dół; zmiana zapisuje się od razu. Strona każdego języka pokazuje jego pytania i pytania dla wszystkich języków w tej kolejności. Jeśli ktoś w międzyczasie dodał lub usunął pytanie, zobaczysz komunikat o konflikcie — wczytaj stronę ponownie. Podgląd widzi kolejność bez możliwości zmiany. Ręczne pole „Kolejność” w formularzu nadal działa.
5. Administrator usuwa pytania i importuje je z CSV.

![FAQ](img/09-faq.jpg)

## Import CSV

Dostępny dla administratora w FAQ i tagach (**Importuj CSV**).

1. Przygotuj plik CSV w UTF-8 (przecinek lub średnik, do 1000 wierszy, do 2 MB). Pierwszy wiersz to nagłówki; ekran importu pokazuje wymagane kolumny (dla FAQ: `question`, `answer`, opcjonalnie `locale`, `position`, `published`).
2. **Wybierz plik** — panel sprawdza każdy wiersz i pokazuje podgląd z błędami.
3. Dopiero po potwierdzeniu dane są zapisywane. Nic nie trafi do bazy, dopóki nie zatwierdzisz importu.

![Import FAQ z CSV](img/21-import.jpg)

## Media

Biblioteka obrazów i dokumentów używanych na stronie (logo, okładki, zdjęcia w treści, obrazy sekcji).

1. **Media → Prześlij pliki**: przeciągnij pliki albo **Wybierz pliki**. Dozwolone: JPEG, PNG, WebP, AVIF i PDF, do 50 MB każdy. Typ jest sprawdzany po zawartości pliku, nie po rozszerzeniu.
2. Plik trafia najpierw do kwarantanny. Gdy skaner antywirusowy jest włączony, staje się dostępny („Czysty”) po pozytywnym skanie albo zostaje „Odrzucony”. Bez skanera (ustawienie serwera) plik jest od razu oznaczany jako czysty, a dziennik zapisuje pominięcie skanu.
3. Kliknij plik, aby uzupełnić **Tekst alternatywny** (opis dla czytników ekranu i wyszukiwarek; zostaw pusty tylko dla obrazów dekoracyjnych) i **Zapisz**. Lista oznacza obrazy bez tekstu alternatywnego.
4. Dla obrazów panel sam tworzy lżejsze warianty (AVIF, WebP, JPEG w kilku rozmiarach).
5. Administrator usuwa plik przyciskiem **Usuń**. Artykuł, którego okładkę usunięto, zostaje bez okładki.

![Biblioteka mediów](img/10-media.jpg)
![Szczegóły pliku](img/11-media-edycja.jpg)

## Nawigacja

Menu w nagłówku i stopce, osobno dla każdego języka.

1. **Nawigacja**: wybierz **Menu** (Nagłówek / Stopka) i **Język**.
2. **Nowa pozycja menu** → **Typ**:
   - *Strona* lub *Artykuł* — wybierasz z listy; etykieta może zostać pusta (użyty będzie tytuł),
   - *Lista artykułów*, *Kotwica* (sekcja strony głównej, np. kontakt),
   - *Link zewnętrzny* — pełny adres `https://`, opcjonalnie otwierany w nowej karcie,
   - *Nagłówek grupy* — rozwijane podmenu.
3. **Pozycja nadrzędna** wkłada pozycję do grupy (menu ma dwa poziomy).
4. **Kolejność** zmieniasz strzałkami w bloku „Kolejność”; zapisuje się od razu. **Edytuj** przy pozycji pozwala ją zmienić, ukryć albo usunąć.

![Nawigacja](img/12-nawigacja.jpg)
![Nowa pozycja menu](img/23-nawigacja-nowa.jpg)

## Kosz

Usunięte strony i artykuły trafiają do kosza i znikają na stałe po 30 dniach (zadanie codzienne).

- **Przywróć** — strona lub artykuł wraca z poprzednim statusem.
- **Usuń na stałe** — natychmiast i bez możliwości cofnięcia.

Kosz widzi i obsługuje tylko administrator. Pliki mediów i inne rekordy (tagi, FAQ, pozycje menu) nie trafiają do kosza — ich usunięcie jest ostateczne.

![Kosz](img/15-kosz.jpg)

## Kontakt — wiadomości

Wiadomości z formularzy kontaktowych strony i status ich dostarczenia mailem do odbiorców z [ustawień strony](#ustawienia-strony).

- Statusy: *Oczekuje* (w kolejce wysyłki), *Wysłano*, *Niepowodzenie* (po wyczerpaniu prób).
- Kliknij wiadomość, aby zobaczyć treść, dane nadawcy, liczbę prób i ostatni błąd.
- **Skąd przyszło:** w szczegółach widać kanał (wyszukiwarka, media społecznościowe, kampania, inna strona, wejście bezpośrednie), pierwszą stronę wizyty i stronę z formularzem. Bez ciasteczek: po przeładowaniu strony lub w nowej karcie wizyta liczy się od nowa, więc część zapytań pokaże się jako bezpośrednie. Starsze wiadomości nie mają tych danych. Te same dane są w eksporcie CSV, a liczby per kanał w raporcie tygodniowym.
- Administrator: **Ponów wysyłkę** dla nieudanych, **Usuń**, **Eksport CSV** oraz zaznaczanie wielu wierszy na liście.
- Wiadomości są automatycznie usuwane po okresie przechowywania (RODO, ustawienie serwera).
- **Przypomnienie:** gdy wiadomość dłużej niż 24 godziny ma status „Nowa”, odbiorcy dostają e-mail z linkiem, a w panelu pojawia się wpis pod dzwonkiem. Wysyłane w dni robocze rano, raz na wiadomość. Czas (24, 48, 72 godziny) albo wyłączenie ustawisz w **Ustawienia strony → Powiadomienia**. Po odpisaniu zmień status wiadomości.

![Wiadomości kontaktowe](img/13-kontakt.jpg)
![Szczegóły wiadomości](img/25-wiadomosc.jpg)

## Formularze kontaktowe

Administrator może mieć kilka formularzy (np. „Napisz do nas” i „Zapytaj o wycenę”). Każdy zawsze ma imię, e-mail i wiadomość; możesz dodać własne pola.

1. **Formularze → Nowy formularz** (albo edytuj istniejący).
2. **Klucz** (np. `quote`), przełącznik **Aktywny**, **Tytuł** w każdym języku.
3. **Pola dodatkowe → Dodaj pole** — do 20 pól wyświetlanych po wiadomości.
4. **Zapisz formularz**. Formularz pokazywany na stronie wybierasz w sekcji „Formularz kontaktowy” [strony głównej](#strona-główna).

Formularza domyślnego (`contact`) nie można usunąć.

![Formularze kontaktowe](img/14-formularze.jpg)
![Edycja formularza](img/24-formularz-edycja.jpg)

## Ustawienia strony

Tylko administrator. Jeden formularz z kilkoma blokami; zakładki języków u góry dotyczą bloku tekstów.

- **Ogólne** — nazwa strony (nie jest tłumaczona) i logo z biblioteki mediów (bez logo wyświetlana jest nazwa).
- **Motyw** — kolory, fonty i dekoracja strony publicznej. Motyw wypróbujesz na stronie, zanim zobaczą go odwiedzający. Link **Edytuj motywy** prowadzi do listy, na której skopiujesz gotowy motyw i zmienisz trzy kolory, fonty, zaokrąglenia i dekorację; panel sprawdza czytelność i sam dobiera tryb ciemny.
  - **Motyw z opisu:** gdy asystent AI jest włączony, na liście motywów kliknij **Zaproponuj z opisu** i napisz, jaka ma być strona, np. „ciepła, dla piekarni”. Asystent dobierze ustawienia i otworzy je w edytorze jako szkic, który poprawisz i zapiszesz. Opis trafia do dostawcy AI, więc nie wpisuj w nim danych osobowych. Odwiedzający zobaczą motyw dopiero, gdy wybierzesz go tutaj.
  - **Własny CSS motywu** widzi w edytorze tylko konto z [trybem zaawansowanym](#role-i-uprawnienia). Działa na stronie, ale nie w panelu ani na stronach logowania i konta. Każdy, kto otworzy stronę lub podgląd, zobaczy go w źródle strony, więc nie wpisuj tam niczego poufnego. Kontrola czytelności nie uwzględnia własnego CSS.
  - **Gdy CSS zepsuje stronę:** panel i logowanie działają dalej. Popraw CSS w edytorze motywu albo kliknij tam **Przywróć domyślne** i zapisz. Bez trybu zaawansowanego wybierz tu inny motyw. Podgląd zakończysz też w tym miejscu przyciskiem **Zakończ podgląd**.
- **Wygląd** — domyślny tryb (jak w urządzeniu / jasny / ciemny) i ikona w przeglądarce (favicon).
- **Dane kontaktowe** — e-mail, telefon, adres, kod kraju, NIP, link do mapy i godziny otwarcia (widoczne w stopce i dla wyszukiwarek).
- **Media społecznościowe** — adresy profili (tylko `https://`).
- **Obraz udostępniania** — domyślny obraz podglądu linku w mediach społecznościowych (1200×630 px) i token Google Search Console.
- **Teksty i wyszukiwarki** (per język) — hasło marki, tekst stopki, tytuł strony głównej, domyślny opis meta, treść automatycznej odpowiedzi.
- **Powiadomienia** — do 5 odbiorców wiadomości z formularza i przełącznik automatycznej odpowiedzi do nadawcy.
- **Strona artykułu** — przełączniki: czas czytania, spis treści (od trzech nagłówków drugiego poziomu), powiązane artykuły (po wspólnych tagach) oraz poprzedni i następny. Serię i ramkę CTA wyłącza brak wpisu.

Kliknij **Zapisz ustawienia**. Każda zmiana trafia do dziennika audytu.

![Ustawienia strony](img/16-ustawienia.jpg)

## Stan techniczny i start strony

Tylko administrator.

- **Publikacja** — przełącznik **Strona „wkrótce”** (goście widzą stronę zapowiedzi, zalogowani w panelu widzą całość) i **Ukryj cały serwis przed wyszukiwarkami** (noindex). Przed startem oba bywają włączone; po starcie wyłącz je i kliknij **Zapisz publikację**.
- **Lista kontrolna startu** — 2FA administratorów, testowy e-mail, token Google Search Console, opublikowane strony prawne.
- **Wyślij testowy e-mail** — sprawdza, czy poczta z serwera dochodzi.
- Pozostałe bloki są informacyjne: środowisko, baza, kolejka, wymóg 2FA, czas sesji, moduły.

![Stan techniczny](img/17-status.jpg)

## Użytkownicy

Tylko administrator.

1. **Użytkownicy → Nowy użytkownik**: imię i nazwisko, e-mail i **Rola** (*Brak dostępu do panelu*, *Redaktor*, *Podgląd (tylko odczyt)*, *Administrator*).
2. Po zapisaniu na podany adres trafia zaproszenie z linkiem do ustawienia hasła.
3. Na liście możesz filtrować konta, edytować dane i rolę albo usunąć konto. Własnego konta administrator nie usunie z listy; panel nie pozwala też odebrać praw ostatniemu administratorowi.

![Użytkownicy](img/18-uzytkownicy.jpg)
![Nowy użytkownik](img/19-uzytkownik-nowy.jpg)

## Dziennik audytu

Tylko administrator. Historia zmian tylko do odczytu: kto, co, kiedy i które pola zmienił (wartości poufne, np. treść stron czy adresy odbiorców, są ukryte). Filtr **Akcja** zawęża listę. Każdy formularz edycji ma też blok **Historia zmian** z ostatnimi zmianami tego rekordu.

![Dziennik audytu](img/20-dziennik.jpg)

## Czego nie zrobisz w panelu

Te zmiany wymagają programisty (zmiana kodu) albo osoby utrzymującej serwer (konfiguracja `.env`):

- **Układ i wygląd** poza [ustawieniami](#ustawienia-strony): nowe typy sekcji, dodatkowe pola w sekcji, inny układ strony. Własny CSS motywu dodaje tylko konto z [trybem zaawansowanym](#role-i-uprawnienia). Starter celowo nie ma kreatora stron (page buildera).
- **Języki serwisu** — lista języków publicznych, język domyślny i zapasowy.
- **Teksty interfejsu** — etykiety przycisków, komunikaty i treści stałe zapisane w plikach tłumaczeń.
- **Wbudowane role** — ich zakresu nie zmienisz; zamiast tego skopiuj rolę i dopasuj kopię ([Role i uprawnienia](#role-i-uprawnienia)). Nowe rodzaje uprawnień dodaje programista.
- **Poczta, domena, HTTPS, kopie zapasowe** — konfiguracja serwera.
- **Rejestracja publiczna** (`APP_REGISTRATION_ENABLED`), **skaner antywirusowy** (`MEDIA_SCANNER_ENABLED`), **wymóg 2FA** (`ADMIN_REQUIRE_TWO_FACTOR`), **analityka** (Plausible) i **okres przechowywania wiadomości**.
- **Przywracanie usuniętych** mediów, tagów, FAQ i pozycji menu — tylko strony i artykuły mają kosz.
- **Strony planowane** — data publikacji z wyprzedzeniem jest tylko w artykułach.

Pozycja **Design system** w sekcji „Deweloper” menu to katalog komponentów dla programistów; istnieje tylko lokalnie.
