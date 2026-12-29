<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Command;

use TeamMatePro\UseCaseModelingBundle\Model\ModelBuilder;
use TeamMatePro\UseCaseModelingBundle\Renderer\ExcalidrawRenderer;
use TeamMatePro\UseCaseModelingBundle\Renderer\HandDrawnMerger;
use TeamMatePro\UseCaseModelingBundle\Renderer\ModelRendererInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand('modeling:render', 'Render Event Modeling diagrams from PHP attributes')]
final readonly class RenderModelCommand
{
    /** @param iterable<ModelRendererInterface> $renderers */
    public function __construct(
        private ModelBuilder $builder,
        private iterable $renderers,
        private string $defaultFormat,
        private string $output,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Output format, default from modeling.renderer')] ?string $format = null,
        #[Option('Write nothing, fail when the code and the model do not match')] bool $check = false,
    ): int {
        $format ??= $this->defaultFormat;
        $formats = [];
        foreach ($this->renderers as $renderer) {
            $formats[$renderer->getFormat()] = $renderer;
        }

        if (!isset($formats[$format])) {
            $io->error(sprintf('Unknown format "%s". Available: %s.', $format, implode(', ', array_keys($formats))));

            return Command::FAILURE;
        }

        $model = $this->builder->build();
        foreach ($model->warnings as $warning) {
            $io->warning($warning);
        }

        if ($check) {
            if ($model->warnings !== []) {
                $io->error(sprintf('%d problems. `modeling:init` proposes missing attributes.', count($model->warnings)));

                return Command::FAILURE;
            }

            $io->success(sprintf('%d diagrams match the code.', count($model->diagrams)));

            return Command::SUCCESS;
        }

        $file = $this->output . '.' . $format;
        $content = $formats[$format]->render($model);

        // Plik, którego nie da się odczytać, przerywa komendę: nie nadpisujemy czyjegoś rysunku.
        if ($formats[$format] instanceof ExcalidrawRenderer && is_file($file)) {
            [$content, $warnings] = (new HandDrawnMerger())->merge($content, (new Filesystem())->readFile($file));
            foreach ($warnings as $warning) {
                $io->warning($warning);
            }
        }

        (new Filesystem())->dumpFile($file, $content);

        // Z kontenera piszemy jako root: bez tego użytkownik nie zapisze w pliku tego, co dorysował.
        if (posix_geteuid() === 0) {
            (new Filesystem())->chown($file, (int) fileowner(dirname($file)));
            (new Filesystem())->chgrp($file, (int) filegroup(dirname($file)));
        }

        $io->success(sprintf('%d diagrams: %s', count($model->diagrams), $file));

        return Command::SUCCESS;
    }
}
