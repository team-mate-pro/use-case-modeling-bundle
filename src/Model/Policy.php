<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

/** Polityka, specyfikacja albo przełącznik, opisane raz, na swojej klasie lub metodzie. Komendy odwołują się do nich przez `id`. */
final readonly class Policy
{
    /**
     * @param string $id `Klasa` albo `Klasa::metoda`
     * @param string|null $ref `id` z atrybutu, stały kod polityki
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public string $code,
        public bool $toggle = false,
        public ?string $ref = null,
    ) {
    }
}
