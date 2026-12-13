<?php

declare(strict_types=1);

use Padangkita\MicrositeTags\Frontend;

$pkmtSettings = Frontend::activeSettings();
$pkmtStyle = '';
if ($pkmtSettings['color_scheme'] === 'custom' && $pkmtSettings['background'] !== '') {
    $pkmtStyle .= '--pkmt-background:' . $pkmtSettings['background'] . ';';
}
if ($pkmtSettings['accent'] !== '') {
    $pkmtStyle .= '--pkmt-accent:' . $pkmtSettings['accent'] . ';';
}

get_header();
echo Frontend::renderedHeader();
?>
<div class="pkmt-microsite pkmt-scheme-<?php echo esc_attr($pkmtSettings['color_scheme']); ?>"
     <?php if ($pkmtStyle !== '') :
            ?>style="<?php echo esc_attr($pkmtStyle); ?>"<?php
     endif; ?>>
    <?php echo Frontend::renderedContent(); ?>
</div>
<?php
echo Frontend::renderedFooter();
get_footer();
