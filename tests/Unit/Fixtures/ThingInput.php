<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

final readonly class ThingInput
{
    /** Ta sama nazwa co `Thing::isOpen()`: nie może dać polityki. */
    public function isOpen(): bool
    {
        return true;
    }
}
