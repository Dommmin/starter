# Moduł komentarzy (faza 1.3) — projekt

Data: 2026-12-08. Status: **zaakceptowany przez właściciela (wariant A, 2026-12-08)**, wdrożony na
gałęzi `feat/comments`; sekcja „Stan dzisiaj” opisuje stan sprzed wdrożenia.
Kierunek: [plan 20](../../foundation/20-starter-modules-and-blog-migration.md), sekcja 1.3.

## Po co

Blog przenoszony na starter ma komentarze, a starter ich nie ma. Moduł ma też służyć innym
klientom, więc musi dać się wyłączyć bez śladu w UI i trasach.

## Stan dzisiaj

- Blog: komentują tylko zalogowani, treść to zwykły tekst do 500 znaków, autor może usunąć
  swój komentarz, admin ma listę z usuwaniem. Brak wątków, wzmianek i moderacji przed publikacją.
- Starter: nowe projekty mają rejestrację wyłączoną (`app:init-project` i `.env.example`
  ustawiają `APP_REGISTRATION_ENABLED=false`; sam `config/fortify.php` bez zmiennej ją włącza,
  więc kod i testy sprawdzają funkcję Fortify). Konto bez roli
  nie ma dostępu do panelu, po zalogowaniu trafia na `/`. Do 2026-12-22 wyjątkiem było `local`, gdzie każdy zalogowany
  miał wszystkie uprawnienia.
- Moduły wyłącza się w `config/modules.php` (env, per wdrożenie), nigdy w panelu.
- Lista użytkowników w panelu pokazuje wszystkie konta.
- Konto usuwa się dwiema drogami: `DeleteUser` (panel) i `ProfileController::destroy` (sam
  użytkownik, bez tej akcji).

## Cele

- Komentarze pod artykułami, z odpowiedziami i wzmiankami `@`.
- Moderacja w panelu.
- Import komentarzy z bloga bez utraty autora i daty.
- Wyłączenie na poziomie wdrożenia i pojedynczego artykułu.

## Poza zakresem

Edycja komentarza, markdown i załączniki w komentarzach, reakcje (moduł 1.4), powiadomienia
w aplikacji, logowanie przez Google/GitHub, komentarze pod stronami, projektami i usługami.

Porażką byłby moduł, który pozwala wyliczyć listę użytkowników albo ich adresy, albo wpuszcza
spam od razu na stronę publiczną.

## Podejścia: kto może komentować

| | Opis | Zysk | Koszt |
|---|---|---|---|
| **A (rekomendacja)** | Tylko zalogowani ze zweryfikowanym adresem | Jak na blogu, import 1:1, wzmianki i reakcje mają kogo wskazać, mniej spamu | Klient z komentarzami musi włączyć rejestrację |
| B | Goście (imię i adres) | Niższy próg dla czytelnika | Spam, nowe dane osobowe, brak wzmianek i powiadomień bez dodatkowych zgód |
| C | Obie drogi, przełącznik | Elastyczność z planu 20 | Dwa komplety formularzy, reguł i testów |

Plan 20 zapowiadał C („konfigurowalne gość/zalogowany”). Proponuję A teraz, a gości dopiero,
gdy poprosi o to klient.

## Projekt przy podejściu A

Poniższe punkty to moje propozycje, nie Twoje wcześniejsze decyzje, poza wątkami, wzmiankami,
moderacją i wyłączaniem.

### Zachowanie

- **Wątki:** jeden poziom. Odpowiedź na odpowiedź trafia do tego samego wątku i oznacza adresata
  wzmianką. Głębokie drzewo źle wygląda na telefonie.
- **Treść:** zwykły tekst, do 2000 znaków (blog: 500). Linki nieklikalne.
- **Wzmianki:** podpowiadane są tylko osoby, które już komentowały ten artykuł, i jego autor.
  Odpowiedź nigdy nie zawiera adresu e-mail. Zapis po identyfikatorze, bo nazwy się powtarzają.
- **Moderacja:** pierwszy komentarz konta czeka na zatwierdzenie. Po jednym zatwierdzonym
  kolejne publikują się od razu. Autor widzi swój oczekujący komentarz z oznaczeniem.
- **Usuwanie:** autor usuwa własny; moderator ukrywa lub usuwa każdy. Usunięty komentarz
  z odpowiedziami zostaje jako „komentarz usunięty” bez treści i autora.
- **Powiadomienia:** e-mail przez kolejkę przy odpowiedzi i wzmiance, w języku odbiorcy,
  z wyłącznikiem w profilu. Wysyłane dopiero po publikacji, raz na komentarz i odbiorcę.
- **Ochrona:** limit żądań i pole-pułapka jak w formularzu kontaktowym.
- **Usunięcie konta:** treść i autor komentarzy są czyszczone, obiema drogami usuwania.

### Włączanie

- `MODULE_COMMENTS` w `config/modules.php`, domyślnie **wyłączony**. Wyłączony: brak tras,
  panelu, formularza i maili; dane zostają.
- `articles.comments_enabled` per artykuł. Wyłączone: istniejące komentarze widać, nowych
  nie można dodać.
- Bez dodatkowego przełącznika w ustawieniach strony (plan 20 go dopuszczał): byłoby trzecie
  miejsce sterujące tym samym.
- Moduł włączony przy wyłączonej rejestracji: mogą komentować tylko istniejące konta;
  polecenie diagnostyczne (`OpsDoctorCommand`) o tym ostrzega.

### Dane (nowe migracje)

- `comments`: `article_id`, `locale`, `user_id` (null po usunięciu konta), `parent_id` (null),
  `body`, `status` (`pending`, `approved`, `hidden`), `deleted_at`, znaczniki czasu.
  Komentarz należy do artykułu **i języka**, bo na blogu wersje językowe to osobne wpisy.
- `comment_mentions`: `comment_id`, `user_id`.
- `articles.comments_enabled` i preferencja powiadomień na `users`.

### Uprawnienia

Nowe `comments.view_any`, `comments.moderate`, `comments.delete` dla ról admin i editor.
Viewer tylko `comments.view_any`.

### UI

- Prymitywy DS (ADR-019): lista wątków, pozycja komentarza, formularz z podpowiedziami `@`;
  stany ładowania, pusty, błędu, oczekiwania; light i dark; obsługa klawiaturą.
- Pierwsza porcja zatwierdzonych komentarzy w SSR, reszta po „pokaż więcej”.
- Podpowiedzi `@` ładowane dopiero po wejściu w pole.
- Panel: kolejka oczekujących i lista z filtrami; filtr roli na liście użytkowników, żeby
  czytelnicy nie przykryli zespołu.
- Katalogi en/pl/de.

### Testy

Odmowy (gość, niezweryfikowany, cudzy komentarz, brak roli, wyłączony moduł i artykuł) bez
zmian w danych i bez maili; brak wycieku adresów w podpowiedziach; wątki; moderacja; czyszczenie
po usunięciu konta; jeden E2E: rejestracja → komentarz → zatwierdzenie → odpowiedź.

## Doprecyzowania po recenzji (decyzje wykonawcze, 2026-12-08)

Te punkty zastępują to, co wyżej mówi mniej precyzyjnie. Nie dodają schematu.

- **Zaufanie:** komentarz publikuje się od razu tylko, gdy konto ma co najmniej jeden
  zatwierdzony i **żadnego ukrytego** komentarza. Ukrycie przez moderatora cofa więc konto
  do kolejki. Trwała blokada to usunięcie konta.
- **Powiadomienie moderatorów:** mail o każdym komentarzu oczekującym do kont z uprawnieniem
  `comments.moderate`, z tym samym wyłącznikiem co pozostałe powiadomienia o komentarzach.
- **Ukrycie** jest odwracalne i zachowuje treść. Ukryty komentarz z odpowiedziami widać jako
  zaślepkę, odpowiedzi zostają.
- **Usunięcie** (autor lub moderator) jest nieodwracalne: bez odpowiedzi usuwa wiersz,
  z odpowiedziami czyści `body` i `user_id` i ustawia `deleted_at`.
- **Podpowiedzi `@`:** tylko autorzy widocznych komentarzy w tej dyskusji. `created_by` artykułu
  nie wchodzi, bo ujawniałby nazwę konta z zespołu, której strona dziś nie pokazuje.
- **Import:** konta i komentarze z bloga należą do fazy 2 (jednorazowy import do pustych tabel,
  status `approved`, oryginalne daty). Faza 1.3 nie dodaje identyfikatorów źródłowych.

## Po review gałęzi (zaakceptowane przez właściciela 2026-12-08)

- Mail do moderatorów tylko dopóki konto ma najwyżej 3 oczekujące komentarze (zmienia „mail o każdym”).
- Limit godzinowy 30 komentarzy na konto obok 5 na minutę.
- Autor nie usuwa własnego ukrytego komentarza; usunięcie cudzego zawsze jest audytowane.
- Komentarze artykułu w koszu znikają z panelu i wracają po przywróceniu.
- Własne oczekujące i świeże (5 min) wątki są dołączane poza pierwszą porcją.

## Zostawione do planu implementacji

Nazwy klas i tras, rozmiar porcji, dokładny wygląd, kształt komendy importu (faza 2).

## Zauważone przy okazji

`bundle-budget.json` mierzy `welcome` i `pages/show`, ale nie `articles/show`, a to tam trafią
komentarze. Proponuję dodać ten ekran do `publicPages` razem z modułem.

## Zgody HIGH-RISK (udzielone 2026-12-08)

1. Cztery zmiany schematu z sekcji „Dane”.
2. Trzy nowe uprawnienia i ich przypisanie do ról.
3. Publiczna rejestracja we wdrożeniach z komentarzami (w tym na blogu).
