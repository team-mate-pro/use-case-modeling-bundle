<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle;

use TeamMatePro\UseCaseModelingBundle\Command\InitModelCommand;
use TeamMatePro\UseCaseModelingBundle\Command\RenderModelCommand;
use TeamMatePro\UseCaseModelingBundle\DependencyInjection\CollectFrameworkConfigPass;
use TeamMatePro\UseCaseModelingBundle\Model\ModelBuilder;
use TeamMatePro\UseCaseModelingBundle\Renderer\ExcalidrawRenderer;
use TeamMatePro\UseCaseModelingBundle\Renderer\JsonRenderer;
use TeamMatePro\UseCaseModelingBundle\Renderer\ModelRendererInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class UseCaseModelingBundle extends AbstractBundle
{
    protected string $extensionAlias = 'modeling';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('renderer')->defaultValue('excalidraw')->info('Format domyślny: excalidraw, json albo własny renderer')->end()
                ->scalarNode('output')->defaultValue('%kernel.project_dir%/_modeling/model')->info('Ścieżka pliku bez rozszerzenia')->end()
                ->arrayNode('paths')->scalarPrototype()->end()->defaultValue(['%kernel.project_dir%/src'])->end()
                ->arrayNode('labels')->addDefaultsIfNotSet()->children()
                    ->scalarNode('system')->defaultValue('System')->end()
                    ->scalarNode('commands')->defaultValue('Commands and views')->end()
                    ->scalarNode('events')->defaultValue('Events')->end()
                    ->scalarNode('policies')->defaultValue('Policies and specifications')->end()
                    ->scalarNode('no_class')->defaultValue('no event class')->end()
                    ->scalarNode('rejection')->defaultValue('Rejected')->end()
                    ->scalarNode('external')->defaultValue('from another diagram')->end()
                    ->scalarNode('toggle_on')->defaultValue('on')->end()
                    ->scalarNode('toggle_off')->defaultValue('off')->end()
                    ->scalarNode('queue')->defaultValue('queue')->end()
                    ->scalarNode('limiter')->defaultValue('{limit} attempts in {minutes} minutes')->end()
                ->end()->end()
                ->arrayNode('policies')->info('Polityki bez klasy w kodzie; klucz `limiter:<nazwa>` opisuje limit z framework.rate_limiter')
                    ->normalizeKeys(false)->useAttributeAsKey('key')->arrayPrototype()->children()
                        ->scalarNode('name')->isRequired()->end()
                        ->scalarNode('description')->isRequired()->end()
                    ->end()->end()->end()
                ->arrayNode('messages')->info('Komunikat odmowy z kodu => tekst na rysunku, gdy aplikacja go nie tłumaczy')
                    ->normalizeKeys(false)->useAttributeAsKey('key')->scalarPrototype()->end()->end()
                ->arrayNode('actors')->normalizeKeys(false)->useAttributeAsKey('key')->scalarPrototype()->end()->end()
                ->arrayNode('diagrams')->normalizeKeys(false)->useAttributeAsKey('key')->arrayPrototype()->children()
                    ->scalarNode('title')->defaultNull()->end()
                    ->arrayNode('slices')->normalizeKeys(false)->useAttributeAsKey('key')->scalarPrototype()->end()->end()
                    ->arrayNode('elements')->info('Scenariusze bez klasy w kodzie, elementy jak w atrybutach')->arrayPrototype()->children()
                        ->enumNode('type')->values(['command', 'view', 'automation', 'screen'])->isRequired()->end()
                        ->scalarNode('slice')->isRequired()->end()
                        ->scalarNode('name')->isRequired()->end()
                        ->scalarNode('key')->defaultNull()->info('Klucz do odwołań, domyślnie nazwa')->end()
                        ->scalarNode('id')->defaultNull()->info('Stały, unikalny kod elementu, np. CMD-01')->end()
                        ->scalarNode('actor')->defaultNull()->end()
                        ->scalarNode('route')->defaultNull()->end()
                        ->scalarNode('todo')->defaultValue('To do')->end()
                        ->arrayNode('code')->scalarPrototype()->end()->end()
                        ->arrayNode('emits')->scalarPrototype()->end()->end()
                        ->arrayNode('rejections')->scalarPrototype()->end()->end()
                        ->arrayNode('policies')->scalarPrototype()->end()->end()
                        ->arrayNode('from')->scalarPrototype()->end()->end()
                        ->arrayNode('on')->scalarPrototype()->end()->end()
                        ->arrayNode('calls')->scalarPrototype()->end()->end()
                        ->arrayNode('reads')->scalarPrototype()->end()->end()
                    ->end()->end()->end()
                ->end()->end()->end()
            ->end();
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(ModelRendererInterface::class)->addTag('modeling.renderer');

        $labels = $config['labels'];
        $services = $container->services();
        $services->set(ExcalidrawRenderer::class)->args([$labels])->tag('modeling.renderer');
        $services->set(JsonRenderer::class)->tag('modeling.renderer');
        $services->set(ModelBuilder::class)->args([service('router'), $config['paths'], $config['actors'], $config['diagrams'], $labels, $config['policies'], $config['messages'], service('translator')->nullOnInvalid()])
            ->arg('$cacheFile', '%kernel.cache_dir%/modeling/code-index');
        $services->set(RenderModelCommand::class)
            ->args([service(ModelBuilder::class), tagged_iterator('modeling.renderer'), $config['renderer'], $config['output']])
            ->autoconfigure();
        $services->set(InitModelCommand::class)->args([service(ModelBuilder::class)])->autoconfigure();
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new CollectFrameworkConfigPass());
    }
}
