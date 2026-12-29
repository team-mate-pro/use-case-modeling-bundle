<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

final readonly class Node
{
    /**
     * @param list<string>                                   $code     wiersze techniczne pod nazwą biznesową
     * @param string|null                                    $class    pełna nazwa klasy, `null` gdy elementu nie ma w kodzie
     * @param list<array{label: string, id: ?string}>         $policies `id` wskazuje opis w `Model::$policies`, `null` to zwykły tekst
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
    ) {
    }
}
