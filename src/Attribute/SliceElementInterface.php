<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

/**
 * Element rysowany w slajsie. `slice` to `<diagram>.<slajs>`, np. `zamowienie.zlozenie`.
 * Tytuły i kolejność slajsów są w konfiguracji `modeling.diagrams`.
 */
interface SliceElementInterface
{
    public string $slice { get; }

    public ?string $name { get; }
}
