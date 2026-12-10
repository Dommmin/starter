# Źródło zapytania i przypomnienie o zapytaniu bez odpowiedzi

Data: 2026-12-10. Status: **zaakceptowany 2026-12-10** (migracja, piąte zdarzenie w dzwonku, zbieranie źródła).

Baza: `develop` po PR #202 (dzwonek w panelu, web push).

## Cel

1. Właściciel strony widzi, skąd przyszło zapytanie, i dostaje to w raporcie tygodniowym. To dowód, że
   strona pracuje.
2. Zapytanie nie ginie: jeśli nikt się nim nie zajął, przychodzi przypomnienie.

Poza zakresem: wysyłanie odpowiedzi z panelu, śledzenie odwiedzających bez zapytania, wykresy
i lejki, historia wielu wizyt, geolokalizacja, zmiana payloadu webhooka.

## Część 1: źródło zapytania

### Warianty

| Wariant | Plusy | Minusy |
| --- | --- | --- |
| **A. Przeglądarka pamięta wejście w zmiennej JS i dołącza je do formularza** (wybrany) | bez ciasteczek i storage, działa przy nawigacji Inertia | ginie po przeładowaniu strony lub w nowej karcie |
| B. Serwer zapisuje wejście w sesji | przeżywa przeładowanie | zbiera dane o każdym odwiedzającym, także bez zapytania; trudniej uzasadnić bez zgody |
| C. Tylko Plausible | zero kodu | wymaga zgody analitycznej i nie wiąże źródła z konkretnym zapytaniem |

### Co zapisujemy

| Kolumna w `contact_messages` | Przykład | Reguła |
| --- | --- | --- |
| `source_page` | `/uslugi/remonty` | ścieżka strony z formularzem, bez query |
| `source_landing` | `/blog/ile-kosztuje-remont` | pierwsza strona wizyty, bez query |
| `source_referrer` | `google.com` | sam host; własna domena = brak |
| `source_utm_source`, `source_utm_medium`, `source_utm_campaign` | `facebook`, `cpc`, `wiosna` | do 100 znaków |

Wszystkie nullable. Dane pochodzą od klienta, więc są niezaufane: walidacja długości i znaków,
a błędna wartość jest **pomijana**, nigdy nie odrzuca zgłoszenia.

Kanał liczony przy odczycie (bez kolumny), w tej kolejności: kampania (jest UTM), wyszukiwarka,
media społecznościowe (zamknięta lista hostów), inna strona, wejście bezpośrednie. Stare
wiadomości mają „brak danych”.

### Gdzie widać

- Szczegóły wiadomości: blok „Skąd przyszło” (kanał, strona wejścia, strona formularza, kampania).
- Eksport CSV: nowe kolumny przez `CsvCell`.
- Raport tygodniowy: liczby per kanał i 5 stron, z których przyszło najwięcej zapytań. Surowe UTM
  i hosty nie trafiają do maila; ścieżki przechodzą tę samą regułę co ścieżki 404.

### Prywatność

Nic nie jest zapisywane na urządzeniu i nic nie trafia na serwer bez wysłania formularza. Dane
znikają razem z wiadomością (`contact:prune`). Do szablonu polityki prywatności dochodzi jedno
zdanie. Istniejące strony prawne klientów trzeba uzupełnić ręcznie.

## Część 2: przypomnienie

### Reguła

Wiadomość kwalifikuje się, gdy `lead_status = new`, jest starsza niż ustawiony próg i nie ma
`reminded_at`. Każda wiadomość dostaje **jedno** przypomnienie.

### Działanie

- Komenda `contact:remind-unanswered`, harmonogram: dni robocze o 8:50.
- E-mail: jeden zbiorczy na przebieg, do tych samych odbiorców co dane zapytanie, z linkami do
  panelu. Bez imion, adresów i treści.
- Dzwonek: nowy `PanelNotificationKind::ContactUnanswered`, uprawnienie `ContactMessagesView`.
- Próg w ustawieniach strony: wyłączone / 24 h (domyślnie) / 48 h / 72 h.
- Migracja ustawia `reminded_at` istniejącym wiadomościom, żeby po wdrożeniu nie przyszła lawina.
- `reminded_at` zapisywane po udanej wysyłce; błąd poczty = ponowienie następnego dnia.

### Ograniczenie

Kto odpisuje ze swojej skrzynki, musi jeszcze zmienić status w panelu, inaczej dostanie
przypomnienie, choć odpowiedział. Dlatego mail prowadzi wprost do wiadomości i prosi o oznaczenie,
a przypomnienie przychodzi tylko raz.

## Migracja

Addytywna: 6 kolumn `source_*` i `reminded_at` w `contact_messages`, 1 kolumna progu
w `site_settings`.

## Wymagane zgody

- migracja (jak wyżej),
- nowe zdarzenie w dzwonku (zgoda z 2026-12-10 obejmowała cztery),
- zbieranie danych o źródle zapytania.

## Testy w ramach PR

- zgłoszenie z błędnym źródłem zapisuje się bez tych pól,
- klasyfikacja kanału,
- przypomnienie wychodzi raz; nie wychodzi dla obsłużonych, świeżych i przy wyłączonym ustawieniu,
- konto bez uprawnienia nie dostaje wpisu w dzwonku,
- mail i raport nie zawierają danych osobowych ani surowych UTM.

## Podział

Dwa PR-y, każdy od świeżego `develop`: najpierw źródło, potem przypomnienie. Szacunkowo po pół do
jednego dnia.
