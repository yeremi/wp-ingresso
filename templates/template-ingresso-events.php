<?php

declare(strict_types=1);

use Yeremi\Ingresso\Presentation\Frontend\Sections;
use Yeremi\Ingresso\Presentation\Frontend\TemplateParts;

// The sections are in templates/parts/, shared with the blocks.
$highlights = Sections::highlights();
$nowPlaying = Sections::nowPlaying();
$comingSoon = Sections::comingSoon();

get_header();
?>
<div class="wp-ingresso">
<h1 class="wp-ingresso-sr-only"><?php echo esc_html__('Movies', 'wp-ingresso'); ?></h1>
<?php
if ($highlights !== []) {
    TemplateParts::display('highlights', ['items' => $highlights]);
}
if ($nowPlaying !== []) {
    TemplateParts::display('now-playing', ['items' => $nowPlaying]);
}
if ($comingSoon !== []) {
    TemplateParts::display('coming-soon', ['items' => $comingSoon]);
}
if ($highlights === [] && $nowPlaying === [] && $comingSoon === []) {
    TemplateParts::display('empty');
}
?>
</div>
<?php get_footer(); ?>
