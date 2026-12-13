<?php
declare(strict_types=1);

namespace Padangkita\MicrositeTags;

final class Admin
{
    public static function menu(): void
    {
        add_menu_page(
            __('Microsite Tags', 'padangkita-microsite-tags'),
            __('Microsite Tags', 'padangkita-microsite-tags'),
            'manage_options',
            'pkmt',
            [self::class, 'templatesPage'],
            'dashicons-layout',
            58
        );
        add_submenu_page('pkmt', __('Templates', 'padangkita-microsite-tags'), __('Templates', 'padangkita-microsite-tags'),
            'manage_options', 'pkmt', [self::class, 'templatesPage']);
        add_submenu_page('pkmt', __('Create from Tag', 'padangkita-microsite-tags'), __('Create from Tag', 'padangkita-microsite-tags'),
            'manage_options', 'pkmt-create', [self::class, 'createPage']);
        add_submenu_page('pkmt', __('Tag Assignment', 'padangkita-microsite-tags'), __('Tag Assignment', 'padangkita-microsite-tags'),
            'manage_options', 'pkmt-assign', [self::class, 'assignPage']);
        add_submenu_page('pkmt', __('Settings', 'padangkita-microsite-tags'), __('Settings', 'padangkita-microsite-tags'),
            'manage_options', 'pkmt-settings', [self::class, 'settingsPage']);
    }

    public static function themeNotice(): void
    {
        if (Plugin::isPadangkitaTheme() || !current_user_can('manage_options')) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !str_contains((string)($screen->id ?? ''), 'pkmt')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>';
        esc_html_e(
            'Microsite templates only override tag archives while the Padangkita theme is active. Tag archives keep the active theme template.',
            'padangkita-microsite-tags'
        );
        echo '</p></div>';
    }

    public static function actionLinks(array $links): array
    {
        $links[] = '<a href="' . esc_url(admin_url('admin.php?page=pkmt')) . '">'
            . esc_html__('Microsite Tags', 'padangkita-microsite-tags') . '</a>';
        return $links;
    }

    public static function handleActions(): void
    {
        if (!isset($_POST['pkmt_action']) || !current_user_can('manage_options')) {
            return;
        }
        $action = sanitize_key(wp_unslash($_POST['pkmt_action']));
        check_admin_referer('pkmt_' . $action);
        match ($action) {
            'create' => self::createFromTag(),
            'assign' => self::saveAssignment(),
            'settings' => self::saveSettings(),
            'check_update' => self::checkUpdate(),
            default => null,
        };
    }

    private static function createFromTag(): void
    {
        $tagId = isset($_POST['tag_id']) ? absint($_POST['tag_id']) : 0;
        $preset = isset($_POST['preset']) ? sanitize_key(wp_unslash($_POST['preset'])) : 'generic';
        $term = get_term($tagId, 'post_tag');
        if (!$term || is_wp_error($term) || !isset(Presets::all()[$preset])) {
            wp_safe_redirect(admin_url('admin.php?page=pkmt-create&pkmt_error=tag'));
            exit;
        }
        $title = isset($_POST['template_title'])
            ? sanitize_text_field(wp_unslash($_POST['template_title'])) : '';
        if ($title === '') {
            $title = Presets::all()[$preset]['label'] . ' - ' . $term->name;
        }
        $heroTitle = isset($_POST['hero_title'])
            ? sanitize_text_field(wp_unslash($_POST['hero_title'])) : '';
        $postId = wp_insert_post([
            'post_type' => Plugin::POST_TYPE,
            'post_status' => 'draft',
            'post_title' => $title,
            'post_content' => Presets::content($preset, $term->slug, $heroTitle),
        ], true);
        if (is_wp_error($postId)) {
            wp_safe_redirect(admin_url('admin.php?page=pkmt-create&pkmt_error=create'));
            exit;
        }
        update_post_meta($postId, Plugin::TAG_META, $tagId);
        update_term_meta($tagId, Plugin::TERM_META, $postId);
        wp_safe_redirect(admin_url('post.php?post=' . $postId . '&action=edit'));
        exit;
    }

    private static function saveAssignment(): void
    {
        $tagId = isset($_POST['tag_id']) ? absint($_POST['tag_id']) : 0;
        $templateId = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;
        if ($tagId > 0) {
            if ($templateId > 0) {
                update_term_meta($tagId, Plugin::TERM_META, $templateId);
                update_post_meta($templateId, Plugin::TAG_META, $tagId);
            } else {
                delete_term_meta($tagId, Plugin::TERM_META);
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=pkmt-assign&pkmt_saved=1'));
        exit;
    }

    private static function saveSettings(): void
    {
        $symbols = isset($_POST['ticker_symbols'])
            ? implode(',', Blocks::sanitizeSymbols(sanitize_text_field(wp_unslash($_POST['ticker_symbols'])))) : '';
        update_option(Plugin::OPTION, [
            'ticker_symbols' => $symbols,
            'disclaimer' => isset($_POST['disclaimer'])
                ? sanitize_textarea_field(wp_unslash($_POST['disclaimer'])) : '',
        ]);
        wp_safe_redirect(admin_url('admin.php?page=pkmt-settings&pkmt_saved=1'));
        exit;
    }

    private static function checkUpdate(): void
    {
        Updater::clearCache();
        delete_site_transient('update_plugins');
        wp_safe_redirect(admin_url('update-core.php?force-check=1'));
        exit;
    }


    public static function metaBox(): void
    {
        add_meta_box(
            'pkmt-template-settings',
            __('Microsite display', 'padangkita-microsite-tags'),
            [self::class, 'renderMetaBox'],
            Plugin::POST_TYPE,
            'side',
            'default'
        );
    }

    public static function renderMetaBox(object $post): void
    {
        $settings = Plugin::templateSettings((int)$post->ID);
        wp_nonce_field('pkmt_meta_box', 'pkmt_meta_nonce');
        $modes = [
            'default' => __('Use theme default', 'padangkita-microsite-tags'),
            'custom' => __('Custom microsite', 'padangkita-microsite-tags'),
            'disabled' => __('Disable', 'padangkita-microsite-tags'),
        ];
        $select = static function (string $name, string $label, array $options, string $value): void {
            echo '<p><label for="pkmt-' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
            echo '<select id="pkmt-' . esc_attr($name) . '" name="pkmt_settings[' . esc_attr($name) . ']" style="width:100%">';
            foreach ($options as $key => $text) {
                echo '<option value="' . esc_attr($key) . '"' . selected($value, $key, false) . '>'
                    . esc_html($text) . '</option>';
            }
            echo '</select></p>';
        };
        $select('header_mode', __('Header', 'padangkita-microsite-tags'), $modes, $settings['header_mode']);
        $select('footer_mode', __('Footer', 'padangkita-microsite-tags'), $modes, $settings['footer_mode']);
        $select('drawer_mode', __('Mobile drawer', 'padangkita-microsite-tags'), $modes, $settings['drawer_mode']);
        $select('color_scheme', __('Color scheme', 'padangkita-microsite-tags'), [
            'default' => __('Theme default', 'padangkita-microsite-tags'),
            'light' => __('Light', 'padangkita-microsite-tags'),
            'dark' => __('Dark', 'padangkita-microsite-tags'),
            'custom' => __('Custom background', 'padangkita-microsite-tags'),
        ], $settings['color_scheme']);
        ?>
        <p><label for="pkmt-background"><strong><?php esc_html_e('Custom background', 'padangkita-microsite-tags'); ?></strong></label><br>
            <input id="pkmt-background" type="color" name="pkmt_settings[background]"
                   value="<?php echo esc_attr($settings['background'] ?: '#ffffff'); ?>"></p>
        <p><label for="pkmt-accent"><strong><?php esc_html_e('Accent color', 'padangkita-microsite-tags'); ?></strong></label><br>
            <input id="pkmt-accent" type="color" name="pkmt_settings[accent]"
                   value="<?php echo esc_attr($settings['accent'] ?: '#052962'); ?>"></p>
        <p><label for="pkmt-logo"><strong><?php esc_html_e('Microsite logo URL', 'padangkita-microsite-tags'); ?></strong></label><br>
            <input id="pkmt-logo" type="url" name="pkmt_settings[logo_url]" style="width:100%"
                   value="<?php echo esc_attr($settings['logo_url']); ?>"></p>
        <p><label for="pkmt-menu"><strong><?php esc_html_e('Microsite menu', 'padangkita-microsite-tags'); ?></strong></label><br>
            <select id="pkmt-menu" name="pkmt_settings[menu_id]" style="width:100%">
                <option value="0"><?php esc_html_e('No menu', 'padangkita-microsite-tags'); ?></option>
                <?php foreach (wp_get_nav_menus() as $menu) : ?>
                    <option value="<?php echo esc_attr((string)$menu->term_id); ?>"
                        <?php selected($settings['menu_id'], $menu->term_id); ?>>
                        <?php echo esc_html($menu->name); ?>
                    </option>
                <?php endforeach; ?>
            </select></p>
        <p><label for="pkmt-tagline"><strong><?php esc_html_e('Footer tagline', 'padangkita-microsite-tags'); ?></strong></label><br>
            <input id="pkmt-tagline" type="text" name="pkmt_settings[footer_tagline]" style="width:100%"
                   value="<?php echo esc_attr($settings['footer_tagline']); ?>"></p>
        <?php
    }

    public static function saveMetaBox(int $postId): void
    {
        if (!isset($_POST['pkmt_meta_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pkmt_meta_nonce'])), 'pkmt_meta_box')
            || !current_user_can('edit_post', $postId)
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
            return;
        }
        $raw = isset($_POST['pkmt_settings']) && is_array($_POST['pkmt_settings'])
            ? wp_unslash($_POST['pkmt_settings']) : [];
        update_post_meta($postId, '_pkmt_settings', Plugin::sanitizeTemplateSettings($raw));
    }

    public static function templatesPage(): void
    {
        $templates = get_posts([
            'post_type' => Plugin::POST_TYPE,
            'post_status' => ['publish', 'draft', 'pending'],
            'posts_per_page' => 100,
            'orderby' => 'modified',
            'order' => 'DESC',
        ]);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Microsite Templates', 'padangkita-microsite-tags'); ?></h1>
            <p><?php esc_html_e('A published template overrides its tag archive. Drafts stay invisible and the theme archive keeps serving.', 'padangkita-microsite-tags'); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=pkmt-create')); ?>">
                <?php esc_html_e('Create from Tag', 'padangkita-microsite-tags'); ?></a></p>
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e('Template', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Tag', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Status', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Actions', 'padangkita-microsite-tags'); ?></th>
                </tr></thead>
                <tbody>
                <?php if (!$templates) : ?>
                    <tr><td colspan="4"><?php esc_html_e('No templates yet.', 'padangkita-microsite-tags'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($templates as $template) : ?>
                    <?php
                    $tagId = (int)get_post_meta($template->ID, Plugin::TAG_META, true);
                    $term = $tagId ? get_term($tagId, 'post_tag') : null;
                    $preview = $term && !is_wp_error($term)
                        ? add_query_arg([
                            'pkmt_preview' => $template->ID,
                            '_wpnonce' => wp_create_nonce('pkmt_preview_' . $template->ID),
                        ], get_term_link($term)) : '';
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($template->post_title); ?></strong></td>
                        <td><?php echo $term && !is_wp_error($term) ? esc_html($term->name . ' (' . $term->slug . ')') : '-'; ?></td>
                        <td><?php echo esc_html($template->post_status); ?></td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('post.php?post=' . $template->ID . '&action=edit')); ?>">
                                <?php esc_html_e('Edit builder', 'padangkita-microsite-tags'); ?></a>
                            <?php if ($preview) : ?>
                                | <a href="<?php echo esc_url($preview); ?>" target="_blank" rel="noopener">
                                    <?php esc_html_e('Preview', 'padangkita-microsite-tags'); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function createPage(): void
    {
        $tags = get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false, 'number' => 500, 'orderby' => 'count', 'order' => 'DESC']);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Create Microsite Template from Tag', 'padangkita-microsite-tags'); ?></h1>
            <p><?php esc_html_e('This creates a draft block template for the tag archive. No page is created and the tag URL does not change.', 'padangkita-microsite-tags'); ?></p>
            <form method="post">
                <?php wp_nonce_field('pkmt_create'); ?>
                <input type="hidden" name="pkmt_action" value="create">
                <table class="form-table">
                    <tr><th><label for="pkmt-tag"><?php esc_html_e('Tag', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-tag" name="tag_id" required>
                            <?php foreach ($tags as $tag) : ?>
                                <option value="<?php echo esc_attr((string)$tag->term_id); ?>">
                                    <?php echo esc_html($tag->name . ' (' . $tag->slug . ', ' . $tag->count . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select></td></tr>
                    <tr><th><label for="pkmt-preset"><?php esc_html_e('Preset', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-preset" name="preset">
                            <?php foreach (Presets::all() as $key => $preset) : ?>
                                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($preset['label']); ?></option>
                            <?php endforeach; ?>
                        </select></td></tr>
                    <tr><th><label for="pkmt-title"><?php esc_html_e('Template name', 'padangkita-microsite-tags'); ?></label></th>
                        <td><input id="pkmt-title" name="template_title" type="text" class="regular-text"
                                   placeholder="Stock Market Analyst"></td></tr>
                    <tr><th><label for="pkmt-hero"><?php esc_html_e('Hero title', 'padangkita-microsite-tags'); ?></label></th>
                        <td><input id="pkmt-hero" name="hero_title" type="text" class="regular-text"
                                   placeholder="Stock Market Analyst"></td></tr>
                </table>
                <?php submit_button(__('Create draft template', 'padangkita-microsite-tags')); ?>
            </form>
        </div>
        <?php
    }

    public static function assignPage(): void
    {
        $tags = get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false, 'number' => 500, 'orderby' => 'count', 'order' => 'DESC']);
        $templates = get_posts([
            'post_type' => Plugin::POST_TYPE,
            'post_status' => ['publish', 'draft', 'pending'],
            'posts_per_page' => 100,
        ]);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Tag Assignment', 'padangkita-microsite-tags'); ?></h1>
            <?php if (isset($_GET['pkmt_saved'])) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Assignment saved.', 'padangkita-microsite-tags'); ?></p></div>
            <?php endif; ?>
            <form method="post">
                <?php wp_nonce_field('pkmt_assign'); ?>
                <input type="hidden" name="pkmt_action" value="assign">
                <table class="form-table">
                    <tr><th><label for="pkmt-assign-tag"><?php esc_html_e('Tag', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-assign-tag" name="tag_id" required>
                            <?php foreach ($tags as $tag) : ?>
                                <option value="<?php echo esc_attr((string)$tag->term_id); ?>">
                                    <?php echo esc_html($tag->name . ' (' . $tag->slug . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select></td></tr>
                    <tr><th><label for="pkmt-assign-template"><?php esc_html_e('Template', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-assign-template" name="template_id">
                            <option value="0"><?php esc_html_e('None, use theme archive', 'padangkita-microsite-tags'); ?></option>
                            <?php foreach ($templates as $template) : ?>
                                <option value="<?php echo esc_attr((string)$template->ID); ?>">
                                    <?php echo esc_html($template->post_title . ' (' . $template->post_status . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Only a published template overrides the archive. Drafts can be previewed first.', 'padangkita-microsite-tags'); ?></p></td></tr>
                </table>
                <?php submit_button(__('Save assignment', 'padangkita-microsite-tags')); ?>
            </form>
        </div>
        <?php
    }

    public static function settingsPage(): void
    {
        $settings = Plugin::settings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Microsite Tags Settings', 'padangkita-microsite-tags'); ?></h1>
            <?php if (isset($_GET['pkmt_saved'])) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Settings saved.', 'padangkita-microsite-tags'); ?></p></div>
            <?php endif; ?>
            <form method="post">
                <?php wp_nonce_field('pkmt_settings'); ?>
                <input type="hidden" name="pkmt_action" value="settings">
                <table class="form-table">
                    <tr><th><label for="pkmt-symbols"><?php esc_html_e('Default ticker symbols', 'padangkita-microsite-tags'); ?></label></th>
                        <td><input id="pkmt-symbols" name="ticker_symbols" type="text" class="large-text"
                                   value="<?php echo esc_attr($settings['ticker_symbols']); ?>">
                        <p class="description"><?php esc_html_e('Comma separated TradingView symbols, for example NASDAQ:NDX, FTSE:UKX, TVC:GOLD.', 'padangkita-microsite-tags'); ?></p></td></tr>
                    <tr><th><label for="pkmt-disclaimer"><?php esc_html_e('Default disclaimer', 'padangkita-microsite-tags'); ?></label></th>
                        <td><textarea id="pkmt-disclaimer" name="disclaimer" rows="4" class="large-text"><?php echo esc_textarea($settings['disclaimer']); ?></textarea></td></tr>
                </table>
                <?php submit_button(__('Save settings', 'padangkita-microsite-tags')); ?>
            </form>
            <hr>
            <h2><?php esc_html_e('Updates', 'padangkita-microsite-tags'); ?></h2>
            <p><?php echo esc_html(sprintf(
                /* translators: %s: plugin version */
                __('Installed version: %s. Updates are checked against GitHub releases.', 'padangkita-microsite-tags'),
                PKMT_VERSION
            )); ?></p>
            <form method="post">
                <?php wp_nonce_field('pkmt_check_update'); ?>
                <input type="hidden" name="pkmt_action" value="check_update">
                <?php submit_button(__('Check for updates now', 'padangkita-microsite-tags'), 'secondary'); ?>
            </form>
        </div>
        <?php
    }
}
