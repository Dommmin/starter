# Decyzje i blokady: porównanie dat publikacji bloga

## Decyzje

- Praca na `feature/blog-dates` od `aaa13297`. Plan wspomina `853be265`; do użycia przyjęto commit
  wskazany w zleceniu, tożsamy z `origin/feature/blog-dates`.
- Izolacja: sesja zdalna to osobny, jednorazowy klon, więc osobny worktree nie był tworzony.
  `make env` utworzył lokalny `.env` z `.env.example` (bez odczytu i bez commitu).
- Hook `guard-bash` blokuje edycję `.env`, więc wartości izolacji (`COMPOSE_PROJECT_NAME=starter-blog-dates`,
  `APP_PORT=18311`, `VITE_PORT=15311`, `MAILPIT_PORT=18031`) przekazywane są zmiennymi środowiskowymi
  powłoki, które Compose stosuje przed `.env`. `APP_URL` i `DB_DATABASE` zostają domyślne
  (baza i tak jest w osobnym projekcie Compose). Hooka nie obchodzono.
- Docker daemon nie działał; uruchomiono lokalnie `dockerd` na polecenie właściciela.

## Blokady

- **B1: brak możliwości zbudowania obrazu aplikacji.** `make setup` kończy się na `docker compose build app`:
  `apt-get update` w buildzie nie rozwiązuje `deb.debian.org` (host spoza allowlisty sieci sesji;
  pakiety `git`, `unzip`, `gosu`, `python3`, `libpq-dev`, `libicu-dev` itd. niedostępne).
  Bez obrazu nie działają `make test`, `make composer` (Pint, PHPStan, `lint:check`) ani `make check`.
- Nie uruchamiano PHP/Composera na hoście (zakaz z AGENTS.md i planu). Nie zmieniano Dockerfile ani sieci.
- Żaden etap planu nie został zaimplementowany; nic nie wypchnięto.

## Do odblokowania

Zezwolić w sieci środowiska na `deb.debian.org` i `security.debian.org` (oraz mirror dla `pecl`:
`pecl.php.net`), albo dostarczyć gotowy obraz `starter-blog-dates-runtime`. Potem wznowić od etapu 1.
