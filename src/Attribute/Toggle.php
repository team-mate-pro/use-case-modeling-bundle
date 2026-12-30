<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/**
 * Przełącznik funkcji (feature toggle): zachowanie zależy od ustawienia firmy albo całej aplikacji.
 * Stoi na metodzie, która odpowiada na pytanie „czy włączone”, albo na klasie lub interfejsie z kilkoma takimi metodami.
 * Komenda i widok, które go sprawdzają, dostają na rysunku nazwę. Opis obu stanów trafia do legendy.
 * Które wyniki komendy należą do którego stanu, mówi `Command::$paths`.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Toggle
{
    /**
     * @param string      $on    co się dzieje po włączeniu
     * @param string      $off   co się dzieje po wyłączeniu
     * @param string|null $scope dla kogo się go ustawia, np. „firma” albo „cała aplikacja”
     */
    public function __construct(
        public string $name,
        public string $on,
        public string $off,
        public ?string $scope = null,
        public ?string $id = null,
    ) {
    }
}
