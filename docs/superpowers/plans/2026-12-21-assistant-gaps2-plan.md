# Poprawki czatu, runda 2 (po pomiarze A3) — plan

> **Dla agentów:** wykonanie jak w poprzedniej rundzie (superpowers:subagent-driven-development): implementer na zadanie, recenzent po każdym zadaniu, recenzja całej gałęzi na końcu. Każde zadanie zaczyna od czerwonego testu.

**Cel:** domknąć luki widoczne w A3: dane ze startera zostają na stronie klienta, brakuje linku w stopce, model zmyśla dane kontaktowe, przyciski w banerze nie powstają, a starszych opublikowanych zestawów nie da się cofnąć z karty.

**Architektura:** bez migracji, bez nowych komponentów design systemu i bez nowych uprawnień. Zmiany w `app/Ai/Tools/Chat`, `app/Support/Assistant`, `ChatController` i karcie zestawu.

**Spec:** `docs/superpowers/specs/2026-12-18-ai-assistant-chat-and-change-history-design.md`; wyniki: `docs/superpowers/plans/2026-12-19-p4-model-comparison-plan.md`, sekcje A2 i A3.

**Gałąź:** `feat/assistant-gaps2` odcięta od `feat/assistant-gaps` (HEAD `de5b765a`).

## Global Constraints

- Bez migracji, bez `.env*`, bez zmian ról, polityk i sekretów.
- UI tylko z istniejącego API design systemu (ADR-019). Brak potrzebnego komponentu = zatrzymać się i zgłosić.
- AI nadal nie publikuje, nie usuwa i nie edytuje opublikowanych rekordów; publikuje człowiek.
- Teksty widoczne dla człowieka po polsku; lang pl/en/de razem; test katalogu tłumaczeń i hook `i18n-contract` przechodzą.
- Test JSON porównuje `toEqual` (MySQL zmienia kolejność kluczy).
- Po zmianach PHP Pint; na końcu `make check`, `make test-mysql`, `make test-pgsql`, `python3 -m unittest discover -s tests/ai`.

## Review Focus

1. Czyszczenie pól adresu działa tylko dla listy dozwolonych (`address_line`, `postal_code`, `city`) i tylko przy publikacji; konflikt z ręczną zmianą nadal blokuje.
2. Cel przycisku w sekcji strony głównej tylko z zamkniętej listy (contact, services, articles, projects); żadnych adresów URL, stron o zadanym id, logowania, rejestracji ani rezerwacji.
3. Ostrzeżenie o niezweryfikowanych danych nie blokuje zapisu i nie ma fałszywych alarmów dla danych, które są w ustawieniach lub w propozycji ustawień tego samego zestawu.
4. Lista zestawów na stronie czatu ma limit i nie ujawnia cudzych zestawów ani zestawów z innych rozmów.
5. Instrukcje nie rosną w sposób, który zauważalnie podnosi koszt wiadomości.

---

### Task 1: dane ze startera i adres

**Przyczyna (A3):** `SaveSiteSettingsDraftTool` ma `address_line`, `postal_code`, `city` w `PLAIN`, ale pusta wartość jest tam ignorowana (czyścić można tylko `social_links.*`), a playbook `new_site` (`ChatPlaybooks.php`, krok 7) nie mówi, że adres, telefon i linki ze startera nie należą do klienta. Adres „Piotrkowska 104/7” zostaje na stronie.

**Files:** Modify `app/Ai/Tools/Chat/SaveSiteSettingsDraftTool.php`, `app/Support/Assistant/ChatPlaybooks.php`, `app/Ai/Agents/SiteBuilderAgent.php`; Test `tests/Feature/Assistant/SaveSiteSettingsDraftToolTest.php`, `tests/Feature/ChangeLog/SiteSettingsPublishUndoTest.php`.

- [ ] Testy: pusta wartość `address_line`, `postal_code` i `city` jest propozycją wyczyszczenia (po publikacji pola puste, cofnięcie je przywraca); pole już puste daje „bez zmian”; `site_name` i `contact_email` nadal ignorują pusty tekst; konflikt przy ręcznej zmianie nadal blokuje.
- [ ] Implementacja: wyczyszczenie dozwolone dla trzech pól adresu (jak dla linków społecznościowych); opis narzędzia to mówi.
- [ ] Playbook `new_site`: „adres, telefon, e-mail i media społecznościowe w ustawieniach pochodzą ze startera: wpisz dane z polecenia albo wyczyść; nigdy nie wymyślaj danych kontaktowych (adres, kod pocztowy, godziny, nazwiska)”. Test na treść playbooka.

### Task 2: stopka i strony poza menu

**Przyczyna (A3):** playbook każe dodać pozycje menu „tak, by każda nowa strona była osiągalna”, ale model nie ma listy, czego brakuje, i w stopce pominął „O nas”.

**Files:** Modify `app/Support/Assistant/SiteOverview.php`, `app/Support/Assistant/ChatPlaybooks.php`; Test `tests/Feature/Assistant/ShowSiteToolTest.php`.

- [ ] Testy: `show_site` zwraca `unlinkedPages`: opublikowane strony języka wiadomości, których nie ma w menu nagłówka ani stopki (po jednej liście na menu), bez stron prawnych; strona dodana do menu przez ukrytą pozycję w bieżącym zestawie nie jest już „bez linku”.
- [ ] Implementacja listy (id, tytuł, w którym menu brakuje); limit 30 pozycji.
- [ ] Playbook `new_site` krok 6: „po dodaniu pozycji sprawdź `unlinkedPages` w show_site i uzupełnij menu”.

### Task 3: przyciski w sekcjach strony głównej

**Objaw (A3):** sekcje hero i CTA ze startera nie mają przycisków (`primaryAction` jest `null`), a `SaveHomeSectionDraftTool` pozwala tylko na tekst istniejących pól, więc model pisze „nie mogę dodać przycisków”.

**Files:** Modify `app/Ai/Tools/Chat/SaveHomeSectionDraftTool.php`, `app/Support/Assistant/SiteOverview.php`; Test `tests/Feature/Assistant/SaveHomeSectionDraftToolTest.php`.

- [ ] Testy: `{"primaryAction":{"label":"Zobacz usługi","target":"services"}}` na sekcji `hero` z `primaryAction = null` tworzy przycisk; `secondaryAction` tak samo; cel spoza `contact|services|articles|projects` (login, register, booking, page, URL, dowolny tekst) jest odrzucony i niczego nie zapisuje; ten sam payload na typie bez przycisków (np. `faq`) jest odrzucony.
- [ ] Implementacja: dla typów `hero` i `cta` akceptuj obiekt akcji tylko z kluczami `label` i `target`, walidowany regułami panelu (`HomeSectionContentRules`); `show_site` pokazuje dozwolone cele.

### Task 4: ostrzeżenie o niezweryfikowanych danych kontaktowych

**Objaw (A3):** model wpisał w szkicu strony Kontakt kod pocztowy „90-000”, którego nie dostał. Samej instrukcji nie wystarczyło.

**Files:** Create `app/Support/Assistant/UnverifiedFacts.php`; Modify narzędzia zapisu stron, artykułów, usług i FAQ w `app/Ai/Tools/Chat` (wspólny trait/wywołanie); Test `tests/Feature/Assistant/UnverifiedFactsTest.php`.

**Interfaces:** `UnverifiedFacts::scan(string $text, SiteSetting $live, array $proposal): list<string>` zwraca wykryte adresy e-mail, numery telefonów (co najmniej 9 cyfr) i kody pocztowe `\d{2}-\d{3}`, których nie ma w żywych ustawieniach ani w propozycji ustawień bieżącego zestawu.

- [ ] Testy: tekst z kodem „90-000” bez zgodnego ustawienia zwraca ten kod; ten sam kod jest w propozycji ustawień zestawu: brak ostrzeżenia; e-mail i telefon z ustawień nie są zgłaszane; zapis nadal się udaje (ostrzeżenie nie blokuje) i wynik narzędzia kończy się zdaniem „Uwaga: w treści są dane, których nie ma w ustawieniach: … Zamień je na [DO UZUPEŁNIENIA] albo zapytaj osobę”.
- [ ] Implementacja i podpięcie w czterech narzędziach zapisu; ostrzeżenie najwyżej jedno zdanie, nie powiększa instrukcji.

### Task 5: cofanie starszych opublikowanych zestawów z karty

**Przyczyna (A3):** `ChatController` zwraca karty tylko dla zestawów otwartych albo z ostatniej wiadomości (ok. `ChatController.php:165`), więc po odświeżeniu starszych opublikowanych zestawów nie da się cofnąć z karty.

**Files:** Modify `app/Http/Controllers/Admin/Assistant/ChatController.php` (zapytanie o zestawy rozmowy), karta w `resources/js/components/admin/assistant/`; Test `tests/Feature/Assistant/ChatControllerTest.php` (lub istniejący plik testów kontrolera), Vitest strony czatu.

- [ ] Testy: rozmowa pokazuje opublikowane, niecofnięte zestawy własnej rozmowy (najwyżej 10 ostatnich, najnowszy pierwszy); zestawy innej rozmowy i innego użytkownika nie są zwracane; zestaw w pełni cofnięty (`undone_at`) pokazuje się jako cofnięty albo jest pomijany (rozstrzygnij zgodnie z istniejącym kształtem `ChangeSetData`) i nie ma przycisku „Cofnij cały zestaw”.
- [ ] Implementacja zapytania i, jeśli trzeba, kolejności kart na stronie; bez zmiany komponentów design systemu.

### Task 6: weryfikacja i pomiar A4 (robi kontroler sesji)

- [ ] `make check`, `make test-mysql`, `make test-pgsql`, `python3 -m unittest discover -s tests/ai`.
- [ ] Recenzja całej gałęzi na najmocniejszym modelu, jedna runda poprawek.
- [ ] Pomiar A4 na Haiku: te same trzy wiadomości od czystego startu; odhaczyć: adres ze startera wyczyszczony lub zastąpiony, „O nas” w stopce, przyciski w hero i CTA, brak zmyślonych danych kontaktowych w szkicach, cofnięcie starszego zestawu z karty. Wyniki do planu P4 jako „A4”.

## Poza zakresem

- Zmiana tonu opublikowanych usług, FAQ i włączonych sekcji strony głównej (wymaga migracji albo osobnej decyzji).
- Mylenie stanu publikacji przez Haiku: błąd modelu przy poprawnych instrukcjach; sprawdzimy na modelach z OpenRoutera.
- Skrócenie wiadomości i buforowanie promptu; prywatność OpenRoutera przed danymi klienta.
