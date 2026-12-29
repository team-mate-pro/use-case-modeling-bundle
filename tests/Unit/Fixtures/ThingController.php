<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_THING')]
final class ThingController
{
    public function __construct(private readonly RateLimiterFactoryInterface $thingLimiter)
    {
    }

    #[Model\Screen('rzeczy.zmiana', 'Ekran rzeczy')]
    public function change(DoThing $doThing): void
    {
        $this->thingLimiter->create()->consume();
        $doThing();
    }
}
