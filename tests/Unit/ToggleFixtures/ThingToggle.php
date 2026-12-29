<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\ToggleFixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

interface ThingToggle
{
    #[Model\Toggle('Zgoda na rzecz', 'Rzecz wymaga zgody.', 'Rzecz idzie od razu.', 'Ustawienie firmy.')]
    public function isConsentRequired(): bool;
}
