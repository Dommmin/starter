# Pakiet promptów: Pracownia Ceramiki Lipa (marka syntetyczna)

Środowisko: worktree `starter-worktrees/ai-content`, http://localhost:8110/admin, Mailpit :8060.
Wszystkie dane wymyślone; żadnych prawdziwych adresów, cen ani nazwisk.

## 0. Brief (stałe dane wejściowe)

- Marka: Pracownia Ceramiki Lipa, mała pracownia w mieście średniej wielkości (miasto: `[MIASTO]`).
- Oferta: (1) warsztaty ceramiczne dla początkujących, (2) ceramika użytkowa na zamówienie
  (zastawy, kubki), (3) wypał i szkliwienie prac klientów.
- Ton: ciepły, rzeczowy, bez patosu i bez wykrzykników. Odbiorca: dorośli 25–55, szukają zajęcia
  lub prezentu.
- Zakaz: wymyślania cen, godzin, adresów, nagród, liczby klientów. Brakujące dane = `[DO UZUPEŁNIENIA]`.

## 1. Szablon do generowania treści poza panelem

Wklej do wybranego modelu (Anthropic lub OpenRouter w ich czacie) i podmień `<ZADANIE>`:

```
Jesteś redaktorem strony małej pracowni ceramicznej. Pisz po polsku, ciepło i rzeczowo.
Marka: Pracownia Ceramiki Lipa. Oferta: warsztaty dla początkujących, ceramika użytkowa na
zamówienie, wypał i szkliwienie prac klientów.
Zasady: nie wymyślaj cen, godzin, adresów, nagród ani liczb; w miejscu brakującej informacji
wstaw [DO UZUPEŁNIENIA]. Format: markdown, nagłówki od h2, bez h1, bez emoji.
Zadanie: <ZADANIE>
```

## 2. Zadania (kolejność budowy strony)

1. Strona „O nas”, 150–200 słów: historia pracowni, podejście, dla kogo.
2. Usługa „Warsztaty dla początkujących”, 120–160 słów + lista 4 punktów „co dostajesz”.
3. Usługa „Ceramika na zamówienie”, 120–160 słów, proces w 4 krokach.
4. Usługa „Wypał i szkliwienie”, 100–140 słów, wymagania wobec prac klienta.
5. Artykuł blogowy „Jak wybrać pierwsze warsztaty ceramiczne”, 400–500 słów, 3 śródtytuły.
6. Sekcja strony głównej: nagłówek (≤ 60 zn.), podtytuł (≤ 120 zn.), tekst przycisku (≤ 20 zn.).

## 3. Co robimy w panelu po wklejeniu treści

| Krok | Funkcja asystenta | Kryterium |
|---|---|---|
| SEO każdej usługi i artykułu | SEO meta | tytuł ≤ 60 zn., opis ≤ 155 zn., bez wymyślonych faktów |
| Skrócenie „O nas” do 100 słów | Przepisanie tekstu | sens bez zmian, brak nowych faktów |
| Ton bardziej formalny w jednej usłudze | Przepisanie tekstu | zachowane nagłówki i listy |
| FAQ do „Warsztatów” (5 pytań) | Generator FAQ | odpowiedzi tylko z treści strony, `[DO UZUPEŁNIENIA]` zamiast zgadywania |
| Artykuł PL→EN (tylko do testu tłumaczenia) | Tłumaczenie | markdown nienaruszony, nazwy własne bez zmian |
| 2 zdjęcia (własne, bez osób) | Tekst alternatywny | opis rzeczowy, bez „zdjęcie przedstawia” |

Język strony to teraz tylko `pl`; test tłumaczenia wymaga chwilowo drugiego języka
(`APP_PUBLIC_LOCALES=pl,en`) — dodamy go dopiero przy tym kroku.

## 4. Zapis wyników (jedna tabela na dostawcę)

| Model | Funkcja | Tokeny (z audytu) | Koszt (z konsoli dostawcy) | Czas | Ocena | Uwagi |
|---|---|---|---|---|---|---|

Audyt: panel → Audyt, wpisy „assistant suggested” z funkcją, modelem i tokenami.
Kwotę bierzemy z konsoli Anthropic i historii OpenRouter, nie liczymy z pamięci.

## 5. Kolejność testu przy limicie 5 USD na konto

1. Anthropic: najtańszy model, kroki z tabeli 3 raz; potem Sonnet tylko dla SEO i FAQ (porównanie).
2. OpenRouter: 2–3 modele, te same kroki.
3. Przerwij, gdy któreś konto zużyje 60% limitu; resztę zostaw na powtórki spornych wyników.

## 6. Wyniki (2026-12-18, claude-haiku-5-5, strona „O nas”)

Cennik Haiku 5.5 (platform.claude.com/docs/en/about-claude/pricing, sprawdzony 2026-12-18):
0,10 USD / 1 mln tokenów wejścia, 0,50 USD / 1 mln wyjścia (prompty do 100 tys. tokenów).
Sonnet 5.5: 2 USD / 1 mln wejścia, 10 USD / 1 mln wyjścia (sprawdzony tego samego dnia).
Audyt zapisuje tylko sumę tokenów, więc koszt podajemy jako przedział: dolna granica = wszystko jako wejście,
górna = wszystko jako wyjście.

| Model | Funkcja | Tokeny (audyt) | Koszt jednego użycia | Czas | Ocena | Uwagi |
|---|---|---|---|---|---|---|
| claude-haiku-5-5 | SEO meta (strona) | 742 | 0,00007–0,00037 USD | ok. 8 s | do poprawy | opis przekroczył 160 zn.; kontroler ucina na sztywno w połowie słowa („ręczni”), `SeoMetaSuggestionController.php:36`; błąd „wypal” zamiast „wypał” |
| claude-haiku-5-5 | Przepisanie: Fix mistakes (meta) | 730 | 0,00007–0,00037 USD | ok. 5 s | OK | poprawiono „wypał” i „ręcznie”, sens bez zmian |
| claude-haiku-5-5 | Generator FAQ (usługa „Warsztaty”) | 1380 | 0,00014–0,00069 USD | ok. 10 s | OK | 5 pytań, brak zmyślonych cen; jedna odpowiedź lekko nadinterpretuje („gotowe do zabrania do domu”) |
| claude-haiku-5-5 | Tłumaczenie PL→EN („O nas”) | 1066 | 0,00011–0,00053 USD | ok. 10 s | OK | dobra angielszczyzna; znacznik `[DO UZUPEŁNIENIA]` przetłumaczony na `[TO BE COMPLETED]` |
| claude-haiku-5-5 | Tekst alternatywny (obraz demo) | 1646 | 0,00016–0,00082 USD | ok. 8 s | OK | opis tego, co widać na obrazie (abstrakcyjna grafika), nie nazwy pliku; wizja działa |
| claude-sonnet-5-5 | SEO meta (strona) | 713 | 0,0014–0,0071 USD | ok. 8 s | OK | jedno pełne zdanie w limicie, bez ucięcia i błędów |
| claude-sonnet-5-5 | Generator FAQ | 1275 | 0,0026–0,0128 USD | ok. 10 s | OK z uwagami | 7 pytań, w tym o cenę i termin z odpowiedzią „nie podano” (do usunięcia przed publikacją); część pytań się powtarza |

Obserwacje: SEO-sugestia istnieje tylko dla stron i artykułów, nie dla usług. Przy limicie 5 USD to
ponad 13 tys. takich wywołań w najgorszym przypadku.

Porównanie: Sonnet kosztuje około 20 razy więcej za token (cena wejścia 20x, wyjścia 20x) przy podobnej
liczbie tokenów. Do SEO meta wygrywa jakością (mieści się w limicie); do FAQ różnica jest drobna, Haiku
wystarcza. Wniosek roboczy: domyślnie Haiku, Sonnet tylko dla SEO lub do ręcznego wyboru.
