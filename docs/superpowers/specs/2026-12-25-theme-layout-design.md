# Układ strony w edytorze motywów — projekt

Data: 2026-12-25. Status: **zatwierdzony przez właściciela 2026-12-25 (podejście A).** Rozszerza
[własne motywy](2026-12-22-custom-themes-design.md).

## Po co

Klient ma jednym wyborem dostać wyraźnie inną stronę, a nie tę samą w innych kolorach, bez CSS
i programisty. Porażką byłby układ, który po połączeniu z motywem bazowym wygląda na zepsuty,
albo zmiana wyglądu motywów, które już istnieją.

## Stan dziś

- W kodzie są cztery układy (`VisualDirection`): `clinic`, `editorial`, `industrial`, `professional`.
  Zmieniają typografię, rytm i kształt oraz budowę sekcji otwierającej, list usług i realizacji,
  stron szczegółów i stopki.
- Żaden wbudowany motyw ich nie używa, a motyw z panelu zawsze dziedziczy układ po bazie.
- Style układu ładuje dziś tylko arkusz motywu, który go używa.
- Wcześniejsze oceny w rejestrze 13 (agent `foundation-designer`, próg 4,0): przemysłowy 4,0, magazyn 3,75,
  doradczy 3,6. Dla gabinetu nie znalazłem oceny.

## Co zobaczy użytkownik

W prostym edytorze, na początku „Kształt i dekoracja”, pole **Układ strony** z krótkim opisem opcji:

| Opcja | Opis |
|---|---|
| Jak w motywie bazowym | domyślnie, bez zmian |
| Gabinet | łagodne rogi, cienkie ramki, spokojne nagłówki |
| Magazyn | szeryfowe nagłówki, duże zdjęcia, dużo przestrzeni; najlepiej ze zdjęciem w sekcji otwierającej |
| Przemysłowy | wąskie wersaliki, grube linie, ostre rogi |
| Doradczy | spokojny, równy rytm, cienkie linie |

Gdy motyw bazowy sam ma układ, dochodzi opcja „Standardowy”. Mała próbka w panelu nie pokazuje układu,
więc przy polu jest zdanie odsyłające do „Zobacz na stronie”, które pokazuje niezapisany szkic.

## Zasady

1. **Kolejność ważności:** motyw bazowy → układ → wybór użytkownika. Układ przynosi swoje fonty
   i zaokrąglenia, a font lub zaokrąglenie wybrane w edytorze wygrywa z układem. Opcja „jak w bazie”
   przy tych polach ma wtedy mówić, że wartość pochodzi z układu.
2. **Wybrany układ wyłącza ozdoby motywu bazowego** (siatkę, cienie i gradienty kart, szkło), bo mają
   wyższy priorytet w CSS i zakryłyby ramki i kształt układu. Kolory zostają. Śnieg, bąbelki i zorza
   działają dalej, także gdy pochodzą z motywu bazowego.
3. **Treść się nie zmienia.** Sekcja, w której ktoś sam wybrał wariant, zachowuje go.
4. Bez wybranego układu wygląd istniejących motywów się nie zmienia.
5. Blokada kontrastu działa bez zmian. Własny CSS nadal ma ostatnie słowo.
6. Pole ma ten sam dostęp co reszta prostego edytora. Panel nigdy nie przyjmuje układu.

## AI

„Zaproponuj z opisu” wybiera też układ, z tej samej zamkniętej listy, albo zostawia układ bazy. Instrukcja
opisuje każdy układ jednym zdaniem i pozwala nie ustawiać fontów, gdy pasują fonty układu. Nieznana
wartość jest pomijana. Dalej powstaje tylko szkic, zapisuje człowiek.

## Podejścia

| | Opis | Ocena |
|---|---|---|
| **A (polecane)** | Pole „Układ strony” jako kolejne proste ustawienie motywu | Każdy układ z każdymi kolorami, działa w szkicu i w AI, bez migracji |
| B | Cztery nowe gotowe motywy, po jednym na układ | Mniej kodu, ale układ wiąże się z paletą i lista motywów rośnie |
| C | Osobny wybór każdego elementu (sekcja otwierająca, listy, stopka) | Najwięcej swobody, ale łatwo o niespójną stronę i za dużo pokręteł dla klienta |

## Dane i cofnięcie

Ustawienie trafia do istniejącej kolumny `custom_themes.settings`. Bez migracji, nowych uprawnień
i zależności. Starszy kod nie zna tego ustawienia: po cofnięciu wersji motyw z układem zostanie pominięty,
a strona wróci do `APP_THEME` lub `studio`. Rekord zostaje w bazie.

## Dowody

- PHP: zapis, odmowa nieznanej wartości, kolejność ważności, brak zmian bez układu, brak ozdób bazy
  z zachowanym efektem, style właściwego układu na stronie i ich brak w panelu, AI z poprawną i nieznaną
  wartością.
- Interfejs: pole, jego teksty i zapamiętany szkic. E2E: wybór układu, podgląd i zapis.
- Zrzuty czterech układów z motywami Studio i Glass: strona główna, usługi i szczegóły realizacji,
  komputer i telefon, tryb jasny i ciemny. **Wygląd ocenia właściciel przed scaleniem.** Układ, który
  odpadnie, nie trafia na listę.

## Poza zakresem

Nowe układy, zmiany projektu istniejących czterech, „Własny symbol”, miniatury układów w edytorze.

## Zostawione wykonawcy

Sposób ładowania stylów układu i odłączenia ozdób bazy, dokładne teksty w trzech językach.
Zakres: jeden PR do `develop`.
