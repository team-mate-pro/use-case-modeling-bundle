# Architektura i decyzje

Użycie i lista atrybutów: [README.md](../README.md).

## Cel

Diagram Event Modeling powstaje z kodu. Programista dodaje atrybuty na use case'ach, zdarzeniach, widokach
i ekranach, a komenda `modeling:render` składa z nich rysunek.

## Przepływ

```
atrybuty w src/ + kod w src/ (CodeIndex) + modeling.yaml + router
        -> ModelBuilder -> Model (diagramy, elementy, krawędzie, ostrzeżenia)
        -> ModelRendererInterface -> plik .excalidraw albo .json
```

`Model` nie zna współrzędnych ani kolorów. Układ liczy `AbstractGridRenderer`, a `ExcalidrawRenderer` dostarcza
tylko prymitywy: ramkę, strzałkę, linię, tekst, aktora, zębatkę i znak odmowy.

## Decyzje

### Atrybuty w kodzie produkcyjnym, pakiet tylko dev

PHP ładuje klasę atrybutu dopiero przy `newInstance()`. Symfony tworzy atrybuty kontrolera, ale wcześniej sprawdza
`class_exists()`. Bundle jest w `require-dev`, w `bundles.php` tylko dla `dev`, a konfiguracja jest pod `when@dev`.

Sprawdzone na działającej aplikacji po `composer install --no-dev`: cache `prod` się buduje, endpointy z atrybutami odpowiadają.

Ryzyko: biblioteka, która woła `newInstance()` na wszystkich atrybutach bez sprawdzenia klasy, rzuci błąd na produkcji.

### Podział: atrybuty i YAML

- Atrybuty: nazwa, miejsce na rysunku i to, czego nie widać w kodzie (nazwy odmów, zdarzenia bez klasy).
- Kod: zdarzenia, polityki, limity, powody odmów, endpointy, połączenia ekranów i widoków. Czyta go `CodeIndex` (nikic/php-parser).
- YAML: to, czego nie wie żadna klasa, czyli tytuły i kolejność diagramów, slajsów i aktorów, podpisy pasów, renderer,
  a także scenariusze i reguły bez klasy (`elements`, `policies`).
- Kolejność wpisów w YAML to kolejność na rysunku. Slajs spoza YAML trafia na koniec z ostrzeżeniem.

### Nazwy

Główna etykieta to nazwa biznesowa po polsku, pod nią nazwa klasy i endpointy. Bez nazwy biznesowej etykietą jest nazwa klasy.

### Endpointy z routera

Endpoint należy do use case'u, gdy metoda kontrolera ma ten use case w parametrze. Nie wpisujemy adresów ręcznie,
więc zmiana trasy sama trafia na rysunek. Use case wstrzyknięty przez konstruktor albo wołany z CLI nie dostaje adresu.

### Cache faktów z kodu

Parsowanie całego `src/` to większość czasu renderu. Fakty o klasie zależą tylko od treści jej pliku, więc `CodeIndex`
trzyma je w `%kernel.cache_dir%/modeling/code-index` pod skrótem treści i parsuje tylko zmienione pliki.
Nie używamy daty pliku, bo myli się po zmianie gałęzi. Połączenia między klasami powstają z faktów przy każdym renderze.
Cache unieważnia zmiana `CodeIndex`, wersji PHP albo php-parsera. Czyści go też `cache:clear`.

### Rodzaje zdarzeń

| Rodzaj | Zapis | Rysunek |
|---|---|---|
| Domenowe z klasą | `OrderPlaced::class` w `emits` | żółta ramka, pod spodem klasa |
| Domenowe bez klasy | tekst w `emits` | żółta ramka, „brak klasy zdarzenia” |
| Techniczne | `#[Model\Event(domain: false)]` | blada, przerywana ramka |
| Odmowa | tekst w `rejections` | żółta ramka z ikoną X |

Ikona X oznacza tylko scenariusz negatywny. Koniec udanego potoku jej nie ma.

### Polityki

Polityka ma nazwę i opis raz, na swojej klasie albo metodzie. Komendy pokazują samą nazwę, a pełny opis jest w legendzie
z lewej strony. Bez `description` opisem jest pierwszy akapit docblocka, bez odwołań do zadań i ADR w nawiasach.
Reguła jednorazowa to zwykły tekst, bez wpisu w legendzie.

### Przełączniki funkcji

`Toggle` działa jak `Policy`: nazwa przy komendzie, opis raz w legendzie. Kod mówi, kto sprawdza przełącznik, ale nie mówi,
które zdarzenie należy do którego stanu, bo gałęzie bywają w encji albo w innej klasie. Dlatego `paths` wpisujemy ręcznie,
a render ostrzega o wyniku, którego komenda nie ma. Stan jest napisem pod wynikiem, a nie osobną strzałką: strzałek jest już dużo.

### Format wyjściowy

- `excalidraw`: rysunek. Identyfikatory są stałe, a ramki mają w `customData` rodzaj i klasę elementu.
- `json`: ten sam model bez geometrii, dla AI i skryptów.
- `drawio`: nie ma. Wymaga klasy dziedziczącej po `AbstractGridRenderer`.

### Wygląd

- Nagłówki sekcji i strzałki: najniższe „sloppiness”, najcieńsza kreska. Ramki elementów zostają odręczne.
- Strzałki biegną osobnymi torami w marginesach pasów, żeby się nie zlewały.
- Aktor i znak X to natywne kształty Excalidraw. Zębatka to `resources/cog.svg` osadzony w pliku.

## Ograniczenia

- Render zachowuje dorysowane elementy, ale poprawki w wygenerowanych ramkach przepadają. Obwódka wokół kilku ramek
  przesuwa się, ale nie zmienia rozmiaru.
- Typ odbiorcy wywołania znamy dla pól, parametrów, wywołań statycznych i zmiennych przypisanych z `new` albo z metody
  z zadeklarowanym typem. Dla reszty (np. element pętli) powiązanie powstaje tylko, gdy metodę o tej nazwie ma
  jedna klasa. Gdy ma ją kilka, zdarzenie albo regułę trzeba wpisać w atrybucie (`emits`, `policies`).
- Nazwy odmów i scenariusze z YAML są wpisane ręcznie. Powody odmów z kodu stoją przy pierwszej odmowie komendy.
- Widok bez `from` dostaje strzałki od wszystkich zdarzeń komend zapisujących jego encję.
- Operacja frameworka (logowanie, kod 2FA, przełączenie konta) ma atrybut na najbliższej klasie albo metodzie kontrolera.
- Brak legendy symboli, notatek i ręcznej kolejności elementów w slajsie.
- Tory strzałek powtarzają się po 6 zdarzeniach w diagramie, wtedy linie mogą się nałożyć.
- Skaner zakłada jedną klasę na plik i unikalną krótką nazwę klasy w slajsie.

## Do ustalenia

Czy zdarzenia techniczne zostają na rysunku, czy je ukrywamy (np. opcją).
