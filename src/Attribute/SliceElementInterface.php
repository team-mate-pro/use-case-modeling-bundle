<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

/**
 * Element rysowany w slajsie. `slice` to `<diagram>.<slajs>`, np. `zamowienie.zlozenie`.
 * Tytuły i kolejność slajsów są w konfiguracji `modeling.diagrams`.
 * Każdy element ma pola `slice` i `name`. Interfejs ich nie deklaruje, bo to wymaga PHP 8.4.
 */
interface SliceElementInterface
{
}
