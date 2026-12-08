# Motywy strony publicznej — projekt

Data: 2026-12-08. Status: **zaakceptowany przez właściciela (2026-12-08)** razem z kolumną `site_settings.theme`.

## Po co

Wygląd startera (domyślny i trzy kierunki) właściciel ocenia jako brzydki, motywy z bloga jako
ładne. Cel: przenieść motywy bloga i mechanizm, w którym kolejny motyw to jedna klasa i opcjonalny
plik CSS. Porażką byłby motyw z nieczytelnym kontrastem, dekoracja psująca się po zmianie klas albo
wolniejsza strona publiczna.

## Podejścia

| | Opis | Ocena |
|---|---|---|
| **A (wybrane)** | Mechanizm z bloga (klasa na motyw, rejestr, walidator, CSS generowany z tokenów, przełącznik z podglądem) na tokenach startera | Nowy motyw bez nowego builda tokenów; klient przełącza sam |
| B | Przepisać motywy jako kolejne `[data-direction]` w `app.css` | Mniej kodu, ale zmiana tylko przez env i deploy, wszystko w jednym pliku |
| C | Edytor kolorów w panelu | Klient łatwo psuje kontrast; poza zakresem |

Decyzja właściciela z 2026-12-08: motywy **zastępują** kierunki (`APP_DIRECTION`) i wybór akcentu
(`APP_ACCENT`, ustawienie w panelu). Zmienia to wcześniejsze odłożenie motywów sezonowych w planie 20.

## Zachowanie

- Motywy: `studio` (domyślny, wygląd bazowy bloga), `ocean`, `purple`, `holiday`.
- Motyw = klasa w `app/Themes`: nazwa, tokeny light i dark, fonty, kompozycja, efekt.
- Tokeny mają nazwy startera (także `surface-*`, `status-*`, `brand-*`). Czego motyw nie ustawia,
  zostaje z domyślnych. Walidator odrzuca nieznany token i wartość mogącą wyjść poza blok CSS.
- Wybór w **Ustawienia strony**: karty z próbką light i dark, **Podgląd** (tylko dla
  administratora, w jego sesji) i zapis. Env `APP_THEME` działa, gdy w panelu nic nie wybrano.
- Motyw dotyczy strony publicznej, logowania i konta. Panel administracyjny zachowuje swój wygląd.
- Dekoracje (nagłówek, tytuł strony, stopka, logo) w CSS motywu, przypięte do stałych atrybutów
  `data-slot` w prymitywach, nigdy do klas Tailwind.
- Efekty (bąbelki, śnieg, światełka, szron, zorza) ładowane leniwie, tylko dla motywu, który je ma;
  wyłączone przy `prefers-reduced-motion` i przy ograniczonych animacjach z menu dostępności.
- Fonty hostowane lokalnie; pobierane tylko te z aktywnego motywu.
- Test w CI mierzy kontrast AA każdej pary tekst/tło każdego motywu, w light i dark. Kolory z bloga,
  które go nie przejdą, zostaną skorygowane; różnice wypiszę w PR.

## Moje rozstrzygnięcia (do sprawdzenia)

1. **Układy z kierunków zostają** jako właściwość motywu (`default`, `editorial`, `industrial`,
   `professional`): np. pełnoekranowe zdjęcie w hero. Motywy z bloga używają `default`. Same trzy
   kierunki jako wygląd znikają.
2. **Wybór typografii w panelu znika**; fonty należą do motywu.
3. Panel przestaje brać akcent ze strony.
4. Dostęp do zmiany motywu jak do pozostałych ustawień strony (bez nowych uprawnień).

## Dane i skutki

- Migracja: jedna nowa kolumna `site_settings.theme` (nullable string). Kolumny akcentu i typografii
  zostają nieużywane i znikną w osobnym wydaniu (rollback kodu nadal działa).
- **Istniejące wdrożenia zmienią wygląd** na `studio` po deployu, także te z akcentem lub
  kierunkiem. `APP_ACCENT` i `APP_DIRECTION` przestają działać.
- Bez nowych zależności.

## Poza zakresem

Edytor motywów w panelu, harmonogram motywów sezonowych, osobny motyw dla panelu.
