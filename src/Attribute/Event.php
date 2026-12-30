<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/** Nazwa zdarzenia. `domain: false` to zdarzenie techniczne, które istnieje tylko w kodzie. */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Event
{
    public function __construct(
        public ?string $name = null,
        public bool $domain = true,
        public ?string $id = null,
    ) {
    }
}
