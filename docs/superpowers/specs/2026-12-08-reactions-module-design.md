# Moduł reakcji (faza 1.4) — projekt

Data: 2026-12-08. Status: **zaakceptowany przez właściciela (2026-12-08), razem z tabelą `reactions`**.
Kierunek: [plan 20](../../foundation/20-starter-modules-and-blog-migration.md), sekcja 1.4.

## Po co i zakres

Czytelnik ocenia artykuł lub komentarz (👍/👎). Blog nie ma polubień, więc nie ma importu.

Poza zakresem: ekran w panelu, powiadomienia, głosy gości, sortowanie po ocenach, lista głosujących.
Porażką byłoby ujawnienie, kto jak głosował, albo możliwość podbijania licznika.

## Podejścia

| | Opis | Ocena |
|---|---|---|
| **A (wybrane)** | Jedna tabela polimorficzna, liczniki agregatem | Jeden kod dla dwóch obiektów, nic do synchronizowania |
| B | Osobne tabele dla artykułów i komentarzy | Dubluje reguły i testy |
| C | Kolumny z licznikami | Synchronizacja bez zysku przy tej skali |

## Zachowanie

- Głosują zalogowani ze zweryfikowanym adresem. Gość widzi liczniki i link do logowania.
- Jeden głos na osobę na obiekt: ponowne kliknięcie cofa, przeciwne zmienia.
- Artykuł ma jeden licznik wspólny dla wszystkich języków.
- Głosować można tylko na to, co publicznie widać: opublikowany artykuł, zatwierdzony i nieusunięty
  komentarz. Reszta odpowiada 404 i nic nie zmienia.
- `MODULE_REACTIONS`, domyślnie wyłączony; niezależny od komentarzy (reakcje przy komentarzach
  wymagają obu). Wyłączony: brak tras i UI, dane zostają. Rejestracja wyłączona: ostrzeżenie
  w `ops:doctor`, jak przy komentarzach.
- Usunięcie konta (obiema drogami) usuwa głosy; usunięcie komentarza lub trwałe usunięcie artykułu
  usuwa głosy na nim.
- Limit żądań na konto. Interfejs zmienia licznik od razu i cofa przy błędzie.

## Dane

`reactions`: `user_id` (FK, cascade), `reactable_type`, `reactable_id`, `value` (+1/−1), znaczniki
czasu; unikalne (`user_id`, `reactable_type`, `reactable_id`), indeks (`reactable_type`,
`reactable_id`). Istniejących tabel i uprawnień nie zmieniamy.

## Testy

Odmowy (gość, niezweryfikowany, wyłączony moduł, niewidoczny obiekt) bez zmian w danych; dodanie,
zmiana, cofnięcie; brak tożsamości głosujących w propsach; sprzątanie po usunięciu.
