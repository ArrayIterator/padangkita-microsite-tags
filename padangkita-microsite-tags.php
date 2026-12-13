<?php

/**
 * Plugin Name: Custom Microsite Tags for Padangkita Theme
 * Plugin URI: https://github.com/ArrayIterator/padangkita-microsite-tags
 * Description: Turns a tag archive into a microsite with a block template builder, without changing the tag URL.
 * Version: 0.2.2
 * Author: Padangkita
 * Author URI: https://padangkita.com
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * Text Domain: padangkita-microsite-tags
 * Domain Path: /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    return;
}

define('PKMT_VERSION', '0.2.2');
define('PKMT_FILE', __FILE__);
define('PKMT_DIR', plugin_dir_path(__FILE__));
define('PKMT_URL', plugin_dir_url(__FILE__));

require_once PKMT_DIR . 'inc/Presets.php';
require_once PKMT_DIR . 'inc/Blocks.php';
require_once PKMT_DIR . 'inc/RestGuard.php';
require_once PKMT_DIR . 'inc/Livescore.php';
require_once PKMT_DIR . 'inc/Templates.php';
require_once PKMT_DIR . 'inc/Frontend.php';
require_once PKMT_DIR . 'inc/Admin.php';
require_once PKMT_DIR . 'inc/Updater.php';
require_once PKMT_DIR . 'inc/Plugin.php';

register_activation_hook(__FILE__, [Padangkita\MicrositeTags\Templates::class, 'install']);
register_deactivation_hook(__FILE__, [Padangkita\MicrositeTags\Plugin::class, 'deactivate']);
Padangkita\MicrositeTags\Plugin::boot();
