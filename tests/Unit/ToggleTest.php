<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use TeamMatePro\UseCaseModelingBundle\Model\Model;
use TeamMatePro\UseCaseModelingBundle\Model\ModelBuilder;
use TeamMatePro\UseCaseModelingBundle\Model\Node;
use TeamMatePro\UseCaseModelingBundle\Renderer\ExcalidrawRenderer;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\ToggleFixtures\ThingToggle;

#[CoversNothing]
final class ToggleTest extends TestCase
{
    private const string REF = ThingToggle::class . '::isConsentRequired';

    public function testCommandAndViewCheckingTheToggleShowItAndTheLegendDescribesBothStates(): void
    {
        $model = $this->build();
        $toggle = ['label' => 'Zgoda na rzecz', 'id' => self::REF, 'toggle' => true];

        self::assertSame([$toggle], self::node($model, 'Wyślij rzecz')->policies);
        self::assertSame([$toggle], self::node($model, 'Czy trzeba zgody')->policies);
        self::assertCount(1, $model->policies);
        self::assertTrue($model->policies[0]->toggle);
        self::assertSame("Ustawienie firmy.\nwłączony: Rzecz wymaga zgody.\nwyłączony: Rzecz idzie od razu.", $model->policies[0]->description);
    }

    public function testOutcomeOfOneStateCarriesItsConditionAndOthersDoNot(): void
    {
        $model = $this->build();
        $on = [['label' => 'Zgoda na rzecz: włączony', 'id' => self::REF, 'on' => true]];

        self::assertSame($on, self::node($model, 'Zgoda zapisana')->conditions);
        self::assertSame($on, self::node($model, 'Brak zgody')->conditions);
        self::assertSame([], self::node($model, 'Rzecz wysłana')->conditions, 'An outcome missing from "paths" happens in both states');

        $file = (new ExcalidrawRenderer(['system' => 'S', 'commands' => 'C', 'events' => 'E', 'policies' => 'P']))->render($model);
        self::assertSame(2, preg_match_all('/"text": "Zgoda na rzecz: włączony"/', $file));
    }

    public function testPathToAnUnknownOutcomeIsReported(): void
    {
        self::assertSame(
            ['przelacznik.wysylka/SendThing#command: "Literówka" from "paths" is neither an event nor a rejection of this command.'],
            $this->build()->warnings,
        );
    }

    private function build(): Model
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn(new RouteCollection());

        return (new ModelBuilder(
            $router,
            [__DIR__ . '/ToggleFixtures'],
            [],
            ['przelacznik' => ['title' => 'Przełącznik', 'slices' => ['wysylka' => 'Wysyłka']]],
            ['no_class' => 'brak klasy', 'rejection' => 'Odmowa', 'queue' => 'kolejka', 'limiter' => '', 'external' => '', 'toggle_on' => 'włączony', 'toggle_off' => 'wyłączony'],
        ))->build();
    }

    private static function node(Model $model, string $label): Node
    {
        return array_find($model->diagrams[0]->nodes, static fn (Node $node): bool => $node->label === $label)
            ?? self::fail(sprintf('No node "%s".', $label));
    }
}
