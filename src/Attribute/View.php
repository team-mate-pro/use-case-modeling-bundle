<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/** Widok (model odczytu): use case odczytu, interfejs query albo klasa, która sama czyta dane. */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class View implements SliceElementInterface
{
    /** @param list<string> $from zdarzenia zasilające widok; klasa komendy oznacza wszystkie jej zdarzenia domenowe */
    public function __construct(
        public string $slice,
        public ?string $name = null,
        public array $from = [],
        public ?string $id = null,
    ) {
    }
}
