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

    /** @return array<string, self> id diagramu => model z tym jednym diagramem i politykami, które są na nim użyte */
    public function split(): array
    {
        $models = [];
        foreach ($this->diagrams as $diagram) {
            $used = array_column(array_merge([], ...array_column($diagram->nodes, 'policies')), 'id');
            $policies = array_values(array_filter($this->policies, static fn (Policy $policy): bool => in_array($policy->id, $used, true)));
            $models[$diagram->id] = new self([$diagram], [], $policies);
        }

        return $models;
    }
}
