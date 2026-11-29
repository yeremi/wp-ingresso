<?php

declare(strict_types=1);

// Shown for a film the API doesn't know or can't return. Override it in
// `<theme>/wp-ingresso/parts/film-unavailable.php`.

?>
<div class="wp-ingresso-px-20 wp-ingresso-py-28 wp-ingresso-text-center" role="status">
    <p><?php echo esc_html__('This movie is not available right now.', 'wp-ingresso'); ?></p>
</div>
