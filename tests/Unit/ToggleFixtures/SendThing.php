<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit\ToggleFixtures;

use TeamMatePro\Contracts\Collection\Result;
use TeamMatePro\UseCaseModelingBundle\Attribute as Model;

#[Model\Command(
    'przelacznik.wysylka',
    'Wyślij rzecz',
    emits: ['Rzecz wysłana', 'Zgoda zapisana'],
    rejections: ['Brak zgody'],
    paths: [ThingToggle::class . '::isConsentRequired' => ['on' => ['Zgoda zapisana', 'Brak zgody'], 'off' => ['Literówka']]],
)]
#[Model\View('przelacznik.wysylka', 'Czy trzeba zgody', from: ['Rzecz wysłana'])]
final readonly class SendThing
{
    public function __construct(private ThingToggle $toggle)
    {
    }

    /** @return Result<array<int|string, mixed>|object> */
    public function __invoke(): Result
    {
        return Result::create()->withItem((object) ['consent' => $this->toggle->isConsentRequired()]);
    }
}
