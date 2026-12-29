<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\Contracts\Collection\Result;

final readonly class UnmodeledUseCase
{
    /** @return Result<array<int|string, mixed>|object> */
    public function __invoke(): Result
    {
        return Result::create();
    }
}
