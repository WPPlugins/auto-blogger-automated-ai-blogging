<?php

/**
 * Plugin Name:       Auto Blogger – Automated AI Blogging
 * Plugin URI:        https://auto-blogger.ai
 * Description:       Connect your Auto Blogger account and import published posts via secure webhooks.
 * Version:           1.0.25
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Auto Blogger
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       auto-blogger-automated-ai-blogging
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('AUTO_BLOGGER_VERSION', '1.0.25');
define('AUTO_BLOGGER_PLUGIN_FILE', __FILE__);
define('AUTO_BLOGGER_PLUGIN_DIR', plugin_dir_path(__FILE__));

require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-settings.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-oauth-client.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-api-client.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-permalink.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-website-catalog.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-media-import.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-cache-purge.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-post-sync.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-bulk-sync.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-webhook-controller.php';
require_once AUTO_BLOGGER_PLUGIN_DIR.'includes/class-plugin.php';

Auto_Blogger_Plugin::instance()->boot();

register_activation_hook(__FILE__, [Auto_Blogger_Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [Auto_Blogger_Plugin::class, 'deactivate']);
