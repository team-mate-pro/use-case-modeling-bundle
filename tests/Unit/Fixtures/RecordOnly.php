<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures;

use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

/** Nagrywa zdarzenie w encji, ale go nie publikuje: `publishEvent()` wysyła tylko podane zdarzenie. */
#[Model\Automation('rzeczy.automat', 'Automat', todo: 'Do zrobienia')]
#[Model\Command('rzeczy.automat', 'Powtórz rzecz', policies: [ThingSpecification::class])]
final readonly class RecordOnly
{
    public function __construct(private Publisher $publisher)
    {
    }

    public function __invoke(ThingDone|ThingRecorded $event, ?ThingInput $input = null): void
    {
        if ($input?->isOpen() === true) {
            (new Thing())->record();
        }

        $this->publisher->publishEvent($event);
    }
}
