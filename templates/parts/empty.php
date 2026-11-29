<?php

declare(strict_types=1);

// Shown when there are no movies to list. Override it in `<theme>/wp-ingresso/parts/empty.php`.

?>
<div class="wp-ingresso-px-20 wp-ingresso-py-28 wp-ingresso-text-center" role="status">
    <p><?php echo esc_html__('No movies are available right now. Please try again later.', 'wp-ingresso'); ?></p>
</div>
