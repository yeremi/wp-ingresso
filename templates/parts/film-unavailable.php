<?php

declare(strict_types=1);

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * Shown for a film the API doesn't know or can't return. Override it in
 * `<theme>/wp-ingresso/parts/film-unavailable.php`.
 *
 * @var mixed $headingLevel 1 on the film page, where the notice is the page's h1; else a paragraph.
 */

?>
<div class="wp-ingresso-px-20 wp-ingresso-py-28 wp-ingresso-text-center" role="status">
    <?php if (isset($headingLevel) && $headingLevel === 1) { ?>
        <h1 class="wp-ingresso-m-0"><?php echo esc_html__('This movie is not available right now.', 'wp-ingresso'); ?></h1>
    <?php } else { ?>
        <p class="wp-ingresso-m-0"><?php echo esc_html__('This movie is not available right now.', 'wp-ingresso'); ?></p>
    <?php } ?>
</div>
