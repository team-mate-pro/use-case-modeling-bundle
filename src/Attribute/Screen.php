<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/**
 * Ekran na metodzie kontrolera (adres z routera), na klasie (wtedy adres przez `route`) albo na komendzie konsoli.
 * Komendy i widoki, których metoda używa (parametry, wstrzyknięte usługi), łączą się same, jeśli są w tym diagramie.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Screen implements SliceElementInterface
{
    /**
     * @param string|null  $actor klucz z `modeling.actors`; bez podania rola z `#[IsGranted]` metody albo klasy
     * @param list<string> $calls klasy komend, których metoda sama nie używa
     * @param list<string> $reads klasy widoków, których metoda sama nie używa
     * @param string|null  $route nazwa trasy, gdy atrybut stoi na klasie
     */
    public function __construct(
        public string $slice,
        public ?string $name = null,
        public ?string $actor = null,
        public array $calls = [],
        public array $reads = [],
        public ?string $route = null,
        public ?string $id = null,
    ) {
    }
}
