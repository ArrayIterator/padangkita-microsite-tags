<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use Throwable;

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
        add_submenu_page(
            'pkmt',
            __('Templates', 'padangkita-microsite-tags'),
            __('Templates', 'padangkita-microsite-tags'),
            'manage_options',
            'pkmt',
            [self::class, 'templatesPage']
        );
        add_submenu_page(
            'pkmt',
            __('Create from Tag', 'padangkita-microsite-tags'),
            __('Create from Tag', 'padangkita-microsite-tags'),
            'manage_options',
            'pkmt-create',
            [self::class, 'createPage']
        );
        add_submenu_page(
            'pkmt',
            __('Tag Assignment', 'padangkita-microsite-tags'),
            __('Tag Assignment', 'padangkita-microsite-tags'),
            'manage_options',
            'pkmt-assign',
            [self::class, 'assignPage']
        );
        add_submenu_page(
            'pkmt',
            __('Settings', 'padangkita-microsite-tags'),
            __('Settings', 'padangkita-microsite-tags'),
            'manage_options',
            'pkmt-settings',
            [self::class, 'settingsPage']
        );
        add_submenu_page(
            null,
            __('Microsite Builder', 'padangkita-microsite-tags'),
            __('Microsite Builder', 'padangkita-microsite-tags'),
            'manage_options',
            'pkmt-builder',
            [self::class, 'builderPage']
        );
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

    public static function errorNotice(): void
    {
        try {
            if (!current_user_can('manage_options')) {
                return;
            }
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if (!$screen || !str_contains((string)($screen->id ?? ''), 'pkmt')) {
                return;
            }
            $last = get_transient('pkmt_last_error');
            if (!is_array($last) || empty($last['message'])) {
                return;
            }
            echo '<div class="notice notice-error"><p>';
            echo esc_html(sprintf(
                /* translators: %s: error message */
                __('A microsite template failed to render and the theme archive was served instead. Last error: %s', 'padangkita-microsite-tags'),
                (string)$last['message']
            ));
            echo '</p></div>';
        } catch (Throwable) {
        }
    }

    public static function actionLinks(array $links): array
    {
        $links[] = '<a href="' . esc_url(admin_url('admin.php?page=pkmt')) . '">'
            . esc_html__('Microsite Tags', 'padangkita-microsite-tags') . '</a>';
        return $links;
    }

    private static function enqueueSelect2(): void
    {
        wp_enqueue_style(
            'pkmt-select2',
            PKMT_URL . 'assets/vendor/select2/select2.min.css',
            [],
            '4.1.0-rc.0'
        );
        wp_enqueue_script(
            'pkmt-select2',
            PKMT_URL . 'assets/vendor/select2/select2.min.js',
            ['jquery'],
            '4.1.0-rc.0',
            true
        );
    }

    public static function enqueueAdmin(): void
    {
        try {
            $page = sanitize_key((string)($_GET['page'] ?? ''));
            if (
                !in_array($page, ['pkmt-create', 'pkmt-assign'], true)
                || !current_user_can('manage_options')
            ) {
                return;
            }
            self::enqueueSelect2();
            wp_enqueue_script(
                'pkmt-admin',
                PKMT_URL . 'assets/js/admin.js',
                ['jquery', 'pkmt-select2'],
                PKMT_VERSION,
                true
            );
            wp_localize_script('pkmt-admin', 'pkmtAdminSearch', [
                'restUrl' => esc_url_raw(rest_url('pkmt/v1/search')),
                'nonce' => wp_create_nonce('wp_rest'),
                'placeholder' => __('Search tags', 'padangkita-microsite-tags'),
                'pagePlaceholder' => __('Search pages', 'padangkita-microsite-tags'),
            ]);
        } catch (Throwable $error) {
            Frontend::logError('admin assets', $error);
        }
    }

    public static function enqueueBuilder(): void
    {
        try {
            if (($_GET['page'] ?? '') !== 'pkmt-builder' || !current_user_can('manage_options')) {
                return;
            }
            self::enqueueSelect2();
            $templateId = isset($_GET['template_id']) ? absint($_GET['template_id']) : 0;
            $template = Templates::get($templateId);
            if ($template === null) {
                return;
            }
            wp_enqueue_media();
            wp_enqueue_style('wp-components');
            wp_enqueue_style('pkmt-microsite', PKMT_URL . 'assets/css/microsite.css', [], PKMT_VERSION);
            wp_enqueue_style('pkmt-editor', PKMT_URL . 'assets/css/editor.css', ['pkmt-microsite'], PKMT_VERSION);
            wp_register_script(
                'pkmt-blocks',
                PKMT_URL . 'assets/js/blocks.js',
                ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n'],
                PKMT_VERSION,
                true
            );
            wp_enqueue_script(
                'pkmt-builder',
                PKMT_URL . 'assets/js/builder.js',
                [
                    'pkmt-blocks', 'wp-element', 'wp-blocks', 'wp-block-editor', 'wp-block-library',
                    'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'jquery', 'pkmt-select2',
                ],
                PKMT_VERSION,
                true
            );
            $targetUrl = self::targetUrl($template);
            $preview = $targetUrl !== ''
                ? add_query_arg([
                    'pkmt_preview' => $template['id'],
                    '_wpnonce' => wp_create_nonce('pkmt_preview_' . $template['id']),
                ], $targetUrl) : '';
            wp_set_script_translations('pkmt-blocks', 'padangkita-microsite-tags', PKMT_DIR . 'languages');
            wp_set_script_translations('pkmt-builder', 'padangkita-microsite-tags', PKMT_DIR . 'languages');
            wp_localize_script('pkmt-builder', 'pkmtBuilder', [
                'template' => $template,
                'previewUrl' => $preview,
                'listUrl' => admin_url('admin.php?page=pkmt'),
                'restNonce' => wp_create_nonce('wp_rest'),
                'allowedBlocks' => Plugin::allowedBlockNames(),
                'menus' => array_map(
                    static fn (object $menu): array => ['id' => (int)$menu->term_id, 'name' => $menu->name],
                    wp_get_nav_menus()
                ),
            ]);
        } catch (Throwable $error) {
            Frontend::logError('builder assets', $error);
        }
    }

    public static function handleActions(): void
    {
        try {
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
                'publish', 'unpublish', 'rollback', 'delete' => self::templateAction($action),
                default => null,
            };
        } catch (Throwable $error) {
            Frontend::logError('admin action', $error);
            wp_safe_redirect(admin_url('admin.php?page=pkmt&pkmt_error=action'));
            exit;
        }
    }

    private static function createFromTag(): void
    {
        $targetType = isset($_POST['target_type'])
            ? sanitize_key(wp_unslash($_POST['target_type'])) : 'tag';
        $targetType = in_array($targetType, ['tag', 'page'], true) ? $targetType : 'tag';
        $targetId = isset($_POST['target_id'])
            ? absint($_POST['target_id'])
            : (isset($_POST['tag_id']) ? absint($_POST['tag_id']) : 0);
        $preset = isset($_POST['preset']) ? sanitize_key(wp_unslash($_POST['preset'])) : 'generic';
        if (!isset(Presets::all()[$preset]) || $targetId <= 0) {
            wp_safe_redirect(admin_url('admin.php?page=pkmt-create&pkmt_error=tag'));
            exit;
        }
        $targetName = '';
        $sourceSlug = '';
        if ($targetType === 'page') {
            $page = get_post($targetId);
            if (!$page || ($page->post_type ?? '') !== 'page') {
                wp_safe_redirect(admin_url('admin.php?page=pkmt-create&pkmt_error=tag'));
                exit;
            }
            $targetName = get_the_title($page);
        } else {
            $term = get_term($targetId, 'post_tag');
            if (!$term || is_wp_error($term)) {
                wp_safe_redirect(admin_url('admin.php?page=pkmt-create&pkmt_error=tag'));
                exit;
            }
            $targetName = $term->name;
            $sourceSlug = $term->slug;
        }
        $title = isset($_POST['template_title'])
            ? sanitize_text_field(wp_unslash($_POST['template_title'])) : '';
        if ($title === '') {
            $title = Presets::all()[$preset]['label'] . ' - ' . $targetName;
        }
        $heroTitle = isset($_POST['hero_title'])
            ? sanitize_text_field(wp_unslash($_POST['hero_title'])) : '';
        if ($heroTitle === '' && $targetType === 'page') {
            $heroTitle = $targetName;
        }
        $templateId = Templates::create([
            'name' => $title,
            'tag_id' => $targetType === 'tag' ? $targetId : 0,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'blocks' => Presets::content($preset, $sourceSlug, $heroTitle),
            'settings' => [],
            'author_id' => get_current_user_id(),
        ]);
        if ($templateId === null) {
            wp_safe_redirect(admin_url('admin.php?page=pkmt-create&pkmt_error=create'));
            exit;
        }
        wp_safe_redirect(admin_url('admin.php?page=pkmt-builder&template_id=' . $templateId));
        exit;
    }

    private static function saveAssignment(): void
    {
        $targetType = isset($_POST['target_type'])
            ? sanitize_key(wp_unslash($_POST['target_type'])) : 'tag';
        $targetType = in_array($targetType, ['tag', 'page'], true) ? $targetType : 'tag';
        $targetId = isset($_POST['target_id'])
            ? absint($_POST['target_id'])
            : (isset($_POST['tag_id']) ? absint($_POST['tag_id']) : 0);
        $templateId = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;
        $ok = $templateId > 0 && $targetId > 0
            && Templates::assign($templateId, $targetId, $targetType);
        wp_safe_redirect(admin_url('admin.php?page=pkmt-assign&' . ($ok ? 'pkmt_saved=1' : 'pkmt_error=assign')));
        exit;
    }

    private static function templateAction(string $action): void
    {
        $templateId = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;
        $ok = match ($action) {
            'publish' => Templates::publish($templateId),
            'unpublish' => Templates::unpublish($templateId),
            'rollback' => Templates::rollback($templateId),
            'delete' => Templates::delete($templateId),
            default => false,
        };
        wp_safe_redirect(admin_url('admin.php?page=pkmt&' . ($ok ? 'pkmt_saved=1' : 'pkmt_error=' . $action)));
        exit;
    }

    private static function saveSettings(): void
    {
        update_option(Plugin::OPTION, [
            'auto_update' => isset($_POST['auto_update']) ? 1 : 0,
        ]);
        update_option('pkmt_delete_data_on_uninstall', isset($_POST['delete_data']) ? 1 : 0);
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


    private static function term(int $tagId): ?object
    {
        try {
            $term = $tagId > 0 ? get_term($tagId, 'post_tag') : null;
            return $term && !is_wp_error($term) ? $term : null;
        } catch (Throwable $error) {
            Frontend::logError('admin tag load', $error);
            return null;
        }
    }


    private static function targetUrl(array $template): string
    {
        try {
            if (($template['target_type'] ?? 'tag') === 'page') {
                $url = get_permalink((int)$template['target_id']);
                return is_string($url) ? $url : '';
            }
            $term = self::term((int)$template['target_id']);
            if (!$term) {
                return '';
            }
            $url = get_term_link($term);
            return is_string($url) ? $url : '';
        } catch (Throwable $error) {
            Frontend::logError('admin target url', $error);
            return '';
        }
    }

    private static function targetLabel(array $template): string
    {
        try {
            if (($template['target_type'] ?? 'tag') === 'page') {
                $title = get_the_title((int)$template['target_id']);
                return $title !== '' ? $title . ' (page)' : '-';
            }
            $term = self::term((int)$template['target_id']);
            return $term ? $term->name . ' (' . $term->slug . ')' : '-';
        } catch (Throwable) {
            return '-';
        }
    }

    public static function builderPage(): void
    {
        $templateId = isset($_GET['template_id']) ? absint($_GET['template_id']) : 0;
        if (Templates::get($templateId) === null) {
            echo '<div class="wrap"><h1>' . esc_html__('Microsite Builder', 'padangkita-microsite-tags') . '</h1>';
            echo '<div class="notice notice-error"><p>'
                . esc_html__('Template not found. The theme archive keeps serving visitors.', 'padangkita-microsite-tags')
                . '</p></div></div>';
            return;
        }
        echo '<div class="wrap pkmt-builder-wrap"><div id="pkmt-builder-root"></div></div>';
    }

    private static function actionForm(string $action, int $templateId, string $label, bool $confirm = false): void
    {
        ?>
        <form method="post" style="display:inline"
            <?php if ($confirm) :
                ?>onsubmit="return confirm('<?php echo esc_js(__('Delete this template and its revisions?', 'padangkita-microsite-tags')); ?>')"<?php
            endif; ?>>
            <?php wp_nonce_field('pkmt_' . $action); ?>
            <input type="hidden" name="pkmt_action" value="<?php echo esc_attr($action); ?>">
            <input type="hidden" name="template_id" value="<?php echo esc_attr((string)$templateId); ?>">
            <button type="submit" class="button-link"><?php echo esc_html($label); ?></button>
        </form>
        <?php
    }

    public static function templatesPage(): void
    {
        $templates = Templates::all();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Microsite Templates', 'padangkita-microsite-tags'); ?></h1>
            <p><?php esc_html_e('A published template overrides its tag archive. Drafts stay invisible and the theme archive keeps serving.', 'padangkita-microsite-tags'); ?></p>
            <?php if (isset($_GET['pkmt_saved'])) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Saved.', 'padangkita-microsite-tags'); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['pkmt_error'])) : ?>
                <div class="notice notice-error"><p><?php esc_html_e('The action failed safely. The theme archive keeps serving visitors.', 'padangkita-microsite-tags'); ?></p></div>
            <?php endif; ?>
            <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=pkmt-create')); ?>">
                <?php esc_html_e('Create from Tag', 'padangkita-microsite-tags'); ?></a></p>
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e('Template', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Target', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Status', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Updated', 'padangkita-microsite-tags'); ?></th>
                    <th><?php esc_html_e('Actions', 'padangkita-microsite-tags'); ?></th>
                </tr></thead>
                <tbody>
                <?php if (!$templates) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No templates yet.', 'padangkita-microsite-tags'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($templates as $template) : ?>
                    <?php
                    $targetUrl = self::targetUrl($template);
                    $preview = $targetUrl !== ''
                        ? add_query_arg([
                            'pkmt_preview' => $template['id'],
                            '_wpnonce' => wp_create_nonce('pkmt_preview_' . $template['id']),
                        ], $targetUrl) : '';
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($template['name']); ?></strong></td>
                        <td><?php echo esc_html(self::targetLabel($template)); ?></td>
                        <td><?php echo esc_html($template['status']); ?></td>
                        <td><?php echo esc_html($template['updated_at']); ?></td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=pkmt-builder&template_id=' . $template['id'])); ?>">
                                <?php esc_html_e('Edit builder', 'padangkita-microsite-tags'); ?></a>
                            <?php if ($preview) : ?>
                                | <a href="<?php echo esc_url($preview); ?>" target="_blank" rel="noopener">
                                    <?php esc_html_e('Preview', 'padangkita-microsite-tags'); ?></a>
                            <?php endif; ?>
                            | <?php $template['status'] === 'published'
                                ? self::actionForm('unpublish', $template['id'], __('Unpublish', 'padangkita-microsite-tags'))
                                : self::actionForm('publish', $template['id'], __('Publish', 'padangkita-microsite-tags')); ?>
                            | <?php self::actionForm('rollback', $template['id'], __('Rollback', 'padangkita-microsite-tags')); ?>
                            | <?php self::actionForm('delete', $template['id'], __('Delete', 'padangkita-microsite-tags'), true); ?>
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
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Create Microsite Template from Tag', 'padangkita-microsite-tags'); ?></h1>
            <p><?php esc_html_e('This creates a draft block template for the tag archive. No page is created and the tag URL does not change.', 'padangkita-microsite-tags'); ?></p>
            <?php if (isset($_GET['pkmt_error'])) : ?>
                <div class="notice notice-error"><p><?php esc_html_e('Template could not be created. Nothing was published.', 'padangkita-microsite-tags'); ?></p></div>
            <?php endif; ?>
            <form method="post">
                <?php wp_nonce_field('pkmt_create'); ?>
                <input type="hidden" name="pkmt_action" value="create">
                <table class="form-table">
                    <tr><th><label for="pkmt-target-type"><?php esc_html_e('Target type', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-target-type" class="pkmt-target-type" name="target_type">
                            <option value="tag"><?php esc_html_e('Tag', 'padangkita-microsite-tags'); ?></option>
                            <option value="page"><?php esc_html_e('Page', 'padangkita-microsite-tags'); ?></option>
                        </select></td></tr>
                    <tr><th><label for="pkmt-tag"><?php esc_html_e('Target', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-tag" class="pkmt-tag-select" name="target_id" required></select>
                        <p class="description"><?php esc_html_e('The existing tag or page URL stays the same. No duplicate page is created.', 'padangkita-microsite-tags'); ?></p></td></tr>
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
        $templates = Templates::all();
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
                    <tr><th><label for="pkmt-assign-target-type"><?php esc_html_e('Target type', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-assign-target-type" class="pkmt-target-type" name="target_type">
                            <option value="tag"><?php esc_html_e('Tag', 'padangkita-microsite-tags'); ?></option>
                            <option value="page"><?php esc_html_e('Page', 'padangkita-microsite-tags'); ?></option>
                        </select></td></tr>
                    <tr><th><label for="pkmt-assign-tag"><?php esc_html_e('Target', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-assign-tag" class="pkmt-tag-select" name="target_id" required></select></td></tr>
                    <tr><th><label for="pkmt-assign-template"><?php esc_html_e('Template', 'padangkita-microsite-tags'); ?></label></th>
                        <td><select id="pkmt-assign-template" name="template_id" required>
                            <?php foreach ($templates as $template) : ?>
                                <option value="<?php echo esc_attr((string)$template['id']); ?>">
                                    <?php echo esc_html($template['name'] . ' (' . $template['status'] . ')'); ?>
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
        try {
            $deleteData = (int)get_option('pkmt_delete_data_on_uninstall', 0) === 1;
        } catch (Throwable $error) {
            Frontend::logError('uninstall setting read', $error);
            $deleteData = false;
        }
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
                    <tr><th><?php esc_html_e('Automatic updates', 'padangkita-microsite-tags'); ?></th>
                        <td><label><input type="checkbox" name="auto_update" value="1" <?php checked(!empty($settings['auto_update'])); ?>>
                            <?php esc_html_e('Automatically update this plugin from GitHub releases', 'padangkita-microsite-tags'); ?></label></td></tr>
                    <tr><th><?php esc_html_e('Uninstall data', 'padangkita-microsite-tags'); ?></th>
                        <td><label><input type="checkbox" name="delete_data" value="1" <?php checked($deleteData); ?>>
                            <?php esc_html_e('Delete template tables and settings when the plugin is uninstalled', 'padangkita-microsite-tags'); ?></label>
                        <p class="description"><?php esc_html_e('Off by default. Templates stay in the database unless this is enabled.', 'padangkita-microsite-tags'); ?></p></td></tr>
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
