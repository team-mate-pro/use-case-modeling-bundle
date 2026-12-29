<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

final readonly class Edge
{
    public function __construct(public string $from, public string $to)
    {
    }
}
