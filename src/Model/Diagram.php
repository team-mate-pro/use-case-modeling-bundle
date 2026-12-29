<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

final readonly class Diagram
{
    /**
     * @param array<string, string> $slices klucz => tytuł, w kolejności rysowania
     * @param array<string, string> $actors klucz => nazwa, w kolejności rysowania
     * @param list<Node>            $nodes
     * @param list<Edge>            $edges
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $slices,
        public array $actors,
        public array $nodes,
        public array $edges,
    ) {
    }
}
