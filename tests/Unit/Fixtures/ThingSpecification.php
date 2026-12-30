<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

/**
 * Opis z docblocka (ADR-0001), patrz `Thing`.
 *
 * Drugi akapit nie trafia do legendy.
 */
#[Model\Policy('Reguła rzeczy', id: 'POL-01')]
final readonly class ThingSpecification
{
}
