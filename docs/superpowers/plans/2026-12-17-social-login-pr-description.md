feat(auth): add Google and GitHub social login

## Co i dlaczego

Opcjonalne logowanie przez Google i GitHub, domyślnie wyłączone (`MODULE_SOCIAL_LOGIN=false`).
Potrzebne w starterze i w blogu (stary blog miał własną, niebezpieczną wersję: konto wiązane po
samym e-mailu, tokeny jawnym tekstem). Facebook świadomie pominięty (niezweryfikowane e-maile).

## Reguły bezpieczeństwa (`ResolveSocialUser`)

- Konto powstaje lub loguje tylko przy **potwierdzonym** e-mailu od dostawcy
  (Google: `email_verified`; GitHub: tylko gdy skonfigurowany zakres `user:email`).
- E-mail zgodny z istniejącym kontem **nie łączy** kont: wynik „zaloguj się hasłem”, także dla admina.
- Zamknięta rejestracja (`APP_REGISTRATION_ENABLED=false`) blokuje też nowe konta przez social.
- Podpięcie/odłączenie dostawcy wymaga świeżego potwierdzenia hasła (`password.confirm`),
  sprawdzanego na starcie i w callbacku.
- Konto z 2FA przechodzi przez zwykłe wyzwanie 2FA.
- Nowe konto: losowe, nieznane hasło, zweryfikowany e-mail, brak ról panelu. Brak tokenów dostawcy w bazie.

## Zmiany

- Zależność `laravel/socialite` ^5.33 (+ `firebase/php-jwt`, `league/oauth1-client`, `phpseclib/phpseclib`).
- Migracja `social_identities` (unikalne `(provider, provider_user_id)` i `(user_id, provider)`, kaskada).
- Trasy `/auth/{provider}` i `/auth/{provider}/callback` (adresy zwrotne bez prefiksu języka),
  `DELETE /settings/social/{provider}`.
- UI: `ProviderMark`, `Button fullPage` (propozycja DS zaakceptowana), przyciski „Kontynuuj z …”
  na logowaniu i rejestracji, „Połączone konta” w profilu. Teksty PL/EN/DE.
- Znaki marek w `public/images/brands/` (Google: oficjalny `g-logo.png`, GitHub: Octicons, MIT).
- `boost.json` i katalogi skilli: skutek uboczny `composer require` (Boost).

## Weryfikacja

- `make check` zielony po zadaniu 5 (testy PHP, frontend, bramka i18n, PHPStan, `ui-contract`).
  Po commicie testu zadania 6 (`20998aef`) pełnego `make check` nie uruchamiano.
- Testy: konfiguracja, tożsamości (także MySQL), `ResolveSocialUser`, przepływ i bramka hasła,
  ustawienia, komentarze kont social.

## Nie sprawdzone / dla człowieka

- Wygląd przycisków w przeglądarce (jasny/ciemny motyw, mobile) i prawdziwy obieg OAuth.
- Licencje trzech pakietów pośrednich Socialite.
- Aktualne zasady użycia znaków Google i GitHub.
- Aplikacje OAuth u dostawców i sekrety `GOOGLE_*`, `GITHUB_*` w `.env` serwera.
- Opcjonalne powiadomienie e-mail o podpięciu dostawcy: nie zrobione.

## Wdrożenie

Moduł wyłączony do czasu ustawienia `MODULE_SOCIAL_LOGIN=true` i sekretów. Migracja jest addytywna
(nowa tabela). Cofnięcie: `social_identities` można usunąć bez wpływu na `users`.
