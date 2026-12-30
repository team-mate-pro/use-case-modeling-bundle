<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Command;

use TeamMatePro\UseCaseModelingBundle\Model\Gap;
use TeamMatePro\UseCaseModelingBundle\Model\ModelBuilder;
use TeamMatePro\UseCaseModelingBundle\Model\NodeKind;
use ReflectionClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

/** Szkielet atrybutów dla use case'ów i handlerów, których nie ma w modelu. Nazwę i slajs poprawia człowiek. */
#[AsCommand('modeling:init', 'Propose model attributes for use cases and event handlers without them')]
final readonly class InitModelCommand
{
    public function __construct(private ModelBuilder $builder)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Write the attributes into the files')] bool $write = false,
        #[Option('Diagram key for the new elements')] string $diagram = 'todo',
    ): int {
        $gaps = $this->builder->build()->gaps;

        if ($gaps === []) {
            $io->success('Every use case and event handler has a model attribute.');

            return Command::SUCCESS;
        }

        foreach ($gaps as $gap) {
            $attributes = self::attributes($gap, $diagram);
            $io->section($gap->class);
            $io->writeln($attributes);

            if ($write) {
                self::insert($gap->class, $attributes);
            }
        }

        if (!$write) {
            $io->note('Nothing was changed. Use --write to add these attributes, then set names and slices.');
        }

        return Command::SUCCESS;
    }

    /** @return list<string> */
    private static function attributes(Gap $gap, string $diagram): array
    {
        $words = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', basename(str_replace('\\', '/', $gap->class))));
        $arguments = sprintf("slice: '%s.%s', name: '%s'", $diagram, str_replace(' ', '-', $words), ucfirst($words));
        $attributes = [sprintf('#[Model\Command(%s)]', $arguments)];

        if ($gap->kind === NodeKind::Automation) {
            array_unshift($attributes, sprintf('#[Model\Automation(%s)]', $arguments));
        }

        return $attributes;
    }

    /**
     * ponytail: wstawianie tekstem, klasa w swoim pliku i co najmniej jedna linia `use` albo pusta linia po `namespace`.
     *
     * @param list<string> $attributes
     */
    private static function insert(string $class, array $attributes): void
    {
        $file = (string) (new ReflectionClass($class))->getFileName();
        $code = (new Filesystem())->readFile($file);
        $import = 'use TeamMatePro\UseCaseModelingBundle\Attribute as Model;';

        if (!str_contains($code, $import)) {
            $code = (string) preg_replace('/^(namespace [^;]+;\n\n)(use )?/m', '$1' . $import . "\n" . '$2', $code, 1);
            // Bez innych importów zostaje pusta linia przed klasą.
            $code = (string) preg_replace('/^(' . preg_quote($import, '/') . '\n)(?!use |\n)/m', "$1\n", $code, 1);
        }

        $code = (string) preg_replace_callback(
            '/^(?:#\[[^\n]*\n)*(?:final |abstract |readonly )*class /m',
            static fn (array $match): string => implode("\n", $attributes) . "\n" . $match[0],
            $code,
            1,
        );
        (new Filesystem())->dumpFile($file, $code);
    }
}
