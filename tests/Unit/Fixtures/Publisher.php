<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

final readonly class Publisher
{
    public function publish(object ...$events): void
    {
    }

    public function publishEvent(object ...$events): void
    {
    }
}
