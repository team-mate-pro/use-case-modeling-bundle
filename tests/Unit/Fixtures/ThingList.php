<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

#[Model\View('rzeczy.zmiana', 'Lista rzeczy')]
final readonly class ThingList
{
    public function __construct(public ThingRepository $things)
    {
    }
}
