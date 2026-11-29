<?php

declare(strict_types=1);

use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\SessionFunctions;
use Yeremi\Ingresso\Presentation\Frontend\TemplateParts;

// The sections are in templates/parts/, shared with the blocks. The film comes from /cinema/{id}.
$event = EventFunctions::getOne();

get_header();
?>
<div class="wp-ingresso">
<?php
if ($event->getId() !== '') {
    // The film title is the page's h1.
    TemplateParts::display('film-details', ['event' => $event, 'headingLevel' => 1]);
    TemplateParts::display('showtimes', ['sessions' => SessionFunctions::getSessionEventPartnership()]);
} else {
    TemplateParts::display('film-unavailable', ['headingLevel' => 1]);
}
?>
</div>
<?php get_footer(); ?>
