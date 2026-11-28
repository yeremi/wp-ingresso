<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Controllers;

use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RouteParameter;

class EventPageController extends AbstractController
{
    protected function defineTemplateName(): string
    {
        return 'template-ingresso-event.php';
    }

    protected function isValidQueryValue(string $value): bool
    {
        return RouteParameter::isValidId($value);
    }
}
