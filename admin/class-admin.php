<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Admin
{
    public function registerMenu(): void
    {
        add_options_page(
            __('Auto Blogger', 'auto-blogger-automated-ai-blogging'),
            __('Auto Blogger', 'auto-blogger-automated-ai-blogging'),
            'manage_options',
            'auto-blogger',
            [$this, 'renderSettingsPage'],
        );
    }

    public function handleOAuthCallback(): void
    {
        if (! is_admin() || ! current_user_can('manage_options')) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth redirect callback verified with PKCE.
        if (! isset($_GET['page']) || sanitize_key(wp_unslash((string) $_GET['page'])) !== 'auto-blogger') {
            return;
        }

        if (
            isset($_GET['auto_blogger_oauth'], $_GET['code'])
            && sanitize_text_field(wp_unslash((string) $_GET['auto_blogger_oauth'])) === '1'
            && is_string($_GET['code'])
        ) {
            $oauth = new Auto_Blogger_OAuth_Client();
            $tokens = $oauth->exchangeCode(sanitize_text_field(wp_unslash($_GET['code'])));
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            if ($tokens === null) {
                add_settings_error('auto_blogger', 'oauth_failed', __('Could not connect to Auto Blogger. Try again.', 'auto-blogger-automated-ai-blogging'));

                return;
            }

            Auto_Blogger_Settings::save([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_at' => time() + $tokens['expires_in'],
            ]);

            wp_safe_redirect(admin_url('options-general.php?page=auto-blogger&connected=1'));
            exit;
        }

        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function handleFormSubmit(): void
    {
        if (! is_admin() || ! current_user_can('manage_options')) {
            return;
        }

        $requestMethod = isset($_SERVER['REQUEST_METHOD'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD']))
            : '';

        if ($requestMethod !== 'POST') {
            return;
        }

        if (! isset($_POST['auto_blogger_action'])) {
            return;
        }

        check_admin_referer('auto_blogger_settings');

        $action = sanitize_key((string) wp_unslash($_POST['auto_blogger_action']));
        $post = wp_unslash($_POST);

        if ($action === 'save_settings') {
            $this->saveSettings($post);

            return;
        }

        if ($action === 'connect') {
            $oauth = new Auto_Blogger_OAuth_Client();
            if ($oauth->clientId() === '') {
                add_settings_error(
                    'auto_blogger',
                    'oauth_unavailable',
                    __('Could not reach Auto Blogger to start sign-in. Check the app URL above and try again.', 'auto-blogger-automated-ai-blogging'),
                );

                return;
            }

            wp_safe_redirect(esc_url_raw($oauth->authorizationUrl()));
            exit;
        }

        if ($action === 'disconnect') {
            $this->disconnect();
            add_settings_error('auto_blogger', 'disconnected', __('Disconnected from Auto Blogger.', 'auto-blogger-automated-ai-blogging'), 'updated');

            return;
        }

        if ($action === 'create_website') {
            $this->createWebsite();

            return;
        }

        if ($action === 'register_webhook') {
            $this->registerWebhook($post);

            return;
        }

        if ($action === 'sync_posts') {
            $this->syncPosts($post);

            return;
        }

        if ($action === 'clear_log') {
            Auto_Blogger_Settings::clearRunLog();
            add_settings_error('auto_blogger', 'log_cleared', __('Run log cleared.', 'auto-blogger-automated-ai-blogging'), 'updated');
        }
    }

    public function renderSettingsPage(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $auto_blogger_view = $this->prepareSettingsPageData();

        include AUTO_BLOGGER_PLUGIN_DIR.'admin/partials/settings-page.php';
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareSettingsPageData(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only flag after OAuth redirect.
        $connectedNotice = isset($_GET['connected'])
            && sanitize_text_field(wp_unslash((string) $_GET['connected'])) === '1';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $settings = Auto_Blogger_Settings::get();
        $authenticated = Auto_Blogger_Settings::isAuthenticated();
        $websites = [];
        $matchedWebsite = null;
        $account = null;
        $apiError = '';
        $defaultWebsiteUuid = (string) ($settings['website_uuid'] ?? '');
        $wpSiteUrl = Auto_Blogger_Website_Catalog::wordpressSiteUrl();

        if ($authenticated) {
            $api = new Auto_Blogger_Api_Client();
            $account = $api->me();
            $catalog = $api->listWebsites($wpSiteUrl);

            if (is_array($catalog)) {
                $websites = Auto_Blogger_Website_Catalog::filterSelectable($catalog['websites']);
                $matchedWebsite = is_array($catalog['matched'] ?? null) ? $catalog['matched'] : null;

                if ($defaultWebsiteUuid === '' && $matchedWebsite !== null) {
                    $defaultWebsiteUuid = (string) ($matchedWebsite['uuid'] ?? '');
                }
            } elseif ($account === null) {
                $apiError = __('Could not reach Auto Blogger. Check the app URL and try disconnecting, then connect again.', 'auto-blogger-automated-ai-blogging');
            }
        }

        $selectedWebsiteLabel = '';

        if ($defaultWebsiteUuid !== '' && $websites !== []) {
            foreach ($websites as $auto_blogger_website) {
                if ((string) ($auto_blogger_website['uuid'] ?? '') === $defaultWebsiteUuid) {
                    $selectedWebsiteLabel = (string) ($auto_blogger_website['label'] ?? $auto_blogger_website['url'] ?? '');
                    break;
                }
            }
        }

        if ($selectedWebsiteLabel === '' && $matchedWebsite !== null) {
            $selectedWebsiteLabel = Auto_Blogger_Website_Catalog::label($matchedWebsite);
        }

        $syncWebsiteUuid = $defaultWebsiteUuid !== ''
            ? $defaultWebsiteUuid
            : (is_array($matchedWebsite) ? (string) ($matchedWebsite['uuid'] ?? '') : '');

        $mapping = is_array($settings['import_mapping'] ?? null)
            ? $settings['import_mapping']
            : Auto_Blogger_Settings::defaults()['import_mapping'];

        return [
            'connected_notice' => $connectedNotice,
            'settings' => $settings,
            'authenticated' => $authenticated,
            'webhook_registered' => Auto_Blogger_Settings::hasWebhook(),
            'run_log' => (string) get_option(Auto_Blogger_Settings::RUN_LOG_KEY, ''),
            'webhook_url' => rest_url('auto-blogger/v1/webhook'),
            'account' => $account,
            'websites' => $websites,
            'matched_website' => $matchedWebsite,
            'wp_site_url' => $wpSiteUrl,
            'api_error' => $apiError,
            'default_website_uuid' => $defaultWebsiteUuid,
            'selected_website_label' => $selectedWebsiteLabel,
            'sync_website_uuid' => $syncWebsiteUuid,
            'mapping' => $mapping,
            'seraphinite_detected' => Auto_Blogger_Cache_Purge::isAvailable(),
            'seraphinite_auto_revalidate' => (bool) ($settings['seraphinite_auto_revalidate'] ?? false),
            'users' => get_users(['fields' => ['ID', 'display_name']]),
            'categories' => get_categories(['hide_empty' => 0]),
            'post_types' => get_post_types(['public' => true], 'objects'),
        ];
    }

    /**
     * @param  array<string, mixed>  $post
     */
    private function saveSettings(array $post): void
    {
        $apiBase = isset($post['api_base_url']) ? esc_url_raw((string) $post['api_base_url']) : '';
        $mapping = [
            'post_type' => sanitize_key((string) ($post['import_post_type'] ?? 'post')),
            'category' => absint($post['import_category'] ?? 0),
            'author' => absint($post['import_author'] ?? 0),
            'post_status' => sanitize_key((string) ($post['import_post_status'] ?? 'draft')),
        ];

        Auto_Blogger_Settings::save([
            'api_base_url' => $apiBase !== '' ? rtrim($apiBase, '/') : 'https://auto-blogger.ai',
            'import_mapping' => $mapping,
            'seraphinite_auto_revalidate' => isset($post['seraphinite_auto_revalidate']),
        ]);

        add_settings_error('auto_blogger', 'saved', __('Settings saved.', 'auto-blogger-automated-ai-blogging'), 'updated');
    }

    private function createWebsite(): void
    {
        $api = new Auto_Blogger_Api_Client();
        $siteUrl = Auto_Blogger_Website_Catalog::wordpressSiteUrl();
        $website = $api->createWebsite($siteUrl);

        if ($website === null) {
            add_settings_error(
                'auto_blogger',
                'website_create_failed',
                __('Could not add this site to Auto Blogger. Check your subscription in Auto Blogger or try again.', 'auto-blogger-automated-ai-blogging'),
            );

            return;
        }

        $uuid = (string) ($website['uuid'] ?? '');
        if ($uuid === '') {
            add_settings_error('auto_blogger', 'website_create_failed', __('Could not add this site to Auto Blogger.', 'auto-blogger-automated-ai-blogging'));

            return;
        }

        Auto_Blogger_Settings::save(['website_uuid' => $uuid]);

        $this->syncPermalinkForWebsite($uuid);

        add_settings_error(
            'auto_blogger',
            'website_created',
            sprintf(
                /* translators: %s: website label or URL */
                __('Added %s to Auto Blogger. Register the webhook below to start receiving posts.', 'auto-blogger-automated-ai-blogging'),
                Auto_Blogger_Website_Catalog::label($website),
            ),
            'updated',
        );
    }

    /**
     * @param  array<string, mixed>  $post
     */
    private function registerWebhook(array $post): void
    {
        $websiteUuid = isset($post['website_uuid']) ? sanitize_text_field((string) $post['website_uuid']) : '';
        if ($websiteUuid === '') {
            add_settings_error('auto_blogger', 'website_required', __('Select a website.', 'auto-blogger-automated-ai-blogging'));

            return;
        }

        $secret = bin2hex(random_bytes(32));
        $webhookUrl = rest_url('auto-blogger/v1/webhook');

        $api = new Auto_Blogger_Api_Client();
        $integration = $api->createWebhookIntegration($websiteUuid, $webhookUrl, $secret);

        if ($integration === null) {
            add_settings_error('auto_blogger', 'webhook_failed', __('Could not register webhook. Check your connection.', 'auto-blogger-automated-ai-blogging'));

            return;
        }

        Auto_Blogger_Settings::save([
            'website_uuid' => $websiteUuid,
            'integration_id' => (int) ($integration['id'] ?? 0),
            'webhook_secret' => $secret,
        ]);

        $this->syncPermalinkForWebsite($websiteUuid);

        add_settings_error('auto_blogger', 'webhook_ok', __('Webhook registered. Published posts will sync to WordPress.', 'auto-blogger-automated-ai-blogging'), 'updated');
    }

    private function syncPermalinkForWebsite(string $websiteUuid): void
    {
        if ($websiteUuid === '') {
            return;
        }

        (new Auto_Blogger_Api_Client())->updateWebsitePermalink(
            $websiteUuid,
            Auto_Blogger_Permalink::structure_for_api(),
        );
    }

    /**
     * @param  array<string, mixed>  $post
     */
    private function syncPosts(array $post): void
    {
        $settings = Auto_Blogger_Settings::get();
        $websiteUuid = (string) ($settings['website_uuid'] ?? '');

        if ($websiteUuid === '' && isset($post['website_uuid'])) {
            $websiteUuid = sanitize_text_field((string) $post['website_uuid']);
        }

        if ($websiteUuid === '') {
            add_settings_error('auto_blogger', 'sync_no_website', __('Select or add a website before syncing.', 'auto-blogger-automated-ai-blogging'));

            return;
        }

        if (! Auto_Blogger_Settings::isAuthenticated()) {
            add_settings_error('auto_blogger', 'sync_auth', __('Connect to Auto Blogger before syncing.', 'auto-blogger-automated-ai-blogging'));

            return;
        }

        Auto_Blogger_Settings::save(['website_uuid' => $websiteUuid]);

        $counts = (new Auto_Blogger_Bulk_Sync())->syncWebsite($websiteUuid);

        if ($counts === null) {
            add_settings_error('auto_blogger', 'sync_failed', __('Could not fetch posts from Auto Blogger. Check your connection.', 'auto-blogger-automated-ai-blogging'));

            return;
        }

        add_settings_error(
            'auto_blogger',
            'sync_ok',
            sprintf(
                /* translators: 1: imported count, 2: skipped count, 3: failed count */
                __('Sync complete: %1$d imported, %2$d already in WordPress, %3$d failed.', 'auto-blogger-automated-ai-blogging'),
                (int) $counts['imported'],
                (int) $counts['skipped'],
                (int) $counts['failed'],
            ),
            'updated',
        );
    }

    private function disconnect(): void
    {
        $settings = Auto_Blogger_Settings::get();
        $uuid = (string) ($settings['website_uuid'] ?? '');
        $integrationId = (int) ($settings['integration_id'] ?? 0);

        if ($uuid !== '' && $integrationId > 0) {
            (new Auto_Blogger_Api_Client())->deleteWebhookIntegration($uuid, $integrationId);
        }

        Auto_Blogger_Settings::clearConnection();
    }
}
