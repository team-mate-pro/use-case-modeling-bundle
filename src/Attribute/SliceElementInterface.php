<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

/**
 * Element rysowany w slajsie. `slice` to `<diagram>.<slajs>`, np. `zamowienie.zlozenie`.
 * Tytuły i kolejność slajsów są w konfiguracji `modeling.diagrams`.
 * `id` to stały, unikalny kod elementu (np. `CMD-01`), niezależny od nazwy klasy i slajsa. Mają go też `Event`, `Policy` i `Toggle`.
 * Każdy element ma pola `slice`, `name` i `id`. Interfejs ich nie deklaruje, bo to wymaga PHP 8.4.
 */
interface SliceElementInterface
{
}
