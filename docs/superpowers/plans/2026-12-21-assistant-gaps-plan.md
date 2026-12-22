# Poprawki czatu po teście A2 — plan

> **Dla agentów:** wykonanie jak dotąd (superpowers:subagent-driven-development): implementer na zadanie, recenzent po każdym zadaniu, recenzja całej gałęzi na końcu. Kroki zaczynają od testu, który ma być czerwony.

**Cel:** usunąć braki czatu, które test A2 (Haiku, pełna strona) pokazał niezależnie od modelu.

**Architektura:** bez migracji, bez zmian uprawnień i bez nowych komponentów design systemu. Zmiany w narzędziach czatu (`app/Ai/Tools/Chat`), `app/Support/Assistant`, akcjach dziennika zmian i karcie zestawu.

**Spec:** `docs/superpowers/specs/2026-12-18-ai-assistant-chat-and-change-history-design.md`; wyniki: `docs/superpowers/plans/2026-12-19-p4-model-comparison-plan.md`, sekcja A2.

**Gałąź:** `feat/assistant-gaps` odcięta od `feat/assistant-site-tools` (HEAD `4f05b6b7`).

## Global Constraints

- Bez migracji. Bez `.env*`. Bez zmian ról, polityk i sekretów.
- UI tylko z istniejącego API design systemu (ADR-019). Brak potrzebnego komponentu = zatrzymać się i zgłosić, nie dodawać.
- AI nadal nie publikuje, nie usuwa i nie edytuje opublikowanych rekordów; publikuje człowiek.
- Teksty widoczne dla człowieka po polsku, tłumaczenia pl/en/de razem, test katalogu tłumaczeń przechodzi.
- Każda zmiana zachowania ma test; zmiana kodu zaczyna się od czerwonego testu.
- Po zmianach PHP: Pint; przed końcem `make check`, `make test-mysql`, `make test-pgsql`, `python3 -m unittest discover -s tests/ai` (zmieniana konfiguracja agentów: instrukcje).

## Review Focus

1. Pozycja menu wskazująca listę artykułów/usług nie może wymagać `page_id`; stara walidacja „dokładnie jeden cel” nadal chroni przed pustym lub podwójnym celem.
2. Ustawienia SEO i czyszczenie pól: wartość pusta czyści tylko pola z listy dozwolonych i tylko przy publikacji zestawu; konflikt z ręczną zmianą nadal blokuje.
3. Cofnięcie całego zestawu nie nadpisuje po cichu ręcznych zmian: konflikty są raportowane, reszta cofa się.
4. Cofnięcie zestawu nie zostawia na liście otwartych zestawów „Cofnięcie” bez treści.
5. Instrukcje nie mogą skłaniać modelu do kwestionowania stanu zestawów, który system zna dokładnie.

---

### Task 1: menu wskazuje listy (artykułów, usług, projektów)

**Przyczyna (A2):** `SaveMenuItemDraftTool` przyjmuje tylko `page_id`, `article_id` albo `url` (`app/Ai/Tools/Chat/SaveMenuItemDraftTool.php`, schemat i `create()`), choć `MenuItemType` ma `ArticleIndex`, `ServiceIndex`, `ProjectIndex`. Model zrobił więc stronę „Blog” bez artykułów.

**Files:** Modify `app/Ai/Tools/Chat/SaveMenuItemDraftTool.php`, `app/Support/Assistant/ChatPlaybooks.php`; Test `tests/Feature/Assistant/SaveMenuItemDraftToolTest.php`.

**Interfaces:** nowy argument `list` (enum `articles|services|projects`); dokładnie jeden z `page_id`, `article_id`, `url`, `list`. Mapowanie: `articles → MenuItemType::ArticleIndex`, `services → ServiceIndex`, `projects → ProjectIndex`.

- [ ] Testy: `list=articles` tworzy ukrytą pozycję typu `article_index` bez `page_id`; dwa cele naraz oraz brak celu dają `TARGET`; nieznana wartość `list` jest odrzucona; `list=projects` przy wyłączonym module projektów jest odrzucone, jeśli moduł ma flagę (sprawdź w kodzie, jak publiczne menu ukrywa taką pozycję).
- [ ] Implementacja: schemat i `create()`, komunikat `TARGET` mówi o czterech celach.
- [ ] Playbook `blog_posts`: „menu prowadzi do listy artykułów (`list=articles`), nie twórz strony zastępczej”. Test na treść playbooka.
- [ ] Wynik: testy zielone, Pint.

### Task 2: ustawienia SEO i czyszczenie pól

**Przyczyna (A2):** `SiteSettingsProposal::TRANSLATED` ma tylko `tagline` i `footer_text` (`app/Support/Assistant/SiteSettingsProposal.php`), więc tytuł i opis SEO strony głównej zostają ze startera (pola `seo_title`, `seo_description` są w `SiteSettingTranslation`). Puste wartości są ignorowane, więc przykładowych social media nie da się usunąć.

**Files:** Modify `SiteSettingsProposal.php`, `SaveSiteSettingsDraftTool.php`, `UpdateSiteSettings::updateFields`, `UpdateSiteSettingsRequest::fieldRules()` (jeśli reguły SEO nie są jeszcze współdzielone), pliki `lang/{pl,en,de}/admin.php` (etykiety `revisions.diff.fields`); Test `tests/Feature/Assistant/SaveSiteSettingsDraftToolTest.php`, `SiteSettingsPublishUndoTest.php`.

- [ ] Testy: propozycja `translations.pl.seo_title` i `seo_description` zapisuje się, przy publikacji trafia do tłumaczenia, cofnięcie przywraca; limity długości z reguł formularza są respektowane; `social_links.github` z pustym tekstem jest propozycją wyczyszczenia (po publikacji pole puste); pole spoza listy nadal odrzucone; konflikt przy ręcznej zmianie tego samego pola nadal blokuje.
- [ ] Implementacja: dodaj `seo_title`, `seo_description` do `TRANSLATED`; wartość pusta dla `social_links.*` oznacza wyczyszczenie (dla pozostałych pól pusta wartość nadal ignorowana, wpisz to w opisie narzędzia); `show_site` pokazuje aktualne wartości SEO.
- [ ] Etykiety pól SEO w trzech językach; test katalogu tłumaczeń zielony.

### Task 3: pola zagnieżdżone sekcji strony głównej (przyciski hero/CTA, kafelki)

**Objaw (A2):** system „odrzucił” `primaryAction.label` i `items` w sekcjach hero, cta i features, choć są na liście `WRITABLE_FIELDS` w `SaveHomeSectionDraftTool`. Przyczyny jeszcze nie znam; zadanie zaczyna się od jej ustalenia.

**Files:** `app/Ai/Tools/Chat/SaveHomeSectionDraftTool.php`, `app/Support/Assistant/SiteOverview.php`; Test `tests/Feature/Assistant/SaveHomeSectionDraftToolTest.php`.

- [ ] Odtwórz objaw testem na realistycznym ładunku (JSON z `primaryAction: {label}` oraz z kluczem kropkowym `primaryAction.label`, `items` jako lista) na wpisie sekcji z seedera `hero` i `features`; test ma być czerwony i wskazać `plik:linia` odrzucenia (walidacja schematu w `FAILED` lub sprawdzenie pola w `FIELD_UNSUPPORTED`).
- [ ] Popraw tak, żeby oba kształty ładunku były przyjmowane tam, gdzie pole jest na liście, a pole spoza listy nadal odrzucone. Nie rozszerzaj listy pól o linki ani obrazy.
- [ ] `show_site` zwraca dla każdej sekcji przykładowy dopuszczalny kształt treści (nazwy pól), żeby model nie zgadywał.

### Task 4: stan wcześniejszych zestawów bez mylących „korekt”

**Objaw (A2):** po opublikowaniu zestawu 1 model w zestawach 2 i 3 pisał „korekta”, że „nie wie, czy rzeczy są opublikowane”, mimo że `ChatSetHistory` je opisuje (`app/Support/Assistant/ChatSetHistory.php`, wywołanie w `SiteBuilderAgent.php:64`).

**Files:** `ChatSetHistory.php`, instrukcje w `SiteBuilderAgent.php`; Test `tests/Feature/Assistant/ChatSetHistoryTest.php`.

- [ ] Wypisz pełną treść instrukcji dla rozmowy z jednym opublikowanym zestawem i wskaż w raporcie, które zdanie model mógł odczytać jako niepewność.
- [ ] Test: instrukcje zawierają jednoznaczne zdanie „Zestaw N został opublikowany: jego rekordy są widoczne na stronie” oraz regułę „stan z tej sekcji jest pewny; nie pisz, że nie wiesz, co zostało opublikowane”; test sprawdza ten tekst i brak sprzecznego sformułowania.
- [ ] Zmień instrukcje; Task nie zmienia modelu ani konfiguracji kolejki.

### Task 5: „Cofnij cały zestaw” i brak śmieci po cofnięciu

**Przyczyna (A2):** akcja `UndoChangeEntry` cofa jeden wpis; opublikowany zestaw nie ma akcji na całość, a każde cofnięcie tworzy zestaw źródła „Undo” w stanie `open`, który zostaje na liście (zestawy 4–7 w teście).

**Files:** Create `app/Actions/ChangeLog/UndoChangeSet.php`, kontroler i trasa `admin.assistant.chat.change-sets.undo`, karta zestawu (`resources/js/...`, istniejące komponenty), lang; Modify `UndoChangeEntry` (zestaw „Undo” zamyka się po cofnięciu); Test `tests/Feature/Assistant/UndoChangeSetTest.php`, test Vitest karty.

**Interfaces:** `UndoChangeSet::handle(ChangeSet $set, User $actor, bool $force = false): UndoChangeSetResult` z listami `undone` i `conflicts`; autoryzacja jak dla pojedynczego wpisu (autor zestawu); cofanie w odwrotnej kolejności wpisów; jeden zestaw „Undo” na całą operację.

- [ ] Testy: cofnięcie zestawu cofa wszystkie nieodcofnięte wpisy w odwrotnej kolejności; wpis z konfliktem (ręczna zmiana po publikacji) jest pominięty i zwrócony w `conflicts`, reszta cofnięta; cudzy zestaw i zestaw otwarty (niepublikowany) dostają 403/422; zestaw „Undo” jest `published` po operacji, a lista czatu nie pokazuje otwartych zestawów „Undo”.
- [ ] Implementacja akcji, trasy i przycisku „Cofnij cały zestaw” na karcie opublikowanego zestawu z potwierdzeniem (istniejący dialog potwierdzenia); podsumowanie konfliktów pokazane na karcie.
- [ ] Tłumaczenia pl/en/de; test Vitest renderuje przycisk tylko dla opublikowanego zestawu.

### Task 6: weryfikacja i ponowny pomiar (robi kontroler sesji)

- [ ] `make check`, `make test-mysql`, `make test-pgsql`, `python3 -m unittest discover -s tests/ai`; wyniki do dziennika.
- [ ] Recenzja całej gałęzi na najmocniejszym modelu; jedna runda poprawek.
- [ ] Pomiar „A3” na Haiku: te same trzy wiadomości od czystego startu (zrzut `p4-clean-start.sql.gz`); sprawdź listę z sekcji A2 „Co nie działa”: link Blog prowadzi do listy artykułów, SEO strony głównej i social media poprawne, przyciski hero/CTA zapisane, brak „korekt”, cofnięcie całego zestawu jednym kliknięciem. Wyniki do planu P4 jako „A3”.

## Poza zakresem (świadomie)

- Odblokowanie edycji opublikowanych usług, FAQ i sekcji przez kopie robocze: wymaga nowej migracji (ukrywanie) albo osobnej decyzji. Zostaje zasada „AI nie zmienia opublikowanego”.
- Skrócenie pierwszej wiadomości (413 s) i buforowanie promptu: osobne zadanie po pomiarze A3.
- Prywatność OpenRoutera (`data_collection: deny`) przed użyciem prawdziwych danych klienta.
