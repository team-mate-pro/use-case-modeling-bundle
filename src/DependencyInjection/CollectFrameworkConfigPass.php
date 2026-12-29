<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\DependencyInjection;

use TeamMatePro\UseCaseModelingBundle\Model\ModelBuilder;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** Zbiera z kontenera to, czego nie widać w klasach: handlery Messengera, kolejki wiadomości i limity prób. */
final class CollectFrameworkConfigPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $handlers = [];
        foreach (array_keys($container->findTaggedServiceIds('messenger.message_handler')) as $id) {
            $handlers[] = $container->getDefinition($id)->getClass() ?? $id;
        }

        $queues = [];
        if ($container->hasDefinition('messenger.senders_locator')) {
            $queues = $container->getDefinition('messenger.senders_locator')->getArgument(0);
        }

        $limiters = [];
        foreach ($container->getDefinitions() as $id => $definition) {
            if (str_starts_with($id, 'limiter.') && isset($definition->getArguments()['index_0']['limit'])) {
                $config = $definition->getArguments()['index_0'];
                $limiters[substr($id, 8)] = ['limit' => $config['limit'], 'interval' => $config['interval'] ?? ''];
            }
        }

        $container->getDefinition(ModelBuilder::class)
            ->setArgument('$handlers', $handlers)
            ->setArgument('$queues', $queues)
            ->setArgument('$limiters', $limiters);
    }
}
