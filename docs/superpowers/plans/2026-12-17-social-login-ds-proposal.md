# Propozycja DS: przyciski logowania przez Google i GitHub

Status: **do akceptacji właściciela DS** (ADR-019, [reguły frontendu](../../../.claude/rules/frontend.md)).
Dotyczy zadania 5 [planu logowania przez social](2026-12-17-social-login-plan.md). Nic z tego nie jest
zaimplementowane. Stan startera: gałąź `feat/social-login-foundation` (backend gotowy, zadania 1–4).

## Problem

Strony logowania i rejestracji oraz ustawienia profilu potrzebują przycisku „Kontynuuj z Google/GitHub”.
Dziś nie da się go zbudować z publicznego API DS z dwóch powodów:

1. **Brak znaków marek.** `Icon` przyjmuje tylko `LucideIcon`, a `lucide-react` 1.x nie ma logo Google ani
   GitHuba. Logo to znak towarowy dostawcy o ustalonych kolorach i proporcjach.
2. **Przycisk nie umie nawigacji dokumentowej.** `Button` z `href` renderuje link Inertia (wizyta XHR).
   `/auth/{provider}` odpowiada przekierowaniem na zewnętrzną domenę, którego XHR nie obsłuży (CORS).
   Potrzebny jest zwykły `<a>` z pełnym przeładowaniem, tak jak już działa `download`.

## Czego NIE zmieniamy

- Żadnego nowego wariantu `Button`: używamy istniejącego `outline` (jak `PasskeyVerify`).
- Żadnego nowego tokenu koloru i żadnego `dark:`.
- Sekcja „Połączone konta” w profilu składa się z istniejących prymitywów (`FormSection`/lista jak w
  `security.tsx`), bez nowego API.

## Proponowane rozszerzenia (dwa)

### 1. Prymityw `ProviderMark`

```ts
type ProviderMarkProps = {
    provider: 'google' | 'github';
    size?: 'default' | 'lg';   // jak Icon: size-4 / size-5
    className?: never;
    style?: never;
};
```

- Czysto dekoracyjny (`aria-hidden`, pusty `alt`): nazwę niesie tekst przycisku.
- **Google:** `<img>` ze statycznego pliku SVG marki (kolory z pliku źródłowego, jednakowe w obu motywach).
- **GitHub:** maska CSS z pliku SVG wypełniana tokenem `text-foreground`, więc w ciemnym motywie sam
  przechodzi na jasny. Zero `dark:` i zero hex w TSX/CSS.
- Pliki marek leżą w `public/images/brands/` jako „źródłowe assety brandu”, które ADR-019 dopuszcza.
  Nie jest to inline SVG ani wyjątek od bramki `ui-contract`.

### 2. Prop `Button`: `fullPage`

```ts
// ButtonTarget, z href: renderuje <a> bez Inertia i bez prefetch, jak `download`.
fullPage?: boolean;   // tylko razem z `href`; wzajemnie wykluczające się z `external`
```

Powód: ścieżka `/auth/{provider}` musi być nawigacją dokumentową. Alternatywą jest `Inertia::location()`
w kontrolerze, ale zwykły link działa też bez JS i przy pierwszym renderze SSR.

## Kompozycja (bez nowego DS): `components/auth/social-login-buttons.tsx`

Wzorowana na `components/passkey-verify.tsx` (przycisk `outline` + separator „lub”):

```ts
type Props = {
    providers: { provider: 'google' | 'github'; url: string }[];  // z props Inertia, tylko włączeni
    intent: 'signIn' | 'signUp';  // „Zaloguj przez …” / „Zarejestruj przez …”; Google dopuszcza też „Kontynuuj z …”
};
```

Nic nie jest renderowane, gdy lista jest pusta (moduł wyłączony).

## Miejsca ponownego użycia (wymóg ≥ 2)

| Miejsce | Użycie |
| --- | --- |
| `pages/auth/login.tsx` | `SocialLoginButtons intent="signIn"` nad formularzem, po `PasskeyVerify` |
| `pages/auth/register.tsx` | `intent="signUp"`; ukryte przy zamkniętej rejestracji |
| `pages/settings/profile.tsx` | „Połączone konta”: `ProviderMark` obok nazwy dostawcy, `Button fullPage` do łączenia |
| `design-system/primitives/comment-section.tsx` | wezwanie „zaloguj się, aby komentować” (gdy moduł `comments` jest włączony) |

`fullPage` ma dodatkowe zastosowania poza tym tematem (każdy link, który musi opuścić SPA).

## Dostępność i motywy

- Nazwa dostępna = widoczny tekst („Kontynuuj z GitHub”), znak dekoracyjny. Cel dotyku ≥ 44 px (z `Button`).
- Fokus i stan `hover` z istniejącego `outline`. Przycisk jest linkiem, więc nie ma stanu `isPending`.
- Kontrast: sprawdzić znak Google na powierzchni `outline` w obu motywach; kolory znaku Google nie mogą być
  zmieniane przez motyw. Jeśli któryś motyw ma tło, na którym znak się gubi, wariantem awaryjnym jest
  neutralna płytka pod znakiem, jak w wytycznych dostawcy.

## Prawa do znaków

- Znak Google i znak GitHuba należy pobrać z oficjalnych stron wytycznych dostawców; nie mam zweryfikowanych
  zasad użycia (proporcje, minimalny odstęp, dozwolone tła). **Pobranie assetów i akceptacja zasad: człowiek.**
- Pliki w repozytorium wraz z adresem źródła i datą w komentarzu pliku `docs` (nie w TSX).

## Testy (testing.md)

- Typy: `ProviderMark` odrzuca `className`/`style`; `Button` odrzuca `fullPage` bez `href` i z `external`
  (negatywne fixtures `ui-contract`).
- Dostępność: przycisk ma nazwę „Kontynuuj z …”, znak jest dekoracyjny, `href` to zwykły `<a>` bez
  `data-inertia`.
- Motywy: w TSX/CSS brak hex i `dark:` (istniejąca bramka), pliki marek są jedynym miejscem kolorów.
- PHP: bez zmian; zachowanie backendu pokryte testami zadań 3–4.

## Decyzje do podjęcia

1. Akceptacja `ProviderMark` i propa `fullPage` (konkretne miejsca: tabela wyżej)?
2. Znak Google: kolorowy z pliku marki (zgodny z wytycznymi dostawcy, rekomendowane) czy monochromatyczny
   (spójny z GitHubem, ale niezgodny z wytycznymi Google)?
3. Tekst przycisku: „Kontynuuj z …” (jeden tekst na logowanie i rejestrację) czy osobne „Zaloguj przez …” /
   „Zarejestruj przez …”?

## Pobrane znaki (2026-12-17, zgoda właściciela)

- `public/images/brands/google.png`: oficjalny `g-logo.png` ze strony wytycznych Google
  (`https://developers.google.com/identity/branding-guidelines`, plik
  `https://developers.google.com/static/identity/images/g-logo.png`), tylko przeskalowany z 200×204 do 94×96
  (`sips -Z 96`), bez zmiany kolorów. Paczka `signin-assets.zip` zawiera tylko całe przyciski, więc nie była użyta.
- `public/images/brands/github.svg`: znak `mark-github` z Octicons (licencja MIT).
- Do sprawdzenia przez człowieka przed publikacją: aktualne zasady użycia obu znaków (minimalny odstęp, tła).
