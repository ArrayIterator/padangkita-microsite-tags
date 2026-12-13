<?php
declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    return;
}

try {
    if ((int)get_option('pkmt_delete_data_on_uninstall', 0) !== 1) {
        return;
    }
    global $wpdb;
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'pkmt_template_revisions');
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'pkmt_templates');
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'pkmt_livescore_matches');
    delete_option('pkmt_settings');
    delete_option('pkmt_db_version');
    delete_option('pkmt_delete_data_on_uninstall');
    delete_option('pkmt_rest_secret');
    delete_option('pkmt_livescore_cache_gen');
    delete_option('pkmt_livescore_last_cleanup');
    delete_transient('pkmt_last_error');
} catch (Throwable) {
    // Uninstall must not fatal; leftover tables are safer than a broken removal.
}
