<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

final readonly class Model
{
    /**
     * @param list<Diagram> $diagrams
     * @param list<string>  $warnings odwołania, których nie udało się rozwiązać, i kod bez opisu w modelu
     * @param list<Policy>  $policies opisy polityk użytych w diagramach, każda raz
     * @param list<Gap>     $gaps     use case'y i handlery bez atrybutu
     */
    public function __construct(public array $diagrams, public array $warnings, public array $policies = [], public array $gaps = [])
    {
    }
}
