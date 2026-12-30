<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;
use DomainException;
use TeamMatePro\Contracts\Collection\Result;
use TeamMatePro\Contracts\Collection\ResultType;

#[Model\Command('rzeczy.zmiana', 'Zrób rzecz', rejections: ['Odmowa'], id: 'CMD-01')]
final readonly class DoThing
{
    public function __construct(private ThingSpecification $specification, private Publisher $publisher, private ThingRepository $things)
    {
    }

    /** @return Result<array<int|string, mixed>|object> */
    public function __invoke(): Result
    {
        $thing = new Thing();

        if (!$thing->isOpen()) {
            return Result::create(ResultType::NOT_FOUND, 'Thing not found.');
        }

        try {
            $thing->record();
        } catch (DomainException $e) {
            return Result::create(ResultType::FAILURE, $e->getMessage());
        }

        $this->things->store($thing);
        $this->publisher->publish(new ThingDone(), ...$thing->events);

        if ($thing->events === []) {
            return Result::create(ResultType::ACCEPTED, 'Queued, not a rejection.');
        }

        return Result::create(ResultType::SUCCESS, 'Not a rejection.')->withItem($this->specification);
    }
}
