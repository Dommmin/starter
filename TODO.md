# TODO

## Dostęp do panelu administracyjnego

- [x] Zastąpić tymczasowe `User::isAdmin()` zwracające zawsze `true` polityką
  opartą na rolach lub uprawnieniach (2026-12-07: `spatie/laravel-permission`,
  `User::hasPermission()`, ADR-024 w `docs/foundation/02-security-and-access.md`).
- [x] Dodać testy dostępu administratora i zwykłego użytkownika (403 dla
  nieuprawnionego) do panelu `/admin` (`tests/Feature/Admin/AdminRoleAccessTest.php`).
- [x] Usunąć komentarz `@todo` z modelu `User` po wdrożeniu polityki.
