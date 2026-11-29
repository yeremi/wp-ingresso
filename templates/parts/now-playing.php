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
    <h2 class="wp-ingresso-sr-only"><?php echo esc_html__('Now playing', 'wp-ingresso'); ?></h2>
    <div class="wp-ingresso-flex wp-ingresso-justify-center wp-ingresso-flex-wrap">
        <div class="wp-ingresso-w-4/5">
            <div class="wp-ingresso-grid wp-ingresso-grid-cols-1 md:wp-ingresso-grid-cols-2 lg:wp-ingresso-grid-cols-4 wp-ingresso-gap-12">
                <?php
                foreach ($items as $now) { ?>
                    <div class="wp-ingresso-rounded-lg wp-ingresso-shadow-md wp-ingresso-shadow-gray-300 wp-ingresso-overflow-hidden">
                        <figure>
                            <?php
                            $posterPortrait = EventFunctions::getPoster($now, Helper::getPosterPortrait());
                            if ($posterPortrait !== '') { ?>
                                <img class="wp-ingresso-block wp-ingresso-w-full wp-ingresso-h-auto" src="<?php echo esc_url($posterPortrait); ?>"
                                    alt="<?php echo esc_attr($now->getTitle()); ?>"/>
                            <?php } else { // No poster from the API: the title instead of a broken image. ?>
                                <span class="wp-ingresso-block wp-ingresso-p-8 wp-ingresso-text-center wp-ingresso-font-bold"><?php echo esc_html($now->getTitle()); ?></span>
                            <?php } ?>
                        </figure>
                        <?php if ($now->isPlaying()) {
                            $rating = Helper::rating($now->getContentRating());
                            ?>
                            <a class="hover:wp-ingresso-bg-white wp-ingresso-no-underline wp-ingresso-text-center wp-ingresso-bg-gray-50 wp-ingresso-p-6 wp-ingresso-flex wp-ingresso-items-center wp-ingresso-justify-normal wp-ingresso-text-black"
                                href="<?php echo esc_url(PluginUrls::film($now->getId())); ?>">
                                <?php if ($rating !== null) { ?>
                                <span class=" wp-ingresso-leading-loose wp-ingresso-mr-6 wp-ingresso-text-center  wp-ingresso-w-12 wp-ingresso-h-12 wp-ingresso-border-solid wp-ingresso-rounded-md wp-ingresso-border wp-ingresso-inline-block wp-ingresso-border-gray-600 wp-ingresso-text-2xl"><span aria-hidden="true"><?php echo esc_html(Helper::ratingText($rating)); ?></span></span>
                                <?php } ?>
                                <span class="wp-ingresso-inline-block">
                                    <?php echo esc_html__('See Showtimes', 'wp-ingresso'); ?><span class="wp-ingresso-sr-only">: <?php
                                    // After the visible label, so the link's name starts with it (WCAG 2.5.3).
                                    echo esc_html($now->getTitle() . ($rating === null ? '' : '. ' . Helper::ratingLabel($rating)));
                                    ?></span>
                                </span>
                            </a>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
