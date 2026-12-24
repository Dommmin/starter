# Motyw strony z opisu (asystent AI) — projekt

Data: 2026-12-23. Status: **podejście A i zgody (koszt AI, wysyłanie opisu
do dostawcy, funkcja domyślnie włączona) zaakceptowane przez właściciela 2026-12-23.** Bez kodu.
Plan: [wdrożenie](../plans/2026-12-23-ai-theme-from-description-plan.md).
Stan sprawdzony na `origin/develop` (`6e72e4a6`), przez czytanie kodu; niczego nie uruchamiano.
Poprzedni krok: [własne motywy](2026-12-22-custom-themes-design.md) (na `develop`).

## Po co

Klient wie, że strona ma być „ciepła, dla piekarni”, ale nie wie, jaki kolor wpisać. AI zamienia opis
na punkt startowy w edytorze motywów, a klient poprawia go i sam decyduje o zapisie. Porażką byłby
motyw opublikowany bez człowieka, nieczytelny tekst albo AI, które omija ograniczenia edytora.

## Jak to wygląda dla klienta

1. **Motywy → Zaproponuj z opisu.** Okno z jednym polem (do 500 znaków) i przyciskiem.
2. Po kilku sekundach otwiera się zwykły edytor nowego motywu z wypełnioną nazwą, kolorami, fontami,
   zaokrągleniami i dekoracją. Nic nie jest jeszcze zapisane w bazie.
3. Klient ogląda próbkę obok formularza albo **stronę w podglądzie** (widzi ją tylko on), zmienia, co chce.
4. **Zapisz** tworzy motyw na liście. Odwiedzający nadal widzą stary.
5. Wybór motywu w **Ustawieniach strony** publikuje go, tak jak dziś.

Człowiek akceptuje więc dwa razy: zapis i publikację. Wycofanie: przed zapisem zakończyć podgląd, po
zapisie usunąć motyw, po publikacji wybrać poprzedni.

## Co jest dziś

| Element | Stan | Znaczenie |
|---|---|---|
| Paleta | `ThemePalette` wylicza z trzech kolorów resztę i tryb ciemny | AI podaje tylko trzy kolory |
| Kontrast | `ThemeReadability` mierzy oba tryby; `SaveCustomTheme` blokuje zapis klienta | ta sama blokada bez zmian |
| Szkic motywu | `ThemeDraft` w sesji: wypełnia formularz i pokazuje stronę tylko autorowi | gotowe miejsce na propozycję AI |
| Zestawy zmian czatu | obsługują strony, artykuły, usługi, FAQ, menu, sekcje i wybrane ustawienia; motywu nie (`ChangeRecorder`, `PublishChangeSet`), a narzędzie ustawień odmawia jego zmiany | motyw w czacie to osobna rozbudowa |
| Pojedyncze sugestie AI | `RunAssistantPrompt`: wspólny budżet, limit na minutę, audyt bez treści | gotowa droga wywołania |

## Podejścia

| | Opis | Zalety | Wady |
|---|---|---|---|
| **A. Propozycja w edytorze motywów (rekomendowane)** | Jedno wywołanie AI, wynik trafia do edytora jako szkic | Istniejący podgląd, kontrast, zapis i uprawnienia; bez migracji; najtańsze; działa bez kolejki Redis | Poprawki słowami to nowy opis, nie rozmowa |
| B. Narzędzie w czacie i zestaw zmian | Czat zapisuje motyw w zestawie z publikacją i cofaniem | Jedna rozmowa o treści i wyglądzie | Nowy typ rekordu w zapisie, publikacji, odrzucaniu, cofaniu i karcie zestawu; trzeba ustalić, czy publikacja zestawu włącza motyw; czat wymaga Redis i prawa tworzenia stron lub artykułów, a wiadomość zużywa ok. 45–55 tys. tokenów |
| C. Gotowe palety według branży, bez AI | Klient wybiera „piekarnia”, „kancelaria” itd. | Zero kosztów, przewidywalny wynik | Nie rozumie opisu, a listę trzeba projektować i utrzymywać |

Rekomendacja: **A**. Daje cały efekt z pomysłu i nie buduje drugiego mechanizmu szkicu. B można dodać
później, gdy klienci będą prosić o motyw w czacie; wspólny byłby agent i sprawdzanie wyniku.

## Zasady

**Co podaje AI.** Nazwę (do 80 znaków, w języku panelu), motyw bazowy, trzy kolory `#rrggbb` oraz
opcjonalnie font nagłówków, font tekstu, zaokrąglenia i dekorację z tych samych zamkniętych list co
edytor. Pominięte pole znaczy „jak w motywie bazowym”.

**Czego nie poda.** Własnego CSS ani ręcznych kolorów: nie ma ich w schemacie odpowiedzi, a serwer
i tak przyjmuje tylko pola prostego trybu, także od konta z `themes.advanced`.

**Motyw bazowy tylko z kodu** (`ThemeRegistry`), nigdy inny własny motyw. Kopia własnego motywu
przejmuje jego CSS i ręczne kolory, więc propozycja AI niosłaby cudze ustawienia zaawansowane.

**Tylko nowe motywy.** AI nie zmienia istniejącego, bo zapis aktywnego motywu publikuje od razu.

**Sprawdzenie wyniku.** Te same reguły co w formularzu. Zły motyw bazowy lub kolor odrzuca całą
propozycję z komunikatem „spróbuj ponownie”; zła wartość pola opcjonalnego spada do „jak w bazie”.

**Kontrast.** Gdy tekst jest za słaby na tle, serwer przesuwa jego jasność istniejącym
`Color::towards()`. Potem mierzy `ThemeReadability`. Jeśli coś nadal nie przechodzi (np. tło o średniej
jasności), propozycja i tak się otwiera, edytor pokazuje przyczynę, a zapis jest zablokowany jak dziś.
Bez drugiego wywołania AI: podwoiłoby koszt i czas żądania.

**Prośba o ciemną stronę.** Trzy kolory opisują tryb jasny, a ciemny wylicza się sam. Ciemnego tła w
trybie jasnym blokada kontrastu nie przepuści (stałe kolory komunikatów są na nim za ciemne), więc AI
ma wtedy dać jasne tło i głęboki kolor główny. Okno mówi, że tryb ciemny powstaje automatycznie.

**Uprawnienia.** Dokładnie jak tworzenie motywu: `CustomThemePolicy::create`, czyli
`site_settings.update`. Kto go nie ma, nie widzi przycisku i dostaje 403.

**Dostępność.** Nowa funkcja `theme` w `AssistantFeature` z przełącznikiem `AI_FEATURE_THEME`
(domyślnie włączona, ale działa tylko przy włączonym asystencie i ustawionym kluczu). Bez tego
przycisk jest ukryty, a adres zwraca 404.

**Prywatność.** Do dostawcy trafia opis oraz nazwy i opisy motywów bazowych. Okno prosi, by nie
wpisywać danych osobowych. Audyt zapisuje funkcję, model i liczbę tokenów, bez opisu.

**Błędy.** Wyczerpany budżet, awaria dostawcy i limit na minutę: komunikat w oknie, opis zostaje,
dotychczasowy szkic w sesji bez zmian.

**Skutek uboczny szkicu.** Sesja trzyma jeden szkic motywu. Udana propozycja zastępuje poprzedni
i włącza podgląd strony tej osobie, jak dzisiejsze „zobacz na stronie”. Okno o tym uprzedza.

## Zgody

| Obszar | Potrzebne? |
|---|---|
| Koszt AI i wysyłanie opisu do dostawcy | **Tak.** Jedno wywołanie na kliknięcie. Szacunek: ok. 1,5–2 tys. tokenów, poniżej 0,001 USD według cennika Haiku 5.5 zapisanego w [teście modeli](https://github.com/Dommmin/starter/blob/develop/docs/superpowers/plans/2026-12-19-p4-model-comparison-plan.md) (0,10 / 0,50 USD za mln). Inny model kosztuje inaczej. Wspólny budżet miesięczny bez zmian |
| Nowa funkcja domyślnie włączona | **Tak**, razem z powyższym |
| Uprawnienia i role | Nie, używa istniejącego |
| Migracje | Nie |
| Zależności | Nie |
| Design system | Nie przewiduję; okno, pole tekstowe i przycisk już są |

Podejście B wymagałoby dodatkowo decyzji o publikacji motywu z zestawu; migracji raczej nie, bo typ
rekordu w `change_entries` jest zwykłym tekstem.

## Testy

**Backend (Pest, sztuczne odpowiedzi AI, bez prawdziwych wywołań):**

- opis daje szkic nowego motywu w sesji; w `custom_themes` i ustawieniach strony nic się nie zmienia;
- konto bez `site_settings.update` dostaje 403, a wyłączona funkcja lub brak klucza 404; AI nie jest wołane;
- CSS, ręczne kolory i nieznane pola w odpowiedzi nie trafiają do szkicu, także u konta z `themes.advanced`;
- własny motyw jako baza i zły kolor odrzucają propozycję, a poprzedni szkic zostaje;
- słaby tekst jest poprawiany; nienaprawialne tło otwiera się z ostrzeżeniem, a zapis jest odrzucony;
- audyt ma funkcję, model i tokeny bez opisu; wyczerpany budżet nie woła AI.

**Frontend:** okno (pusty opis, ładowanie, błąd zachowuje opis, klawiatura i fokus) oraz przycisk
widoczny tylko przy dostępnej funkcji.

**E2E:** jedna ścieżka ze sztucznym modelem: opis → edytor → zapis → strona publiczna bez zmian.

**Ręcznie, po osobnej zgodzie na wydatek:** ok. 10 opisów na prawdziwym modelu (piekarnia, kancelaria,
żłobek, warsztat itd.), oba tryby; ocena trafności i odsetka propozycji gotowych do zapisu.
Szacunek przy Haiku: kilka groszy.

## Zakres

Jeden PR od `develop`: agent, endpoint, okno na liście motywów, tłumaczenia panelu, testy i akapit w
`docs/panel/README.md`.

Poza zakresem: motyw w czacie (B), poprawianie istniejącego motywu przez AI, kolory ze zdjęcia lub
logo, kilka propozycji naraz, nowe fonty, automatyczne włączanie motywu.

## Zostawione wykonawcy

Treść instrukcji dla modelu, kształt klas i sposób współdzielenia reguł z `ValidatesThemeSettings`
(dziś to cecha klas żądań HTTP).
