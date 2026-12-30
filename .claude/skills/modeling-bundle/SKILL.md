---
name: modeling-bundle
description: Generowanie diagramów Event Modeling z kodu przez ModelingBundle, czyli atrybuty `#[Model\Command]`, `Policy`, `Toggle`, `Event`, `Automation`, `Screen`, `View` i komenda `modeling:render` (Excalidraw albo JSON). Używaj, gdy użytkownik prosi „wygeneruj excalidraw”, „wygeneruj model z kodu”, „dodaj to do modelu”, „opisz politykę / specyfikację na diagramie”, „pokaż feature toggle / przełącznik na diagramie”, pyta o ostrzeżenia `modeling:render`, pyta o scenariusze w YAML, oraz po dodaniu albo zmianie use case'u, zdarzenia, handlera lub reguły w kodzie, który ma już atrybuty `Model`.
---

# Diagramy z kodu (ModelingBundle)

Atrybut podaje nazwę i miejsce na rysunku. Zdarzenia, polityki, endpointy i połączenia bundle bierze z kodu.
Pełna lista atrybutów i parametrów: `README.md` w katalogu bundla. Decyzje i ograniczenia: `docs/architektura.md`.

## Generowanie

```bash
php bin/console modeling:render                 # _modeling/model.excalidraw
php bin/console modeling:render --format=json   # ten sam model bez geometrii, do sprawdzania
php bin/console modeling:render --split         # osobny plik na diagram, gdy diagramów jest dużo
php bin/console modeling:render --check         # błąd przy każdym ostrzeżeniu, tak samo w make check
php bin/console modeling:init                   # propozycje atrybutów dla kodu bez nich, --write dopisuje je do plików
```

- Bundle działa tylko w `dev`. Gdy projekt stoi w Dockerze: `docker compose exec app php bin/console modeling:render`.
- Dorysowane elementy (notatki, strzałki, kopie ramek) zostają po ponownym renderze i przesuwają się z najbliższą ramką.
- Poprawki w wygenerowanych ramkach przepadają: zmieniaj atrybuty albo YAML. Nie usuwaj `customData.generated`, po nim render rozpoznaje swoje elementy.
- Rysunek trzeba zapisać pod tą samą ścieżką (`_modeling/model.excalidraw`), inaczej render nie zobaczy zmian.
- Rysunek otwiera się na <https://excalidraw.com> (przeciągnięcie pliku albo „Open”).

## Dodanie przepływu

1. Diagram i slajsy dopisz w `config/packages/modeling.yaml` (`modeling.diagrams`). Kolejność wpisów to kolejność na rysunku.
2. Oznacz use case. Argumenty zawsze nazwane: `slice` to `<diagram>.<slajs>` (stała, jeśli projekt je ma), `name` to nazwa biznesowa, `id` to stały kod:

   ```php
   use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

   #[Model\Command(id: 'CMD-01', slice: 'zamowienie.zlozenie', name: 'Złóż zamówienie', emits: ['Zamówienie złożone'], rejections: ['Zamówienie odrzucone'])]
   final readonly class PlaceOrder
   ```

3. Klasa zdarzenia: `#[Model\Event(name: 'Zamówienie opłacone')]`. Domenowe to fakt, który rozumie użytkownik (linia ciągła).
   Techniczne istnieje tylko w kodzie: zleca pracę na kolejkę („Webhook zlecony”) albo roznosi zmianę do handlerów.
   Dostaje `domain: false` (linia przerywana). Gdy taka klasa niesie fakt biznesowy, komenda ma w `emits` oba.
4. Handler dostaje dwa atrybuty: automat i komendę, którą wykonuje.

   ```php
   #[Model\Automation(slice: 'haslo.wysylka', name: 'Wysyłka linku', todo: 'Linki do wysłania')]
   #[Model\Command(slice: 'haslo.wysylka', name: 'Wyślij link', emits: ['Link wysłany'])]
   ```

5. Ekran na metodzie kontrolera: `#[Model\Screen(slice: 'zamowienie.zlozenie', name: 'Koszyk')]`. Aktorem jest rola z `#[IsGranted]`,
   a bez niej podaj `actor`. Klucz aktora musi być w `modeling.actors`.
6. Odczyt: `#[Model\View(slice: 'zamowienie.lista', name: 'Lista zamówień')]`. `from` podaj tylko, gdy brakuje strzałki albo jest zbędna.
7. Uruchom `modeling:render` i usuń ostrzeżenia.

Gdy projekt używa `id` (np. `id: 'CMD-01'`), nowy element dostaje następny wolny numer. Kodów nie zmieniamy ani nie używamy ponownie.

Nie wpisuj ręcznie tego, co bundle wykrywa: klas zdarzeń tworzonych w komendzie, wstrzykniętych polityk, limitów, powodów odmów, kolejek, adresów,
use case'u z parametru metody kontrolera.

Po `modeling:init --write` popraw nazwy i slajsy: komenda wpisuje angielską nazwę klasy i diagram `todo`.

## Scenariusz bez klasy w kodzie

Najpierw atrybut. YAML tylko dla tego, co robi framework, konfiguracja albo człowiek (np. blokada logowania).
Plik `config/packages/modeling_scenarios.yaml`, klucz `modeling.diagrams.<diagram>.elements`:

```yaml
- { type: command, slice: blokada, name: Zablokuj logowanie, emits: [Logowanie zablokowane], policies: ['limiter:_login_main'] }
```

Odwołania wskazują nazwę elementu, jego `key` albo klasę z atrybutem. W tym samym pliku są opisy limitów
(`policies`, klucz `limiter:<nazwa>`, w opisie `{limit}` i `{minutes}`) i teksty odmów bez tłumaczenia (`messages`).

## Polityki i specyfikacje

Nazwa i opis stoją raz, na klasie, interfejsie albo metodzie, która sprawdza regułę:

```php
/** Czy zamówienie można złożyć: suma nieopłaconych zamówień nie przekracza limitu klienta. */
#[Model\Policy(name: 'Limit kredytu klienta')]
final readonly class CreditLimitSpecification
```

- Opisem jest pierwszy akapit docblocka. Gdy jest zbyt techniczny, podaj `description`.
- Komenda, która wstrzykuje tę klasę albo woła tę metodę, dostaje na rysunku samą nazwę. Opis trafia do legendy z lewej strony.
- Reguły, której komenda nie używa bezpośrednio, dopisz w `policies`: `Klasa::class` albo `Klasa::class . '::metoda'`.
- Zwykły tekst w `policies` tylko dla reguły jednorazowej. Nie ma opisu w legendzie. Powtarza się: zrób z niej `Policy`.

## Przełączniki funkcji

Zachowanie zależy od ustawienia firmy albo aplikacji: `#[Model\Toggle(name: 'Nazwa', on: '…', off: '…', scope: 'Ustawienie firmy.')]`
na metodzie „czy włączone”. Komendy i widoki, które ją wołają, bundle wykrywa sam. Gdy sprawdza ją walidator albo inna klasa,
wskaż przełącznik w `policies`. Wyniki tylko jednego stanu wpisz w `paths` komendy:

```php
paths: [SignatureToggle::class . '::isSignatureRequired' => ['on' => ['Brak podpisu'], 'off' => ['Skan dołączony']]]
```

Wynik zachodzący w obu stanach zostaw poza `paths`. Ta sama metoda nie dostaje jednocześnie `Policy` i `Toggle`.

## Nazwy

Główna etykieta po polsku i zrozumiała dla biznesu. Klasę i endpoint bundle dopisuje pod spodem.
Komenda to rozkaz („Złóż zamówienie”), zdarzenie to czas przeszły („Zamówienie złożone”), widok to rzeczownik („Historia zmian”).

## Ostrzeżenia

| Ostrzeżenie | Co zrobić |
|---|---|
| `is a use case, but has no model attribute` | `modeling:init` albo ręcznie `Command` lub `View` na use case |
| `no command of diagram … writes what this view reads` | podaj `from` w `View` |
| `Hand-drawn … stays in place`, `… lost its end` | ramka zniknęła z modelu: przesuń albo usuń dorysowany element |
| `Rate limiter … does not exist` | popraw nazwę w `limiter:<nazwa>` |
| `handles an event, but has no Automation attribute` | dodaj `Automation` i `Command` na handler |
| `Event … is not emitted by any command` | komenda nie tworzy zdarzenia albo nie woła `publish*()`: wskaż je w `emits` |
| `Policy … is not used by any command`, `Toggle … is not used by any command` | wskaż ją w `policies` albo usuń atrybut |
| `Policy … has no Policy attribute` | dodaj `Policy` na wskazaną klasę lub metodę |
| `… from "paths" is neither an event nor a rejection` | popraw nazwę albo dopisz wynik do `emits` lub `rejections` |
| `… from "paths" has no Toggle attribute` | dodaj `Toggle` na wskazaną metodę |
| `Id … is used more than once` | nadaj drugiemu elementowi następny wolny kod |
| `Slice … is not configured`, `Actor … is not configured` | dopisz w `modeling.yaml` |
| `no "…" among commands / views / events` | element z `calls`, `reads`, `from` albo `on` nie ma atrybutu w tym diagramie |

## Sprawdzenie wyniku

Brak ostrzeżeń nie oznacza, że rysunek jest prawdziwy. Porównaj model JSON z kodem:

- nazwy odmów, zdarzenia bez klasy i scenariusze z YAML są wpisane ręcznie, więc mogą się rozjechać z kodem;
- widok bez `from` ma strzałki od wszystkich zdarzeń komend zapisujących jego encję, czasem o jedną za dużo;
- zbędna polityka albo zdarzenie przy komendzie: bundle dopasował metodę o tej samej nazwie z innej klasy
  (typ zmiennej z pętli albo tablicy nie jest znany).

Po zmianie samego bundla uruchom w jego katalogu `make check`.
