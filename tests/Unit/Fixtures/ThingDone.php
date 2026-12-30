<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

#[Model\Event('Rzecz zrobiona', id: 'EVT-01')]
final readonly class ThingDone
{
}
