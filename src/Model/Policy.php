<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

/** Polityka albo specyfikacja opisana raz, na swojej klasie lub metodzie. Komendy odwołują się do niej przez `id`. */
final readonly class Policy
{
    /** @param string $id `Klasa` albo `Klasa::metoda` */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public string $code,
    ) {
    }
}
