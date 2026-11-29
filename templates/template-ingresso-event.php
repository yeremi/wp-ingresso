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
    TemplateParts::display('film-details', ['event' => $event]);
    TemplateParts::display('showtimes', ['sessions' => SessionFunctions::getSessionEventPartnership()]);
} else {
    TemplateParts::display('film-unavailable');
}
?>
</div>
<?php get_footer(); ?>
