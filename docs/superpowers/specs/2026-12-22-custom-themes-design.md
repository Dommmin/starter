# Własne motywy w panelu — projekt

Data: 2026-12-22. Status: **kształt zaakceptowany przez właściciela (2026-12-22); dostęp, schemat i nowe
prymitywy czekają na zgodę.**

## Po co

Strona klienta ma wyglądać jak jego marka bez programisty i bez deployu. Klient dostaje mało pokręteł,
wdrażający pełną kontrolę. Porażką byłby motyw z nieczytelnym tekstem, popsuty panel administracyjny
albo wdrożenie, w którym klient jednym kliknięciem kasuje pracę wdrażającego.

## Dwa poziomy

| | Klient (administrator strony) | Wdrażający |
|---|---|---|
| Nowy motyw jako kopia istniejącego | tak | tak |
| Kolor główny, tło, tekst, font, zaokrąglenia, dekoracja | tak | tak |
| Wszystkie kolory, osobno jasny i ciemny | nie | tak |
| Własny CSS | nie widzi | tak |
| Zapis mimo słabego kontrastu | zablokowany | ostrzeżenie |

Zapis klienta w prostym trybie nie usuwa własnego CSS ani ręcznie ustawionych kolorów.

## Zachowanie

- Kopia zachowuje dekoracje, fonty i układ motywu bazowego.
- Pozostałe kolory i tryb ciemny wyliczają się z kilku wybranych.
- Font wybiera się z tych, które aplikacja już hostuje.
- Podgląd niezapisanych zmian widzi tylko edytujący (jak dziś przy gotowych motywach). Zapis aktywnego
  motywu publikuje od razu i czyści cache stron publicznych.
- Aktywnego motywu nie można usunąć. Gotowych motywów nie można edytować.
- Własny CSS działa tylko poza panelem administracyjnym, ma limit rozmiaru, nie może używać `url()` ani
  `@import`. Jest w osobnym elemencie stylu, wyłączanym w panelu, zgodnie z CSP (bez `unsafe-inline`). To zwykły CSS; klasy Tailwind z panelu nie działają, bo powstają przy buildzie.
  Stabilne punkty zaczepienia to atrybuty `data-slot`.

## Podejścia

| | Opis | Ocena |
|---|---|---|
| **A (wybrane)** | Motyw w bazie jako nadpisania motywu z kodu, ten sam generator CSS i walidator | Małe, dekoracje i aktualizacje startera działają dalej |
| B | Motyw w bazie jako pełna, samodzielna kopia tokenów | Nowe tokeny startera nie docierają do kopii |
| C | Samo pole CSS w ustawieniach | Najmniej kodu, ale klient nie ma czego kliknąć |

## Do zatwierdzenia

1. **Schemat:** jedna nowa tabela `custom_themes` (slug, nazwa, motyw bazowy, proste ustawienia,
   nadpisania tokenów, własny CSS, autor, daty). `site_settings.theme` bez zmian. Migracja addytywna;
   po cofnięciu kodu strona wraca do `APP_THEME` lub `studio`.
2. **Dostęp:** proste edytowanie jak pozostałe ustawienia strony. Pełny tryb to nowe uprawnienie
   `themes.advanced`, którego **nie ma żadna rola** (także admin); nadaje je komenda artisan konkretnemu
   kontu. Bez nowej roli. Odrzucone: rola „developer” (zmienia zarządzanie użytkownikami) i lista
   e-maili w env (uprawnienie poza systemem uprawnień).
3. **Design system:** dwa nowe prymitywy, pole koloru i pole kodu. Kolor: prosty i pełny tryb. Kod:
   własny CSS w motywie; drugiego miejsca dziś nie ma, to wyjątek od reguły dwóch użyć.

## Etapy

1. Tabela, motywy z bazy w rejestrze, prosty edytor z kontrastem i podglądem.
2. Pełny tryb, uprawnienie i własny CSS.

## Poza zakresem

Asystent AI tworzący motyw z opisu (następny krok po etapie 2), wgrywanie własnych fontów, import
i eksport motywów, harmonogram sezonowy, motyw panelu.

Plan: [M3](../plans/2026-12-22-m3-custom-themes-plan.md), po [M1 menu](../plans/2026-12-22-m1-admin-menu-plan.md)
i [M2 role](../plans/2026-12-22-m2-roles-plan.md).

## Zostawione wykonawcy

Sposób wyliczania palety, kształt ekranu, sposób dostarczenia CSS w ramach CSP.
