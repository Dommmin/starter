# Podgląd strony z nazwą firmy — projekt

Data: 2026-12-31. Status: zaakceptowany przez właściciela.
Makieta powstała lokalnie i nie jest w repo (zawiera zdjęcia z dem).

## Cel

Odwiedzający naszą wizytówkę widzi stronę ze swoją nazwą w kilka sekund i wysyła zapytanie razem
z tym, co zobaczył. Bez rejestracji i bez AI.

## Co widzi klient

1. Wybiera branżę: Wnętrza, Budowa domów, Stomatologia, Kancelaria, Beauty i SPA albo „Inna branża”.
2. Wpisuje nazwę firmy i opcjonalnie miasto. Przy „Innej branży” także „Czym się zajmujecie?”.
3. Widzi pierwszy ekran dema ze swoją nazwą i miastem, na komputerze lub telefonie.
4. Klika „Chcę taką stronę”, podaje e-mail (telefon opcjonalnie) i wysyła.

Bez wpisanej nazwy widać demo w oryginale. Miasto wstawiamy w mianowniku („Stomatologia · Radom”),
żeby niczego nie odmieniać. Za długa nazwa jest zwężana do miejsca w nagłówku.

## Rozważane warianty

| Wariant | Plus | Minus | Decyzja |
|---|---|---|---|
| A. Zrzuty z nakładanym tekstem | prawdziwe dema bez ich wdrażania | tylko pierwszy ekran; po zmianie dema nowe zrzuty | **wybrany** |
| B. Żywe dema w ramce | całe demo do klikania | 5 aplikacji do utrzymania i przeróbki | później, jeśli podgląd będzie używany |
| C. Jeden szablon w pięciu stylach | prosty i płynny | to nie są prawdziwe dema | odrzucony |

## Jak to zbudować

- **Moduł w starterze**, domyślnie wyłączony (`MODULE_SITE_PREVIEW=false`), więc kopie dla klientów
  go nie pokazują. Kod powstaje od `develop`.
- **Sekcja strony głównej** nowego typu, włączana i opisywana w panelu jak pozostałe.
- **Zrzuty poza Gitem.** Repo startera jest publiczne, a zdjęcia dem są poza Gitem. Skrypt w
  prywatnym `starter-demos` robi paczkę (dla każdego dema: obraz na komputer i telefon oraz plik z
  miejscami na tekst i wzorami zamiany). Starter wczytuje ją komendą na serwerze. Branże i ich
  nazwy pochodzą z paczki.
- **Brak paczki** = sekcja się nie wyświetla.
- **Zapytanie** idzie istniejącym formularzem kontaktowym: branża, nazwa, miasto i opis jako pola,
  nazwa firmy jako nazwa nadawcy, do tego domyślna treść. Trafia do tego samego panelu i e-maila.
- **UI:** jeden nowy element design systemu, „płótno podglądu” (obraz i pozycjonowany tekst).
  Wymaga stylów liczonych w locie, dlatego żyje w prymitywach. **Akceptacja tego dokumentu jest
  zgodą na ten element.**
- **Fonty** serwujemy z własnego serwera, bez zewnętrznych zapytań. CSP zostaje bez osłabiania.
- **Bez migracji bazy i nowych zależności.** Gdyby któraś okazała się potrzebna, wracam po zgodę.
- **Testy:** wyłączony moduł i brak paczki nic nie pokazują; import odrzuca błędną paczkę;
  zapytanie zapisuje wybrane dane; zamiana nazwy i miasta w tekstach.

## Poza zakresem

AI, klikalne dema, podgląd podstron, zmiana kolorów i motywu, „Inna branża” jako prawdziwe demo
(zostaje prosty układ zastępczy), statystyki użycia.

## Zostawione wykonawcy

Format paczki, nazwy klas i komendy, układ pól na telefonie.
