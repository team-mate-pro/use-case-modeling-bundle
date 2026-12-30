<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Attribute;

use Attribute;

/**
 * Komenda: use case albo metoda kontrolera, gdy operację wykonuje framework (np. logowanie).
 * Z kodu dopisują się same: endpointy (router), zdarzenia (`new Zdarzenia()` i zdarzenia nagrane przez encję, gdy klasa
 * je publikuje) i polityki (wstrzyknięte klasy i wołane metody z atrybutem Policy). Parametry tylko je uzupełniają.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Command implements SliceElementInterface
{
    /**
     * @param list<string> $emits      klasy zdarzeń; zwykły tekst to zdarzenie domenowe bez klasy w kodzie
     * @param list<string> $rejections odmowy, czyli wyniki bez zdarzenia
     * @param list<string> $policies   `Klasa` albo `Klasa::metoda` z atrybutem Policy; zwykły tekst to reguła jednorazowa bez opisu
     * @param array<string, array{on?: list<string>, off?: list<string>}> $paths przełącznik (`Klasa` albo `Klasa::metoda` z atrybutem Toggle) => zdarzenia i odmowy, które zachodzą tylko w danym stanie
     */
    public function __construct(
        public string $slice,
        public ?string $name = null,
        public array $emits = [],
        public array $rejections = [],
        public array $policies = [],
        public array $paths = [],
        public ?string $id = null,
    ) {
    }
}
