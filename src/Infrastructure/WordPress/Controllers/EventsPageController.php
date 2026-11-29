<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Controllers;

use Yeremi\Ingresso\Presentation\Blocks\BlockTemplates;

class EventsPageController extends AbstractController
{
    protected function defineTemplateName(): string
    {
        return 'template-ingresso-events.php';
    }

    protected function defineBlockTemplateSlug(): string
    {
        return BlockTemplates::CINEMA;
    }
}
