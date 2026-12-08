# Motywy — plan

Projekt: [2026-12-08-themes-design.md](../specs/2026-12-08-themes-design.md). Wykonanie w jednej sesji.

1. **Rdzeń:** `app/Themes` (`Theme`, `ThemeRegistry`, `ThemeValidator`, `ThemeStylesheet`, 4 motywy);
   `studio` = wartości `:root`/`.dark` w `app.css`. Bloki motywu mają selektor
   `html[data-theme=x]:where(:not([data-surface=admin]))`, więc panel i tryb wysokiego kontrastu wygrywają.
2. **Wybór:** kolumna `site_settings.theme`; kolejność: podgląd w sesji → panel → `APP_THEME` →
   `studio`. Slug motywu w wersji assetów Inertia wymusza pełne przeładowanie po zmianie.
3. **Usunięcia:** `AccentColor`, `TypographyPreset`, `APP_ACCENT`, `APP_DIRECTION`, ich pola w panelu
   i testy; `VisualDirection` zostaje jako układ motywu.
4. **Front:** haki `data-slot`, arkusze `resources/css/themes/*.css` jako osobne wejścia Vite
   (ładowany tylko aktywny), leniwe efekty, wybór motywu z próbkami light/dark i podglądem.
5. **Dowody:** test kontrastu każdego motywu, testy wyboru i podglądu, `make check`, ui-contract,
   budżet, vitest, e2e, MySQL, zrzuty ekranu każdego motywu.
