<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Controllers;

use Yeremi\Ingresso\Presentation\Blocks\BlockTemplates;
use Yeremi\Ingresso\Application\UseCases\FetchEventsUseCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RouteParameter;
use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplateLoader;

class EventPageController extends AbstractController
{
    public function __construct(
        RewriteRuleHandler $rewriteRuleHandler,
        RewriteRule $rewriteRule,
        TemplateLoader $templateLoader,
        private readonly FetchEventsUseCase $fetchEvents,
    ) {

        parent::__construct($rewriteRuleHandler, $rewriteRule, $templateLoader);
    }

    protected function defineTemplateName(): string
    {
        return 'template-ingresso-event.php';
    }

    protected function defineBlockTemplateSlug(): string
    {
        return BlockTemplates::FILM;
    }

    protected function isValidQueryValue(string $value): bool
    {
        return RouteParameter::isValidId($value);
    }

    /**
     * A film the API doesn't know is a 404. The lookup is shared with the template, so this
     * costs no extra request; a failed request isn't a 404 (the template shows its empty state).
     */
    protected function isUnknownResource(string $value): bool
    {
        return $this->fetchEvents->isUnknown($value);
    }
}
