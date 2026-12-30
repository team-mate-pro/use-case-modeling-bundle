<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

final readonly class Node
{
    /**
     * @param list<string>                                   $code     wiersze techniczne pod nazwą biznesową
     * @param string|null                                    $class    pełna nazwa klasy, `null` gdy elementu nie ma w kodzie
     * @param list<array{label: string, id: ?string, toggle?: true}> $policies `id` wskazuje opis w `Model::$policies`, `null` to zwykły tekst, `toggle` to przełącznik
     * @param list<array{label: string, id: string, on: bool}> $conditions stany przełączników, w których ten wynik zachodzi; pusta lista to każdy stan
     * @param string|null                                    $ref      `id` z atrybutu, stały kod elementu
     */
    public function __construct(
        public string $id,
        public NodeKind $kind,
        public string $slice,
        public string $label,
        public array $code = [],
        public ?string $class = null,
        public ?string $actor = null,
        public array $policies = [],
        public array $conditions = [],
        public ?string $ref = null,
    ) {
    }
}
