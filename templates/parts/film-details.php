<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * A film's banner, details and trailers. Rendered by /cinema/{id} and by the Film details block;
 * override it in `<theme>/wp-ingresso/parts/film-details.php`.
 *
 * @var Event $event A film the API returned (its id is not empty).
 * @var mixed $headingLevel Level of the film title (int, 1 to 3): 1 on its own page, 2 (default) in a
 *                         block on another page, so the page keeps a single h1.
 */

// h1 to h3: with the synopsis and section headings one level below, nothing goes past h4.
$titleLevel = isset($headingLevel) && is_int($headingLevel) ? min(3, max(1, $headingLevel)) : 2;

$posterLandscape = EventFunctions::getPoster($event, Helper::getPosterLandscape());
$posterPortrait = EventFunctions::getPoster($event, Helper::getPosterPortrait());
$genres = Helper::getGenres($event);
$ratingDescription = Helper::getRatingDescriptors($event);
$rating = Helper::rating($event->getContentRating());
$ratingBorderColor = sprintf("wp-ingresso-border-%s", Helper::ratingColor($rating ?? 0));
$ratingBgColor = sprintf("wp-ingresso-bg-%s", Helper::ratingColor($rating ?? 0));
$trailers = $event->getTrailers();
// Quoted and percent-encoded: esc_attr() alone lets a URL with ')' or ';' add declarations.
$posterStyle = Helper::backgroundImageStyle($posterLandscape);
?>
<div class="wp-ingresso-bg-cover wp-ingresso-bg-center"
    style="<?php echo esc_attr($posterStyle); ?>">
    <div class="wp-ingresso-bg-black/75 wp-ingresso-h-full wp-ingresso-p-20">
        <div class="wp-ingresso-flex wp-ingresso-justify-center wp-ingresso-flex-wrap">
            <div class="wp-ingresso-w-4/5 wp-ingresso-flex">
                <div class="wp-ingresso-w-[300px]">
                    <?php if ($posterPortrait !== '') { // Decorative: the title is the heading after it. ?>
                    <picture class="wp-ingresso-w-[300px]">
                        <img class="wp-ingresso-min-w-[300px] wp-ingresso-w-[300px] wp-ingresso-drop-shadow-xl"
                            alt=""
                            src="<?php echo esc_url($posterPortrait); ?>"/>
                    </picture>
                    <?php } ?>
                    <?php if ($trailers) {
                        $trailer = array_key_first($trailers);
                        $trailer = $trailers[$trailer];
                        ?>
                        <a target="_blank" href="<?php echo esc_url($trailer->getUrl()); ?>" class=" wp-ingresso-bg-orange-400 hover:wp-ingresso-bg-orange-500 wp-ingresso-no-underline wp-ingresso-text-white wp-ingresso-flex wp-ingresso-items-center wp-ingresso-w-full wp-ingresso-justify-center wp-ingresso-px-5 wp-ingresso-py-6">
                            <?php // Decorative: the link has its own text. ?>
                            <img src="<?php echo esc_url(Helper::getAsset('play-icon')); ?>" alt=""
                                class="wp-ingresso-w-8 wp-ingresso-h-8 wp-ingresso-mr-2"/>
                            <?php echo esc_html__('Watch Trailer', 'wp-ingresso'); ?><span class="wp-ingresso-sr-only"> <?php echo esc_html(Helper::newTabNotice()); ?></span>
                        </a>
                    <?php } ?>
                </div>
                <div>
                    <div class="wp-ingresso-text-white wp-ingresso-text-left wp-ingresso-flex wp-ingresso-flex-col wp-ingresso-flex-nowrap wp-ingresso-p-14 wp-ingresso-pt-1">

                        <div class="wp-ingresso-mb-10">
                            <?php if ($rating !== null) { ?>
                            <span class="wp-ingresso-text-center  wp-ingresso-text-white wp-ingresso-w-12 wp-ingresso-border-solid wp-ingresso-rounded-md wp-ingresso-border wp-ingresso-inline-block wp-ingresso-font-bold
                                <?php echo esc_attr($ratingBorderColor); ?>
                                <?php echo esc_attr($ratingBgColor); ?>
                            "><span aria-hidden="true"><?php echo esc_html(Helper::ratingText($rating)); ?></span><span class="wp-ingresso-sr-only"><?php echo esc_html(Helper::ratingLabel($rating)); ?></span></span>
                            <?php } ?>
                            <span class="wp-ingresso-text-2xl wp-ingresso-mb-16"><?php echo esc_html($ratingDescription); ?></span>
                        </div>

                        <?php printf('<h%1$d class="wp-ingresso-m-0">%2$s</h%1$d>', absint($titleLevel), esc_html($event->getTitle())); ?>

                        <div class="wp-ingresso-mb-16">
                            <span><?php echo esc_html($genres); ?></span>
                            • <?php echo esc_html($event->getDuration()); ?> min
                        </div>

                        <?php printf(
                            '<h%1$d class="wp-ingresso-text-left wp-ingresso-m-0 wp-ingresso-p-0 wp-ingresso-text-slate-100">%2$s</h%1$d>',
                            absint($titleLevel + 1),
                            esc_html__('Synopsis', 'wp-ingresso')
                        ); ?>

                        <p class="wp-ingresso-text-slate-100"><?php echo esc_html($event->getSynopsis()); ?></p>

                        <?php if ($event->getCast()) { ?>
                            <p class="wp-ingresso-text-slate-100">
                                <strong><?php echo esc_html__('Cast:', 'wp-ingresso'); ?></strong>
                                <?php echo esc_html($event->getCast()); ?>
                            </p>
                        <?php } ?>

                        <?php if ($event->getDirector()) { ?>
                            <p class="wp-ingresso-text-slate-100">
                                <strong><?php echo esc_html__('Director:', 'wp-ingresso') ;?></strong>
                                <?php echo esc_html($event->getDirector()); ?>
                            </p>
                        <?php } ?>

                        <?php if ($event->getDistributor() !== 'Sem Distribuidor') { ?>
                            <p class="wp-ingresso-text-slate-100">
                                <strong><?php echo esc_html__('Distributor:', 'wp-ingresso'); ?></strong>
                                <?php echo esc_html($event->getDistributor()); ?>
                            </p>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php if ($trailers) { ?>
<div class="wp-ingresso-px-20 wp-ingresso-pt-20">
    <div class="wp-ingresso-flex wp-ingresso-justify-center wp-ingresso-flex-wrap">
            <div class="wp-ingresso-w-4/5">
                <?php printf(
                    '<h%1$d class="wp-ingresso-sr-only">%2$s</h%1$d>',
                    absint($titleLevel + 1),
                    esc_html__('Trailers', 'wp-ingresso')
                ); ?>
                <div class="wp-ingresso-grid wp-ingresso-grid-cols-1 md:wp-ingresso-grid-cols-2 lg:wp-ingresso-grid-cols-4 wp-ingresso-gap-4">
                    <?php foreach (array_values($trailers) as $number => $trailer) { ?>
                        <div class="wp-ingresso-relative wp-ingresso-w-full wp-ingresso-aspect-w-16 wp-ingresso-aspect-h-9">
                            <a href="<?php echo esc_url($trailer->getUrl()); ?>" target="_blank">
                                <img alt="<?php
                                echo esc_attr(sprintf(
                                    /* translators: 1: trailer number, 2: film title. */
                                    __('%2$s, trailer %1$d', 'wp-ingresso'),
                                    $number + 1,
                                    $event->getTitle()
                                ) . ' ' . Helper::newTabNotice());
                                            ?>"
                                    src="<?php echo esc_url(Helper::getYouTubeThumbnailUrl($trailer->getEmbeddedUrl())); ?>"/>
                            </a>
                        </div>
                    <?php } ?>
                </div>
            </div>
    </div>
</div>
<?php } ?>
