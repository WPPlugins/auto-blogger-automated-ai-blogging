<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('auto_blogger_settings');
delete_option('auto_blogger_run_log');
delete_option('auto_blogger_post_map');
delete_option('auto_blogger_post_map_ready');
delete_option('auto_blogger_encryption_key');
delete_option('auto_blogger_refresh_lock');
wp_clear_scheduled_hook('auto_blogger_refresh_token');

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$auto_blogger_option_names = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options}
        WHERE option_name LIKE %s
            OR option_name LIKE %s
            OR option_name LIKE %s",
        $wpdb->esc_like('auto_blogger_idem_').'%',
        $wpdb->esc_like('_transient_auto_blogger_idem_').'%',
        $wpdb->esc_like('_transient_timeout_auto_blogger_idem_').'%',
    ),
);

if (is_array($auto_blogger_option_names)) {
    foreach ($auto_blogger_option_names as $auto_blogger_option_name) {
        delete_option((string) $auto_blogger_option_name);
    }
}
