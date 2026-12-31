# Use Case Modeling Bundle

Generuje diagramy Event Modeling (Excalidraw) z atrybutów PHP i kodu use case'ów. Paczka tylko dla dev.
Decyzje i ograniczenia: [docs/architektura.md](docs/architektura.md).

## Instalacja

```bash
composer require --dev team-mate-pro/use-case-modeling-bundle
```

Wymaga PHP 8.3 i Symfony 7.4 albo nowszych. Repozytorium źródłowe jest w GitLabie, publiczny mirror na
<https://github.com/team-mate-pro/use-case-modeling-bundle>. Instalacja nie wymaga klucza.

```php
// config/bundles.php
TeamMatePro\UseCaseModelingBundle\UseCaseModelingBundle::class => ['dev' => true],
```

```yaml
# config/packages/modeling.yaml
when@dev:
    modeling:
        output: '%kernel.project_dir%/_modeling/model'
        paths: ['%kernel.project_dir%/src']
        actors:
            ROLE_USER: Klient
        diagrams:
            zamowienie:
                title: Zamówienie
                slices:
                    zlozenie: Złożenie zamówienia
```

## Użycie

```bash
php bin/console modeling:render                 # _modeling/model.excalidraw
php bin/console modeling:render --format=json   # ten sam model bez geometrii, dla AI i skryptów
php bin/console modeling:render --split         # osobny plik na diagram: _modeling/<id diagramu>.excalidraw
php bin/console modeling:render --check         # nic nie zapisuje, błąd przy każdym ostrzeżeniu
php bin/console modeling:init                   # proponuje atrybuty dla use case'ów i handlerów bez nich
php bin/console modeling:init --write           # dopisuje je do plików
```

Atrybut daje nazwę i miejsce na rysunku. Resztę bundle czyta z kodu:

```php
use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

#[Model\Command(id: 'CMD-01', slice: 'zamowienie.zlozenie', name: 'Złóż zamówienie', rejections: ['Zamówienie odrzucone'])]
final readonly class PlaceOrder             // zdarzenia, polityki i endpointy dopisują się same

/** Czy zamówienie można złożyć: … */
#[Model\Policy(name: 'Limit kredytu klienta')]
final readonly class CreditLimitSpecification // jedyne miejsce z opisem
```

| Atrybut | Gdzie | Co wykrywa sam | Co podajemy ręcznie |
|---|---|---|---|
| `Command` | use case albo metoda kontrolera (operacja frameworka) | endpointy, `emits`, `policies`, limity, powody odmów | nazwa odmowy w `rejections`, zdarzenia bez klasy (tekst) |
| `Policy` | klasa, interfejs albo metoda z regułą | opis: pierwszy akapit docblocka | nazwa, `description`, gdy docblock jest zbyt techniczny |
| `Toggle` | metoda „czy włączone”, klasa albo interfejs przełącznika | | nazwa, `on`, `off`: co się wtedy dzieje, `scope`: dla kogo |
| `Event` | klasa zdarzenia | | nazwa, `domain: false` = zdarzenie techniczne (przerywana ramka) |
| `Automation` | handler | `on`: typy pierwszego parametru `__invoke()`, `calls`: komenda z tej samej klasy, kolejka | `todo` |
| `Screen` | metoda albo klasa kontrolera, komenda konsoli | adres, `calls`, `reads`, `actor` z `#[IsGranted]` | `route` na klasie, powiązania spoza metody |
| `View` | odczyt | endpointy, `from` | `from`, gdy wykrycie nie wystarcza: zdarzenia, odmowy albo komendy |

Każdy atrybut i element z YAML przyjmuje `id`: stały, unikalny kod, np. `id: 'CMD-01'`. Nie zmienia się przy zmianie nazwy klasy albo slajsa.
Na rysunku stoi pod nazwą, w JSON jest w polu `ref`. `modeling:render` ostrzega o powtórzonym kodzie.

Jak działa wykrywanie:

- Zdarzenie komendy: `new Zdarzenie()` w klasie. Zdarzenie nagrane przez encję liczy się tylko, gdy klasa woła też `publish*()` albo `dispatch*()` (poza `publishEvent()`, które wysyła tylko podane zdarzenie).
- Polityka komendy: wstrzyknięta klasa albo wołana metoda z atrybutem `Policy`. Inne wskazujemy w `policies`: `Klasa::class` albo `Klasa::class . '::metoda'`.
- Przy komendzie jest tylko nazwa polityki. Opis stoi raz, w sekcji „Polityki i specyfikacje” z lewej strony diagramów.
- Odmowa: komunikaty z `Result::create(ResultType::…, 'powód')`, także z wyjątków złapanych w use case'ie. Teksty tłumaczy aplikacja, brakujące dopisujemy w `messages`. Bez `rejections` odmowa nazywa się tak jak etykieta `labels.rejection`.
- Widok bez `from`: zasilają go komendy tego samego diagramu, które zapisują (`store()`, `save()`, `remove()`…) encję czytaną przez widok.
- Limit: `RateLimiterFactoryInterface $nazwaLimiter` w use case'ie albo w metodzie kontrolera, która go woła. Liczby pochodzą z `framework.rate_limiter`, nazwa i opis z `policies` w YAML (`limiter:<nazwa>`). Limit logowania działa poza kodem, więc wskazujemy go w `policies` komendy.
- Zdarzenie z innego diagramu, na które reaguje automat, pojawia się jako wejście z dopiskiem `labels.external`.
- Use case to klasa z `__invoke()`, które zwraca `Result`. Handler to usługa z tagiem `messenger.message_handler`.
- Przy kilkunastu i więcej diagramach używaj `--split`, bo Excalidraw nie radzi sobie z dziesiątkami tysięcy elementów w jednym pliku. Plik po usuniętym albo przemianowanym diagramie zostaje, bo mogą w nim być ręczne notatki.
- `modeling:render` ostrzega o use case'ie i handlerze bez atrybutu, o zdarzeniu i polityce bez komendy oraz o widoku bez źródła.

## Przełączniki funkcji

Zachowanie zależne od ustawienia firmy albo aplikacji opisuje `Toggle`, a ścieżki `paths` w komendzie:

```php
#[Model\Toggle(name: 'Podpis elektroniczny', on: 'Bez podpisu nie ma wysyłki.', off: 'Podpis jest dobrowolny.', scope: 'Ustawienie firmy.')]
public function isSignatureRequired(CompanyId $id): bool;

#[Model\Command(slice: 'umowa.wysylka', name: 'Wyślij umowę', emits: ['Umowa wysłana'], rejections: ['Brak podpisu'], paths: [
    SignatureToggle::class . '::isSignatureRequired' => ['on' => ['Brak podpisu']],
])]
```

- Komenda i widok, które wołają tę metodę albo mają wstrzykniętą klasę z `Toggle`, same dostają nazwę przełącznika. Kolor pomarańczowy.
- Zdarzenie albo odmowa z `paths` ma pod ramką warunek, np. „Podpis elektroniczny: włączony”. Wynik spoza `paths` zachodzi w obu stanach.
- Napisy stanów: `labels.toggle_on` i `labels.toggle_off`. Kto ma włączone, wie konfiguracja aplikacji, więc wpisujemy to w `scope`.

## Scenariusze w YAML

Przepływ bez klasy w kodzie (robi go framework, konfiguracja albo człowiek) opisujemy w `modeling.diagrams.<diagram>.elements`:

```yaml
# config/packages/modeling_scenarios.yaml
when@dev:
    modeling:
        diagrams:
            logowanie:
                elements:
                    - { type: automation, slice: blokada, name: Blokada po przekroczeniu limitu, todo: Konta do zablokowania, on: [Logowanie odrzucone], calls: [Zablokuj logowanie] }
                    - { type: command, slice: blokada, name: Zablokuj logowanie, emits: [Logowanie zablokowane], policies: ['limiter:_login_main'] }
```

- `type`: `command`, `view`, `automation`, `screen`. Pozostałe pola jak w atrybutach, `code` to drobny druk pod nazwą.
- Odwołania (`calls`, `reads`, `from`, `on`) wskazują nazwę elementu, jego `key` albo klasę z atrybutem.
- `policies` w YAML to też miejsce na opis reguły bez klasy: klucz, `name`, `description`.

Pozostałe zasady:

- `slice` to `<diagram>.<slajs>`. Powtarzające się wartości trzymaj w stałych aplikacji, np. `slice: Slice::ORDER_PLACE`. Atrybuty elementów można powtarzać w wielu diagramach.
- Bez nazwy na rysunku jest nazwa klasy. Z nazwą klasa schodzi pod spód.
- YAML (`modeling`) trzyma tytuły i kolejność diagramów, slajsów i aktorów. Slajs spoza YAML trafia na koniec z ostrzeżeniem.
- Nowy format z tym samym układem (np. drawio): klasa dziedzicząca po `AbstractGridRenderer`. Inny układ: `ModelRendererInterface`.
- Render wymienia w pliku Excalidraw tylko elementy wygenerowane (`customData.generated` równe `id`). To, co dorysowano albo skopiowano, zostaje i przesuwa się z najbliższą ramką, a przypięta strzałka z ramkami na jej końcach.
- Zmiany w samych wygenerowanych elementach (tekst, kolor, pozycja, usunięcie) przepadają. Gdy ramka zniknie z modelu, notatka przy niej zostaje na miejscu i render o tym ostrzega.
