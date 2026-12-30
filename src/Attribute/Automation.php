<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/** Automat: zdarzenie -> widok „do zrobienia” -> automat -> komenda. */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class Automation implements SliceElementInterface
{
    /**
     * @param string       $todo  nazwa widoku „do zrobienia”
     * @param list<string> $on    zdarzenia, które uruchamiają automat; puste oznacza typy pierwszego parametru `__invoke()`
     * @param list<string> $calls klasy komend; puste oznacza komendę z tej samej klasy
     */
    public function __construct(
        public string $slice,
        public ?string $name = null,
        public string $todo = 'To do',
        public array $on = [],
        public array $calls = [],
        public ?string $id = null,
    ) {
    }
}
