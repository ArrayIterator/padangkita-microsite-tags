<?php
declare(strict_types=1);

use Padangkita\MicrositeTags\Blocks;
use Padangkita\MicrositeTags\Frontend;
use Padangkita\MicrositeTags\Plugin;

get_header();
$pkmtTemplate = Frontend::activeTemplate();
$pkmtSettings = $pkmtTemplate ? Plugin::templateSettings((int)$pkmtTemplate->ID) : Plugin::sanitizeTemplateSettings([]);
$pkmtTerm = get_queried_object();
$pkmtTitle = $pkmtTemplate ? $pkmtTemplate->post_title : single_tag_title('', false);
if ($pkmtSettings['header_mode'] === 'default' && class_exists('PadangKita\\Breadcrumb\\Breadcrumb')) {
    PadangKita\Breadcrumb\Breadcrumb::render('breadcrumb');
}
Blocks::resetSeen();
$pkmtStyle = '';
if ($pkmtSettings['color_scheme'] === 'custom' && $pkmtSettings['background'] !== '') {
    $pkmtStyle .= '--pkmt-background:' . $pkmtSettings['background'] . ';';
}
if ($pkmtSettings['accent'] !== '') {
    $pkmtStyle .= '--pkmt-accent:' . $pkmtSettings['accent'] . ';';
}
?>
<?php if ($pkmtSettings['header_mode'] === 'custom' || $pkmtSettings['drawer_mode'] === 'custom') : ?>
    <div class="pkmt-custom-header">
        <?php if ($pkmtSettings['drawer_mode'] === 'custom') : ?>
            <button type="button" class="pkmt-drawer-toggle" data-pkmt-drawer-open
                    aria-label="<?php esc_attr_e('Open menu', 'padangkita-microsite-tags'); ?>">&#9776;</button>
        <?php endif; ?>
        <a class="pkmt-custom-header__brand" href="<?php echo esc_url(get_term_link($pkmtTerm)); ?>">
            <?php if ($pkmtSettings['logo_url'] !== '') : ?>
                <img src="<?php echo esc_url($pkmtSettings['logo_url']); ?>" alt="">
            <?php endif; ?>
            <span><?php echo esc_html($pkmtTitle); ?></span>
        </a>
        <?php if ($pkmtSettings['header_mode'] === 'custom') : ?>
            <?php if ($pkmtSettings['menu_id'] > 0) : ?>
                <?php wp_nav_menu(['menu' => $pkmtSettings['menu_id'], 'container' => 'nav', 'container_class' => 'pkmt-custom-header__nav', 'depth' => 1]); ?>
            <?php endif; ?>
            <form class="pkmt-custom-header__search" role="search" method="get" action="<?php echo esc_url(home_url('/')); ?>">
                <input type="search" name="s" placeholder="<?php esc_attr_e('Search', 'padangkita-microsite-tags'); ?>">
                <button type="submit"><?php esc_html_e('Search', 'padangkita-microsite-tags'); ?></button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($pkmtSettings['drawer_mode'] === 'custom') : ?>
    <div class="pkmt-drawer-backdrop" data-pkmt-drawer-close hidden></div>
    <aside class="pkmt-drawer" data-pkmt-drawer hidden aria-label="<?php esc_attr_e('Microsite menu', 'padangkita-microsite-tags'); ?>">
        <div class="pkmt-drawer__head">
            <strong><?php echo esc_html($pkmtTitle); ?></strong>
            <button type="button" data-pkmt-drawer-close aria-label="<?php esc_attr_e('Close menu', 'padangkita-microsite-tags'); ?>">&times;</button>
        </div>
        <?php if ($pkmtSettings['menu_id'] > 0) : ?>
            <?php wp_nav_menu(['menu' => $pkmtSettings['menu_id'], 'container' => 'nav', 'container_class' => 'pkmt-drawer__nav', 'depth' => 2]); ?>
        <?php else : ?>
            <nav class="pkmt-drawer__nav"><ul>
                <li><a href="<?php echo esc_url(get_term_link($pkmtTerm)); ?>"><?php echo esc_html($pkmtTitle); ?></a></li>
                <li><a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Home', 'padangkita-microsite-tags'); ?></a></li>
            </ul></nav>
        <?php endif; ?>
    </aside>
<?php endif; ?>
<div class="pkmt-microsite pkmt-scheme-<?php echo esc_attr($pkmtSettings['color_scheme']); ?>"
     <?php if ($pkmtStyle !== '') : ?>style="<?php echo esc_attr($pkmtStyle); ?>"<?php endif; ?>>
    <?php
    if ($pkmtTemplate) {
        echo do_blocks($pkmtTemplate->post_content);
    }
    ?>
</div>
<?php if ($pkmtSettings['footer_mode'] === 'custom') : ?>
    <footer class="pkmt-custom-footer">
        <?php if ($pkmtSettings['logo_url'] !== '') : ?>
            <img src="<?php echo esc_url($pkmtSettings['logo_url']); ?>" alt="">
        <?php endif; ?>
        <strong><?php echo esc_html($pkmtTitle); ?></strong>
        <?php if ($pkmtSettings['footer_tagline'] !== '') : ?>
            <p><?php echo esc_html($pkmtSettings['footer_tagline']); ?></p>
        <?php endif; ?>
        <?php if ($pkmtSettings['menu_id'] > 0) : ?>
            <?php wp_nav_menu(['menu' => $pkmtSettings['menu_id'], 'container' => 'nav', 'container_class' => 'pkmt-custom-footer__nav', 'depth' => 1]); ?>
        <?php endif; ?>
    </footer>
<?php endif; ?>
<?php
get_footer();
