<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * Coming soon section. Rendered by the /cinema page and by its block; override it in
 * `<theme>/wp-ingresso/parts/coming-soon.php`.
 *
 * @var list<Event> $items Never empty: the caller renders the empty part instead.
 */

?>
<div class="wp-ingresso-p-20 wp-ingresso-bg-white">
    <div class="wp-ingresso-flex wp-ingresso-justify-center wp-ingresso-flex-wrap ">
        <div class="wp-ingresso-w-4/5 wp-ingresso-mb-20">
            <h3 class="wp-ingresso-text-gray-500 wp-ingresso-mt-0">
                <?php echo esc_html__('Coming soon to theaters', 'wp-ingresso') ?>
            </h3>
            <div class="wp-ingresso-grid wp-ingresso-grid-cols-1 md:wp-ingresso-grid-cols-2 lg:wp-ingresso-grid-cols-6 wp-ingresso-gap-12">
                <?php
                foreach ($items as $soon) {
                    $trailers = $soon->getTrailers();
                    $posterPortrait = EventFunctions::getPoster($soon, Helper::getPosterPortrait());
                    ?>
                    <div class="wp-ingresso-shadow-sm wp-ingresso-shadow-gray-300 wp-ingresso-rounded-lg wp-ingresso-overflow-hidden">
                        <figure class="wp-ingresso-relative">
                            <?php if (count($trailers) > 0) {
                                $trailer = $trailers[0];
                                ?>
                                <a target="_blank" href="<?php echo esc_url($trailer->getUrl()); ?>" class="
                            wp-ingresso-absolute wp-ingresso-rounded-full wp-ingresso-w-20 wp-ingresso-h-20 wp-ingresso-bottom-5 wp-ingresso-right-5
                            wp-ingresso-bg-neutral-400/50 hover:wp-ingresso-bg-orange-500 wp-ingresso-no-underline wp-ingresso-text-white wp-ingresso-flex wp-ingresso-items-center wp-ingresso-justify-center">
                                    <img src="<?php echo esc_url(Helper::getAsset('play-icon')); ?>" alt="Watch Trailer"
                                        class="wp-ingresso-w-12 wp-ingresso-h-12 wp-ingresso-ml-1"/>
                                </a>
                            <?php } ?>

                            <img src="<?php echo esc_url($posterPortrait); ?>" alt="<?php echo esc_attr($soon->getTitle()); ?>"/>
                            <figcaption class="wp-ingresso-sr-only"><?php echo esc_html($soon->getTitle()); ?></figcaption>
                        </figure>
                        <?php
                        // The API's own label when the date can't be read.
                        $premierDate = $soon->getPremierDate();
                        $premierLabel = Helper::getReadableDate($premierDate?->getLocalDate() ?? '')
                            ?: ($premierDate?->getDayAndMonth() ?? '');
                        if ($premierLabel !== '') {
                            $rateValue = (int) filter_var($soon->getContentRating(), FILTER_SANITIZE_NUMBER_INT);
                            ?>
                            <div class="wp-ingresso-p-4 wp-ingresso-bg-gray-50 wp-ingresso-text-gray-600">
                                <span class="wp-ingresso-leading-loose wp-ingresso-mr-2 wp-ingresso-text-center  wp-ingresso-w-12 wp-ingresso-h-12 wp-ingresso-border-solid wp-ingresso-rounded-md wp-ingresso-border wp-ingresso-inline-block wp-ingresso-border-gray-600 wp-ingresso-text-2xl">
                                    <?php echo esc_html($rateValue === 0 ? 'L' : (string) $rateValue); ?>
                                </span>
                                <span class=" wp-ingresso-text-2xl  wp-ingresso-text-center">
                                    <?php echo esc_html($premierLabel); ?>
                                </span>
                            </div>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
