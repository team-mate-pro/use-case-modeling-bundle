<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/**
 * Polityka albo specyfikacja: nazwa i opis w jednym miejscu, na klasie, interfejsie albo metodzie, która ją sprawdza.
 * Komenda, która wstrzykuje tę klasę albo woła tę metodę, dostaje na rysunku samą nazwę. Opis trafia do legendy.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Policy
{
    /** @param string|null $description bez podania: pierwszy akapit docblocka */
    public function __construct(public ?string $name = null, public ?string $description = null, public ?string $id = null)
    {
    }
}
