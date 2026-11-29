<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Templates;

use function Yeremi\Ingresso\getPluginDirPath;

class TemplatePathResolver
{
    /**
     * The theme's override of a plugin template, `wp-ingresso/<name>` in the child theme first,
     * then in the parent theme, or null when neither has it. It is core's own template lookup
     * (`locate_template()`, without loading), so it uses the theme paths WordPress set up.
     */
    public function findThemeTemplate(string $templateName): ?string
    {
        $path = locate_template(['wp-ingresso/' . $templateName]);
        return $path !== '' ? $path : null;
    }

    public function getPluginTemplatePath(string $templateName): string
    {
        return getPluginDirPath() . 'templates/' . $templateName;
    }
}
