<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Renderer;

use TeamMatePro\UseCaseModelingBundle\Model\Model;

/** Nowy format: klasa z tym interfejsem w aplikacji albo w bundlu. Wybór przez `modeling.renderer` lub `--format`. */
interface ModelRendererInterface
{
    /** Nazwa formatu i rozszerzenie pliku. */
    public function getFormat(): string;

    public function render(Model $model): string;
}
