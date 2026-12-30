<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit;

use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\DoThing;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\Thing;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\ThingController;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\ThingDone;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\ThingSpecification;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\UnmodeledHandler;
use TeamMatePro\UseCaseModelingBundle\Tests\Unit\Fixtures\UnmodeledUseCase;
use TeamMatePro\UseCaseModelingBundle\Command\InitModelCommand;
use TeamMatePro\UseCaseModelingBundle\Command\RenderModelCommand;
use TeamMatePro\UseCaseModelingBundle\UseCaseModelingBundle;
use TeamMatePro\UseCaseModelingBundle\Model\Model;
use TeamMatePro\UseCaseModelingBundle\Model\ModelBuilder;
use TeamMatePro\UseCaseModelingBundle\Model\Node;
use TeamMatePro\UseCaseModelingBundle\Renderer\ExcalidrawRenderer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/** Bundle jest poza `src/`, więc nie liczy się do pokrycia. */
#[CoversNothing]
final class ModelBuilderTest extends TestCase
{
    public function testEventsPoliciesEndpointsAndLinksComeFromCode(): void
    {
        $model = $this->build();
        $command = self::node($model, 'Zrób rzecz');

        self::assertSame(['DoThing', 'POST /thing'], $command->code);
        self::assertEqualsCanonicalizing(['Rzecz otwarta', 'Reguła rzeczy', 'Limit rzeczy'], array_column($command->policies, 'label'));
        self::assertEqualsCanonicalizing(['Rzecz zrobiona', 'Rzecz zapisana', 'Odmowa'], self::targets($model, 'Zrób rzecz'));
        self::assertSame(['Do zrobienia'], self::targets($model, 'Rzecz zrobiona', 'Lista rzeczy'));
        self::assertSame(['Do zrobienia'], self::targets($model, 'Rzecz zapisana', 'Lista rzeczy'));
        self::assertSame(['Zrób rzecz'], self::targets($model, 'Ekran rzeczy'));
        self::assertSame('ROLE_THING', self::node($model, 'Ekran rzeczy')->actor);
    }

    public function testRejectionReasonsComeFromResultsAndCaughtExceptions(): void
    {
        self::assertSame(['Nie ma rzeczy.', 'Thing "…" is closed.'], self::node($this->build(), 'Odmowa')->code);
    }

    public function testViewIsFedByCommandsWritingTheEntityItReads(): void
    {
        $model = $this->build();

        self::assertContains('Lista rzeczy', self::targets($model, 'Rzecz zrobiona'));
        self::assertContains('Lista rzeczy', self::targets($model, 'Rzecz zapisana'));
    }

    public function testScenarioFromConfigurationLinksToCodeAndToEventsOfOtherDiagrams(): void
    {
        $model = $this->build();

        self::assertSame(['Zadzwoń'], self::targets($model, 'Telefon', diagram: 1));
        self::assertSame(['Rozmowa odbyta'], self::targets($model, 'Zadzwoń', diagram: 1));
        self::assertSame(['Rzeczy do omówienia'], self::targets($model, 'Rzecz zrobiona', diagram: 1));
        self::assertSame(['ThingDone', 'z innego diagramu'], self::node($model, 'Rzecz zrobiona', 1)->code);
        self::assertSame([], self::node($model, 'Zadzwoń', 1)->code);
    }

    public function testUnpublishedEventAndSameMethodNameOfAnotherTypeAreIgnored(): void
    {
        $model = $this->build();

        self::assertSame([], self::targets($model, 'Powtórz rzecz'));
        self::assertSame([['label' => 'Reguła rzeczy', 'id' => ThingSpecification::class]], self::node($model, 'Powtórz rzecz')->policies);
    }

    public function testPolicyIsDescribedOnceAndCommandsShowOnlyItsName(): void
    {
        $model = $this->build();

        self::assertEqualsCanonicalizing(
            ['limiter:thing' => '3 próby na 15 minut.', Thing::class . '::isOpen' => 'Zamkniętej rzeczy nikt nie zmienia.', ThingSpecification::class => 'Opis z docblocka, patrz Thing.'],
            array_column($model->policies, 'description', 'id'),
        );

        $file = (new ExcalidrawRenderer(['system' => 'S', 'commands' => 'C', 'events' => 'E', 'policies' => 'P']))->render($model);
        self::assertSame(1, preg_match_all('/"text": "[^"]*Opis z docblocka/', $file));
        self::assertSame(3, substr_count($file, '"text": "Reguła rzeczy"'));
    }

    public function testCodeMissingFromTheModelIsReported(): void
    {
        $model = $this->build();

        self::assertSame([
            UnmodeledHandler::class . ' handles an event, but has no Automation attribute.',
            UnmodeledUseCase::class . ' is a use case, but has no model attribute.',
        ], $model->warnings);
        self::assertSame([UnmodeledHandler::class, UnmodeledUseCase::class], array_column($model->gaps, 'class'));
    }

    public function testIdFromAttributeIdentifiesElementsEventsAndPolicies(): void
    {
        $model = $this->build();

        self::assertSame('CMD-01', self::node($model, 'Zrób rzecz')->ref);
        self::assertSame('EVT-01', self::node($model, 'Rzecz zrobiona')->ref);
        self::assertSame('EVT-01', self::node($model, 'Rzecz zrobiona', 1)->ref);
        self::assertSame('POL-01', array_column($model->policies, 'ref', 'id')[ThingSpecification::class]);
        self::assertNull(self::node($model, 'Ekran rzeczy')->ref);

        $file = (new ExcalidrawRenderer(['system' => 'S', 'commands' => 'C', 'events' => 'E', 'policies' => 'P']))->render($model);
        self::assertStringContainsString('CMD-01\nDoThing', $file);
        self::assertStringContainsString('POL-01 ThingSpecification', $file);
    }

    public function testRepeatedIdIsReported(): void
    {
        self::assertContains('Id "CMD-01" is used more than once: ' . DoThing::class . ' and Zadzwoń.', $this->builder('CMD-01')->build()->warnings);
    }

    public function testInitProposesAttributesWithoutTouchingFiles(): void
    {
        $file = __DIR__ . '/Fixtures/UnmodeledUseCase.php';
        $before = file_get_contents($file);
        $output = new BufferedOutput();

        (new InitModelCommand($this->builder()))(new SymfonyStyle(new ArrayInput([]), $output));

        self::assertStringContainsString("#[Model\Command(slice: 'todo.unmodeled-use-case', name: 'Unmodeled use case')]", $output->fetch());
        self::assertSame($before, file_get_contents($file));
    }

    public function testSplitWritesOneFilePerDiagramAndKeepsHandDrawnElements(): void
    {
        $directory = sys_get_temp_dir() . '/split-' . bin2hex(random_bytes(6));
        $labels = ['system' => 'System', 'commands' => 'Komendy', 'events' => 'Zdarzenia', 'policies' => 'Polityki', 'toggle_on' => 'on', 'toggle_off' => 'off'];
        $command = new RenderModelCommand($this->builder(), [new ExcalidrawRenderer($labels)], 'excalidraw', $directory . '/model');
        $style = new SymfonyStyle(new ArrayInput([]), new BufferedOutput());

        try {
            $command($style, split: true);
            self::assertFileDoesNotExist($directory . '/model.excalidraw');
            self::assertStringNotContainsString('Rzeczy do omówienia', (string) file_get_contents($directory . '/rzeczy.excalidraw'));
            $file = $directory . '/reczny.excalidraw';
            $scene = json_decode((string) file_get_contents($file), true);
            self::assertIsArray($scene);
            self::assertIsArray($scene['elements']);
            $scene['elements'][] = ['id' => 'note', 'type' => 'text', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10, 'text' => 'Moja notatka'];
            file_put_contents($file, json_encode($scene));
            $command($style, split: true);

            self::assertStringContainsString('Moja notatka', (string) file_get_contents($file));
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    public function testSplitModelKeepsOnlyPoliciesOfItsDiagram(): void
    {
        $models = $this->build()->split();

        self::assertSame(['rzeczy', 'reczny'], array_keys($models));
        self::assertEqualsCanonicalizing(['Rzecz otwarta', 'Reguła rzeczy', 'Limit rzeczy'], array_column($models['rzeczy']->policies, 'label'));
        self::assertSame([], $models['reczny']->policies);
    }

    private function build(): Model
    {
        return $this->builder()->build();
    }

    private function builder(?string $callId = null): ModelBuilder
    {
        $routes = new RouteCollection();
        $routes->add('thing', new Route('/thing', ['_controller' => ThingController::class . '::change'], methods: ['POST']));
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);

        $extension = (new UseCaseModelingBundle())->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        self::assertSame('modeling', $extension->getAlias());
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);
        $config = (new Processor())->processConfiguration($configuration, [[
            'actors' => ['ROLE_THING' => 'Osoba'],
            'labels' => ['external' => 'z innego diagramu'],
            'policies' => ['limiter:thing' => ['name' => 'Limit rzeczy', 'description' => '{limit} próby na {minutes} minut.']],
            'messages' => ['Thing not found.' => 'Nie ma rzeczy.'],
            'diagrams' => [
                'rzeczy' => ['title' => 'Rzeczy', 'slices' => ['zmiana' => 'Zmiana', 'automat' => 'Automat']],
                'reczny' => ['title' => 'Poza kodem', 'slices' => ['rozmowa' => 'Rozmowa'], 'elements' => [
                    ['type' => 'screen', 'slice' => 'rozmowa', 'name' => 'Telefon', 'actor' => 'ROLE_THING', 'calls' => ['Zadzwoń']],
                    ['type' => 'automation', 'slice' => 'rozmowa', 'name' => 'Przypomnienie', 'todo' => 'Rzeczy do omówienia', 'on' => [ThingDone::class], 'calls' => ['Zadzwoń']],
                    ['type' => 'command', 'slice' => 'rozmowa', 'name' => 'Zadzwoń', 'id' => $callId, 'emits' => ['Rozmowa odbyta']],
                ]],
            ],
        ]]);

        return new ModelBuilder(
            $router,
            [__DIR__ . '/Fixtures'],
            $config['actors'],
            $config['diagrams'],
            $config['labels'],
            $config['policies'],
            $config['messages'],
            limiters: ['thing' => ['limit' => 3, 'interval' => '15 minutes']],
        );
    }

    private static function node(Model $model, string $label, int $diagram = 0): Node
    {
        foreach ($model->diagrams[$diagram]->nodes as $node) {
            if ($node->label === $label) {
                return $node;
            }
        }

        self::fail(sprintf('No node "%s".', $label));
    }

    /** @return list<string> */
    private static function targets(Model $model, string $label, string $except = '', int $diagram = 0): array
    {
        $labels = array_column($model->diagrams[$diagram]->nodes, 'label', 'id');
        $targets = [];
        foreach ($model->diagrams[$diagram]->edges as $edge) {
            if ($labels[$edge->from] === $label && $labels[$edge->to] !== $except) {
                $targets[] = $labels[$edge->to];
            }
        }

        return $targets;
    }
}
