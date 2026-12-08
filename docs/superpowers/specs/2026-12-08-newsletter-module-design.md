# Moduł newslettera (faza 1.5) — projekt

Data: 2026-12-08. Status: **zaakceptowany przez właściciela (2026-12-08)** razem ze zmianami w bazie
i uprawnieniami. Kierunek: [plan 20](../../foundation/20-starter-modules-and-blog-migration.md), 1.5.

## Po co

Blog ma własną listę subskrybentów, potwierdzenia, wypisywanie, mail o nowym wpisie i plik
w prezencie. Starter tylko przekazuje adres do MailerLite. Porażką byłoby wysłanie maili komuś bez
potwierdzenia, drugi raz ten sam newsletter albo ujawnienie, czy adres jest na liście.

## Podejścia

| | Opis | Ocena |
|---|---|---|
| **A (wybrane)** | Własna lista, MailerLite jako opcjonalna synchronizacja | Parytet z blogiem, import 1:1, działa bez dostawcy |
| B | MailerLite jako źródło prawdy | Brak listy, importu i panelu |

## Zachowanie

- `MODULE_NEWSLETTER`, domyślnie wyłączony. Wyłączony: stopka działa jak dotąd (przekazanie do
  MailerLite, gdy jest klucz), nowe trasy i panel nie istnieją.
- Zapis: status `pending`, mail z linkiem potwierdzającym (podpisany, ważny 7 dni). Odpowiedź zawsze
  taka sama. Ponowny zapis `pending` wysyła mail najwyżej raz na 10 minut.
- Link otwiera stronę z przyciskiem; sam GET niczego nie zmienia (skanery poczty klikają linki).
- Po potwierdzeniu: `active`, mail powitalny z linkiem wypisania i, gdy ustawiony, linkiem do pliku
  z biblioteki mediów (podpisany, ważny 7 dni, tylko dla aktywnych, tylko plik po skanie).
- Wypisanie: podpisany link bez terminu, przycisk oraz nagłówki `List-Unsubscribe` (one-click).
- Nowy artykuł: administrator wysyła przyciskiem, osobno dla języka, tylko opublikowane i tylko raz.
  Dostają `active` w tym języku.
- MailerLite (klucz w panelu, inaczej z env): potwierdzenie i wypisanie są synchronizowane w kolejce;
  webhook `unsubscribed`/`bounced`/`spam_reported` wypisuje lokalnie, po sprawdzeniu `Signature`.
- Panel (tylko admin): lista, usuwanie, eksport CSV, ustawienia z kluczami szyfrowanymi.
- Niepotwierdzone zapisy starsze niż 30 dni są usuwane.
- Bez tagów (wystarczy `source`), bez adresów IP (data zgody).

## Dane i uprawnienia

`newsletter_subscribers` (email unikalny, locale, status, source, consented_at, confirmed_at,
unsubscribed_at), `newsletter_settings` (singleton: klucz API i sekret webhooka szyfrowane, id grupy,
plik w prezencie), `article_translations.newsletter_sent_at`. Uprawnienia `newsletter.view_any`,
`newsletter.delete`, `newsletter.export`, `newsletter.update`, `newsletter.send` tylko dla admina.

## Poza zakresem

Edytor kampanii, segmenty, statystyki otwarć, import z bloga (faza 2).
