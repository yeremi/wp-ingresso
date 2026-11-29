<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\ValueObject\GenericSession;
use Yeremi\Ingresso\Domain\ValueObject\GenericSessionSessionType;
use Yeremi\Ingresso\Domain\ValueObject\GenericTheaterRoom;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Domain\ValueObject\SimplifiedTheater;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * A film's showtimes by day and theater, or a notice when there are none. Rendered by
 * /cinema/{id} and by the Showtimes block; override it in `<theme>/wp-ingresso/parts/showtimes.php`.
 *
 * @var list<ShowTimeByMovie> $sessions
 * @var mixed $headingLevel Level of the "Showtimes" heading (int, default 2); the days are one below.
 */

$sectionLevel = isset($headingLevel) && is_int($headingLevel) ? min(4, max(2, $headingLevel)) : 2;

?>
<div class="wp-ingresso-p-20">
    <div class="wp-ingresso-flex wp-ingresso-justify-center wp-ingresso-flex-wrap">
        <div class="wp-ingresso-w-4/5 wp-ingresso-flex wp-ingresso-flex-col">
            <?php printf(
                '<h%1$d class="wp-ingresso-sr-only">%2$s</h%1$d>',
                absint($sectionLevel),
                esc_html__('Showtimes', 'wp-ingresso')
            ); ?>
            <div class="wp-ingresso-grid wp-ingresso-grid-cols-3 wp-ingresso-gap-4 wp-ingresso-w-full">
                <?php
                if ($sessions === []) { ?>
                    <p class="wp-ingresso-col-span-3" role="status">
                        <?php echo esc_html__('No showtimes are available right now.', 'wp-ingresso'); ?>
                    </p>
                <?php }
                foreach ($sessions as $sessionEventPartnership) {
                    // Invalid sessions are dropped while mapping; skip theaters, and days, left with none.
                    $theaters = array_filter(
                        $sessionEventPartnership->getTheaters(),
                        static fn (SimplifiedTheater $theater): bool => array_filter(
                            $theater->getRooms(),
                            static fn (GenericTheaterRoom $room): bool => $room->getSessions() !== []
                        ) !== []
                    );
                    if ($theaters === []) {
                        continue;
                    }
                    ?>
                    <div class="wp-ingresso-relative wp-ingresso-w-full wp-ingresso-flex wp-ingresso-flex-col">
                        <div class="wp-ingresso-p-14 wp-ingresso-bg-gray-200">
                            <?php
                            $dayLabel = Helper::getReadableDate($sessionEventPartnership->getDate())
                                ?: $sessionEventPartnership->getDateFormatted();
                            printf(
                                '<h%1$d class="wp-ingresso-m-0 wp-ingresso-text-gray-900 wp-ingresso-text-3xl wp-ingresso-font-bold">%2$s</h%1$d>',
                                absint($sectionLevel + 1),
                                esc_html($dayLabel)
                            );
                            ?>
                            <?php foreach ($theaters as $theater) { /** @var SimplifiedTheater $theater */ ?>
                                <span class="wp-ingresso-block wp-ingresso-mb-4 wp-ingresso-text-gray-500 wp-ingresso-text-2xl">
                                    <?php echo esc_html(wp_sprintf(
                                    /* translators: The theater name */
                                        __('Theater: %s', 'wp-ingresso'),
                                        $theater->getName()
                                    ));
                                    ?>
                                </span>
                                <?php foreach ($theater->getRooms() as $room) { /** @var GenericTheaterRoom $room */ ?>
                                    <?php foreach ($room->getSessions() as $session) { /** @var GenericSession $session */ ?>
                                        <div class="wp-ingresso-flex wp-ingresso-flex-row wp-ingresso-gap-6 wp-ingresso-py-6 wp-ingresso-border wp-ingresso-border-b-gray-300">
                                            <?php foreach (Helper::getTypesLabels($session) as $type) { /** @var GenericSessionSessionType $type */ ?>
                                                <span class="wp-ingresso-leading-8 wp-ingresso-flex-none wp-ingresso-text-center wp-ingresso-px-2 wp-ingresso-py-1 wp-ingresso-border-solid wp-ingresso-rounded-md wp-ingresso-border wp-ingresso-font-medium wp-ingresso-text-blue wp-ingresso-border-blue wp-ingresso-text-xl wp-ingresso-h-11">
                                                <?php echo esc_html($type->getAlias()); ?></span>
                                            <?php } ?>
                                            <span class="wp-ingresso-flex-1 wp-ingresso-w-32">
                                                <?php echo esc_html($session->getTime()); ?>
                                            </span>
                                            <span>
                                                <a class="wp-ingresso-flex-1 wp-ingresso-w-32 wp-ingresso-bg-orange-400 wp-ingresso-block wp-ingresso-text-white wp-ingresso-no-underline wp-ingresso-rounded-md hover:wp-ingresso-bg-orange-500 wp-ingresso-text-center wp-ingresso-uppercase wp-ingresso-drop-shadow-md wp-ingresso-font-medium wp-ingresso-py-2 wp-ingresso-text-2xl"
                                                    href="<?php echo esc_url($session->getSiteUrl()); ?>"
                                                    rel="noopener"
                                                    target="_blank">
                                                    <?php echo esc_html__('Buy', 'wp-ingresso'); ?><span class="wp-ingresso-sr-only"> <?php
                                                    // Unique per session: the same time can repeat on other days or types.
                                                    $types = implode(', ', array_map(
                                                        static fn (GenericSessionSessionType $type): string => $type->getAlias(),
                                                        Helper::getTypesLabels($session)
                                                    ));
                                                    echo esc_html(sprintf(
                                                        /* translators: Follows the visible "Buy". 1: session time, 2: day, 3: theater name. */
                                                        __('tickets for %1$s on %2$s at %3$s', 'wp-ingresso'),
                                                        $session->getTime(),
                                                        $dayLabel,
                                                        $theater->getName()
                                                    ) . ($types === '' ? '' : ', ' . $types) . ' ' . Helper::newTabNotice());
                                                    ?></span>
                                                </a>
                                            </span>
                                        </div>
                                    <?php } ?>
                                <?php } ?>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
