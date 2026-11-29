<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\PluginUrls;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * Now playing section. Rendered by the /cinema page and by its block; override it in
 * `<theme>/wp-ingresso/parts/now-playing.php`.
 *
 * @var list<Event> $items Never empty: the caller renders the empty part instead.
 */

?>
<div class="wp-ingresso-px-20 wp-ingresso-py-28 wp-ingresso-bg-gray-100">
    <div class="wp-ingresso-flex wp-ingresso-justify-center wp-ingresso-flex-wrap">
        <div class="wp-ingresso-w-4/5">
            <div class="wp-ingresso-grid wp-ingresso-grid-cols-1 md:wp-ingresso-grid-cols-2 lg:wp-ingresso-grid-cols-4 wp-ingresso-gap-12">
                <?php
                foreach ($items as $now) { ?>
                    <div class="wp-ingresso-rounded-lg wp-ingresso-shadow-md wp-ingresso-shadow-gray-300 wp-ingresso-overflow-hidden">
                        <figure>
                            <img src="<?php echo esc_url(EventFunctions::getPoster($now, Helper::getPosterPortrait())); ?>"
                                alt="<?php echo esc_attr($now->getTitle()); ?>"/>
                        </figure>
                        <?php if ($now->isPlaying()) {
                            $rateValue = (int) filter_var($now->getContentRating(), FILTER_SANITIZE_NUMBER_INT);
                            ?>
                            <a class="hover:wp-ingresso-bg-white wp-ingresso-no-underline wp-ingresso-text-center wp-ingresso-bg-gray-50 wp-ingresso-p-6 wp-ingresso-flex wp-ingresso-items-center wp-ingresso-justify-normal wp-ingresso-text-black"
                                href="<?php echo esc_url(PluginUrls::film($now->getId())); ?>">
                                <span class=" wp-ingresso-leading-loose wp-ingresso-mr-6 wp-ingresso-text-center  wp-ingresso-w-12 wp-ingresso-h-12 wp-ingresso-border-solid wp-ingresso-rounded-md wp-ingresso-border wp-ingresso-inline-block wp-ingresso-border-gray-600 wp-ingresso-text-2xl">
                                    <?php echo esc_html($rateValue === 0 ? 'L' : (string) $rateValue); ?>
                                </span>
                                <span class="wp-ingresso-inline-block">
                                    <?php echo esc_html__('See Showtimes', 'wp-ingresso'); ?>
                                </span>
                            </a>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
