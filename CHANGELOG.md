# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.4.1] - 2026-12-31

### Fixed

- Komenda, która wysyła tylko własne zdarzenie przez `publishEvent()`, nie pokazuje już zdarzeń nagranych w encji

## [1.4.0] - 2026-12-30

### Added

- Opcja `--split`: osobny plik na każdy diagram, więc duży projekt da się otworzyć w Excalidraw

## [1.3.2] - 2026-12-30

### Fixed

- Render dużego projektu nie zawiesza się na szukaniu powodów odmowy w złapanych wyjątkach
- Komenda nie dostaje już zdarzeń, reguł i powodów odmowy z obcych klas, które mają metodę o tej samej nazwie

## [1.3.1] - 2026-12-30

### Changed

- Kolejny render czyta tylko zmienione pliki, więc w dużym projekcie trwa znacznie krócej

## [1.3.0] - 2026-12-30

### Added

- Stały kod elementu (np. CMD-01) na diagramie i w JSON, z ostrzeżeniem o powtórzonym kodzie

## [1.2.0] - 2026-12-29

### Added

- Przełączniki funkcji na diagramie: opis obu stanów oraz zdarzenia i odmowy, które zachodzą tylko w jednym z nich

## [1.1.0] - 2026-12-29

### Changed

- Paczka działa od PHP 8.3 i Symfony 7.4, dotąd wymagała PHP 8.5 i Symfony 8

### Fixed

- Odpowiedź `ResultType::ACCEPTED` nie jest już rysowana jako odmowa

## [1.0.0] - 2026-12-29

### Added

- `modeling:render`: diagramy Event Modeling w Excalidraw albo JSON, z atrybutów PHP i kodu use case'ów
- Wykrywanie z kodu zdarzeń, polityk, endpointów, powodów odmów, limitów prób, kolejek i źródeł widoków
- Scenariusze i reguły bez klasy w kodzie opisane w YAML
- `modeling:render --check`: błąd, gdy use case albo handler nie ma atrybutu
- `modeling:init`: propozycje brakujących atrybutów
- Dorysowane w Excalidraw elementy zostają po ponownym renderze

[Unreleased]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/compare/v1.4.1...main
[1.4.1]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.4.1
[1.4.0]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.4.0
[1.3.2]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.3.2
[1.3.1]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.3.1
[1.3.0]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.3.0
[1.2.0]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.2.0
[1.1.0]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.1.0
[1.0.0]: https://gitlab.team-mate.pl/sh/use-case-modeling-bundle/-/tags/v1.0.0
