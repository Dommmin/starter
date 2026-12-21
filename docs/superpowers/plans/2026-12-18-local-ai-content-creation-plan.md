# Plan: weryfikacja tworzenia stron i treści z AI na modelach Anthropic i OpenRouter

Cel: na czystym starterze sprawdzić, jak daleko człowiek z asystentem AI (Anthropic / OpenRouter) zajdzie
w ręcznym tworzeniu strony i treści, i z tego zrobić kolejne demo (z nagranym przebiegiem promptów).

## Stan faktyczny (sprawdzony w repo)

- Asystent (`config/assistant.php`, `app/Ai/Agents`) to **sugestie w formularzach**: SEO meta, tekst
  alternatywny, tłumaczenie, przepisanie tekstu, generator FAQ (+ opcjonalnie odpowiedź na wiadomość i
  klasyfikacja). Nie ma „napisz mi całą stronę/artykuł od zera”.
- Dostawcy: `Ollama` i `OpenAiCompatible` (LM Studio, llama.cpp, vLLM) są w `AiProvider`; adres
  ustawia się w panelu (System), klucz niewymagany dla Ollamy.
- Blokada: adres lokalny/prywatny i `http` wymagają `AI_ALLOW_PRIVATE_URLS=true`
  (`AiEndpointUrl`). Zmiana zasady bezpieczeństwa: dotyczy tylko lokalnego `.env`, ale wymaga Twojej zgody.
- Z kontenera Docker `localhost` nie wskazuje hosta: adres to `http://host.docker.internal:11434`
  (Ollama na Macu) i musi przejść guard (nazwa bez kropki/lokalna → tylko przy allow_private).
- Na tej maszynie Ollama nie jest zainstalowana ani uruchomiona.

## Etap 0. Środowisko: Anthropic + OpenRouter (zamiast lokalnych modeli)

Decyzja 2026-12-18: modele w chmurze, bo klient oczekuje niskiego kosztu, a my mamy to zmierzyć.
Lokalna Ollama zostaje opcją dodatkową (wymaga `AI_ALLOW_PRIVATE_URLS`), nie jest w tym planie.

1. Czysty starter: `make setup`, `make up`, `migrate:fresh --seed` bez dem.
2. W lokalnym `.env`: `AI_FEATURES_ENABLED=true`. Klucze wpisujesz **Ty** w panelu (System → AI),
   nie w czacie ani w plikach, które widzę. Zalecany osobny klucz z limitem wydatków w konsoli dostawcy.
3. Dostawca 1: Anthropic, najtańszy model rodziny (Haiku) i droższy (Sonnet) do porównania.
4. Dostawca 2: OpenRouter, 2–3 tanie modele (jeden mały, jeden średni, jeden darmowy/open) wybrane
   z aktualnego cennika OpenRouter w dniu testu (ceny sprawdzamy u źródła, nie z pamięci).
5. Test dymny: jedna sugestia SEO; wpis audytu pokazuje model i tokeny.

## Pomiar kosztu

- Starter zapisuje w audycie funkcję, model i tokeny (wejście + wyjście), nie kwotę.
- Koszt = tokeny × cennik modelu; potwierdzamy rzeczywistą kwotą z konsoli Anthropic i z historii
  OpenRouter (pokazuje koszt per zapytanie).
- Wynik: tabela model × funkcja → tokeny, koszt jednego użycia, czas, jakość (OK / do poprawy).
- Liczymy koszt typowego miesiąca małego klienta (np. 30 sugestii SEO, 20 przepisań, 10 FAQ, 5 tłumaczeń)
  i porównujemy z `AI_MONTHLY_TOKEN_BUDGET`, żeby ustawić rozsądny domyślny limit.

## Etap 1. Co asystent już umie (scenariusze i prompty)

Dla każdej funkcji oceniamy: poprawność po polsku, trzymanie limitów (długość meta), halucynacje,
czas odpowiedzi, zachowanie przy błędzie (model wyłączony, timeout).

| Funkcja | Dane wejściowe | Przykładowe polecenie / ocena |
|---|---|---|
| SEO meta | Usługa „Fizjoterapia sportowa” z opisem | tytuł ≤ 60 zn., opis ≤ 155 zn., bez wymyślonych faktów |
| Przepisanie tekstu | akapit „o nas” | „krócej”, „bardziej formalnie”, „prościej”; sens bez zmian |
| FAQ | strona usługi | 5 pytań, odpowiedzi tylko z treści strony |
| Tłumaczenie | artykuł PL→EN | nazwy własne, HTML/markdown nienaruszony |
| Alt text | zdjęcie | opis rzeczowy, bez „zdjęcie przedstawia” |

Wyniki: tabela model × funkcja × (OK / do poprawy / nieużyteczne) + czas.

## Etap 2. Ręczne budowanie strony „z pomocą AI” (workflow człowiek + asystent)

Nie jest to automat; sprawdzamy, ile realnie daje obecny zestaw. Scenariusz firmy zmyślonej
(dane syntetyczne, np. „Pracownia Ceramiki Lipa”):

1. Brief: nazwa, 3 usługi, ton, grupa docelowa (wpisujesz w czacie, ja przygotowuję pakiet promptów).
2. Treści: tworzysz usługi/stronę/artykuł w panelu; teksty generujesz poza panelem
   (`ollama run model "…"`) i wklejasz do edytora → następnie asystent: przepisz, SEO, FAQ, tłumaczenie.
3. Sprawdzenie edytora: wklejony markdown/HTML z modelu renderuje się poprawnie, sanitizacja nie
   zjada formatowania, nagłówki mają sensowną hierarchię.
4. Publikacja lokalna, przegląd screenshotów (jasny/ciemny motyw, mobile).

Szablon promptu do wklejania (PL): rola, brief, format wyjścia (markdown, h2/h3, bez h1), długość,
zakaz zmyślania liczb/adresów/cen, prośba o placeholdery `[DO UZUPEŁNIENIA]`.

## Etap 3. Decyzja: luka funkcjonalna

Po etapach 1–2 spisujemy, czego brakuje do „utwórz stronę/artykuł z promptu”, np.:
- akcja „Wygeneruj szkic” w edytorze artykułu/usługi (brief → pola tytuł, lead, treść, SEO),
- generowanie kilku sekcji strony głównej z briefu.

To byłaby nowa funkcja asystenta (`AssistantFeature` + agent + test odmowy), więc dopiero po
Twojej decyzji i w osobnym zadaniu; do tego momentu nic w kodzie nie zmieniamy.

## Etap 4. Z tego demo

Gdy workflow się sprawdzi: demo „strona w godzinę z AI” w `starter-demos` (syntetyczna marka, rejestry
znaków do sprawdzenia przed publikacją), z nagranym zestawem promptów i oceną modeli jako materiałem.

## Ryzyka i zasady

- Dane tylko syntetyczne, bo treści idą do zewnętrznych dostawców.
- Klucze tylko w panelu/lokalnym `.env`, z limitem wydatków; nigdy w Git ani w czacie.
- Mały model może zwracać niepoprawny JSON/ucinać odpowiedzi: to wynik testu, nie błąd do łatania.
- Limit tokenów i rate limit asystenta przy długich generacjach mogą przeszkadzać (`AI_MONTHLY_TOKEN_BUDGET`).

## Czatbot

Starter nie ma czatbota (stan z 2026-12-18). Jeśli ma wejść do oferty, to osobne zadanie po wynikach
kosztowych: widget publiczny to nowa powierzchnia (limity, nadużycia, RODO, CSP), a koszt rośnie z
ruchem, nie z pracą redaktora. Rozważamy dopiero po Etapie 3.

## Do ustalenia

1. Branża/marka syntetyczna do demo (propozycja: ceramika, żeby nie powielać dem).
2. ~~Budżet na test~~ — ustalone 2026-12-18: 5 USD na każde konto (Anthropic, OpenRouter), twardy limit w konsoli dostawcy.
