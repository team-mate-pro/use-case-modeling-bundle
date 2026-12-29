<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

final readonly class UnmodeledHandler
{
    public function __invoke(ThingDone $event): void
    {
    }
}
