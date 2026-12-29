<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Renderer;

use TeamMatePro\UseCaseModelingBundle\Model\Model;

/** Model bez geometrii: dla AI i skryptów. */
final readonly class JsonRenderer implements ModelRendererInterface
{
    public function getFormat(): string
    {
        return 'json';
    }

    public function render(Model $model): string
    {
        return json_encode($model, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }
}
