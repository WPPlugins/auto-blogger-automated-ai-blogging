<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void
    {
        add_filter('allowed_redirect_hosts', [$this, 'allowRedirectHosts']);
        add_action('init', [Auto_Blogger_Settings::class, 'maybeRebuildPostMap'], 1);
        add_action('rest_api_init', [new Auto_Blogger_Webhook_Controller(), 'registerRoutes']);
        add_action('admin_menu', [new Auto_Blogger_Admin(), 'registerMenu']);
        add_action('admin_init', [new Auto_Blogger_Admin(), 'handleOAuthCallback']);
        add_action('admin_init', [new Auto_Blogger_Admin(), 'handleFormSubmit']);
        add_action(Auto_Blogger_OAuth_Client::REFRESH_CRON_HOOK, [new Auto_Blogger_OAuth_Client(), 'refreshFromCron']);
        add_action('init', [Auto_Blogger_OAuth_Client::class, 'scheduleRefresh']);
    }

    /**
     * @param  array<int, string>  $hosts
     * @return array<int, string>
     */
    public function allowRedirectHosts(array $hosts): array
    {
        $hosts[] = 'auto-blogger.ai';

        $apiBase = (string) Auto_Blogger_Settings::get()['api_base_url'];
        if ($apiBase !== '') {
            $host = wp_parse_url($apiBase, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $hosts[] = $host;
            }
        }

        return array_values(array_unique(array_filter($hosts)));
    }

    public static function activate(): void
    {
        Auto_Blogger_OAuth_Client::scheduleRefresh();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        Auto_Blogger_OAuth_Client::unscheduleRefresh();
        flush_rewrite_rules();
    }
}

require_once AUTO_BLOGGER_PLUGIN_DIR.'admin/class-admin.php';
