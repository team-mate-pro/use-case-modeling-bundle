<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

/** Klasa bez atrybutu modelu: `modeling:init` proponuje dla niej atrybuty. */
final readonly class Gap
{
    /** @param NodeKind::Command|NodeKind::Automation $kind */
    public function __construct(public string $class, public NodeKind $kind)
    {
    }
}
