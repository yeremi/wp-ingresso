<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\PluginUrls;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * Highlights section. Rendered by the /cinema page and by its block; override it in
 * `<theme>/wp-ingresso/parts/highlights.php`.
 *
 * @var list<Highlight> $items Never empty: the caller renders the empty part instead.
 */

?>
<div class="wp-ingresso-px-20 wp-ingresso-py-32 wp-ingresso-bg-gray-900">
    <div class="wp-ingresso-block">
        <h2 class="wp-ingresso-text-gray-100 wp-ingresso-mt-0 wp-ingresso-mb-28 wp-ingresso-text-center">
            <?php echo esc_html__('Highlights', 'wp-ingresso') ?>
        </h2>
        <div class="wp-ingresso-grid wp-ingresso-grid-cols-1 md:wp-ingresso-grid-cols-2 lg:wp-ingresso-grid-cols-3 wp-ingresso-gap-20">
            <?php
            foreach ($items as $highlight) {
                /** @var Event $event Highlights without an event were filtered out above. */
                $event = $highlight->getEvent();
                $posterPortrait = EventFunctions::getPoster($event, Helper::getPosterPortrait()); ?>
                <div class="wp-ingresso-rounded-lg wp-ingresso-overflow-hidden">
                    <figure>
                        <?php if ($posterPortrait !== '') { ?>
                            <img class="wp-ingresso-block wp-ingresso-w-full wp-ingresso-h-auto" src="<?php echo esc_url($posterPortrait); ?>"
                                alt="<?php echo esc_attr($event->getTitle()); ?>"/>
                        <?php } else { // No poster from the API: the title instead of a broken image. ?>
                            <span class="wp-ingresso-block wp-ingresso-p-8 wp-ingresso-text-center wp-ingresso-font-bold"><?php echo esc_html($event->getTitle()); ?></span>
                        <?php } ?>
                    </figure>
                    <?php if ($event->isPlaying()) { ?>
                        <a class="hover:wp-ingresso-bg-gray-300 wp-ingresso-block wp-ingresso-no-underline wp-ingresso-text-center wp-ingresso-bg-gray-600 wp-ingresso-p-8 wp-ingresso-text-black"
                            href="<?php echo esc_url(PluginUrls::film($event->getId())); ?>">
                            <?php echo esc_html__('Upcoming Showtimes', 'wp-ingresso'); ?><span class="wp-ingresso-sr-only">: <?php echo esc_html($event->getTitle()); ?></span>
                        </a>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </div>
</div>
