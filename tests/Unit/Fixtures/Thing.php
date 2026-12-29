<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;
use Doctrine\ORM\Mapping as ORM;
use DomainException;

#[ORM\Entity]
final class Thing
{
    /** @var list<object> */
    public array $events = [];

    /** @throws DomainException */
    public function record(): void
    {
        if ($this->events !== []) {
            throw new DomainException(sprintf('Thing "%s" is closed.', 'a'));
        }

        $this->events[] = new ThingRecorded();
    }

    #[Model\Policy('Rzecz otwarta', 'Zamkniętej rzeczy nikt nie zmienia.')]
    public function isOpen(): bool
    {
        return true;
    }
}
