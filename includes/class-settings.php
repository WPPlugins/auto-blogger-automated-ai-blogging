<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Settings
{
    public const OPTION_KEY = 'auto_blogger_settings';

    public const RUN_LOG_KEY = 'auto_blogger_run_log';

    public const POST_MAP_KEY = 'auto_blogger_post_map';

    public const POST_MAP_READY_KEY = 'auto_blogger_post_map_ready';

    public const ENCRYPTION_KEY_OPTION = 'auto_blogger_encryption_key';

    /**
     * @return array<string, mixed>
     */
    public static function get(bool $fresh = false): array
    {
        if ($fresh) {
            wp_cache_delete(self::OPTION_KEY, 'options');
        }

        $raw = get_option(self::OPTION_KEY, '');
        if (! is_string($raw) || $raw === '') {
            return self::defaults();
        }

        $decoded = self::decodeSettings(self::decrypt($raw, self::encryptionKey()));
        if ($decoded !== null) {
            return array_merge(self::defaults(), $decoded);
        }

        $legacyDecoded = self::decodeSettings(self::decrypt($raw, self::legacyEncryptionKey()));
        if ($legacyDecoded === null) {
            return self::defaults();
        }

        $settings = array_merge(self::defaults(), $legacyDecoded);
        update_option(self::OPTION_KEY, self::encrypt((string) wp_json_encode($settings)), false);

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function save(array $settings): void
    {
        $merged = array_merge(self::get(), $settings);
        update_option(self::OPTION_KEY, self::encrypt((string) wp_json_encode($merged)), false);
    }

    /**
     * Drop the OAuth tokens but keep the website, webhook secret and import settings,
     * so incoming webhooks keep working while the user signs in again.
     */
    public static function clearTokens(): void
    {
        self::save([
            'access_token' => '',
            'refresh_token' => '',
            'expires_at' => 0,
        ]);
    }

    public static function clearConnection(): void
    {
        delete_option(self::OPTION_KEY);
    }

    public static function isAuthenticated(): bool
    {
        $settings = self::get();

        return self::isFilled($settings['access_token'] ?? null);
    }

    public static function hasWebhook(): bool
    {
        $settings = self::get();

        return self::isFilled($settings['website_uuid'] ?? null)
            && self::isFilled($settings['webhook_secret'] ?? null);
    }

    /**
     * @deprecated Use isAuthenticated() or hasWebhook() instead.
     */
    public static function isConnected(): bool
    {
        return self::isAuthenticated();
    }

    public static function appendRunLog(string $message): void
    {
        $line = gmdate('Y-m-d H:i:s').' | '.$message."\n";
        $existing = (string) get_option(self::RUN_LOG_KEY, '');
        $trimmed = substr($existing.$line, -50000);
        update_option(self::RUN_LOG_KEY, $trimmed, false);
    }

    public static function clearRunLog(): void
    {
        delete_option(self::RUN_LOG_KEY);
    }

    public static function mapImportedPost(string $externalId, int $postId): void
    {
        if ($externalId === '' || $postId <= 0) {
            return;
        }

        $map = self::postMap();
        $map[$externalId] = $postId;
        update_option(self::POST_MAP_KEY, $map, false);
    }

    public static function findImportedPostId(string $externalId): ?int
    {
        if ($externalId === '') {
            return null;
        }

        $map = self::postMap();
        if (! isset($map[$externalId])) {
            return null;
        }

        $postId = (int) $map[$externalId];
        if ($postId <= 0 || get_post($postId) === null) {
            unset($map[$externalId]);
            update_option(self::POST_MAP_KEY, $map, false);

            return null;
        }

        return $postId;
    }

    public static function maybeRebuildPostMap(): void
    {
        if (get_option(self::POST_MAP_READY_KEY, false)) {
            return;
        }

        self::rebuildPostMapFromPostMeta();
    }

    public static function rebuildPostMapFromPostMeta(): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time backfill for imports created before the lookup map existed.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
                '_auto_blogger_post_id',
            ),
        );

        $map = [];

        if (is_array($rows)) {
            foreach ($rows as $auto_blogger_row) {
                $externalId = trim((string) ($auto_blogger_row->meta_value ?? ''));
                $postId = (int) ($auto_blogger_row->post_id ?? 0);

                if ($externalId !== '' && $postId > 0) {
                    $map[$externalId] = $postId;
                }
            }
        }

        update_option(self::POST_MAP_KEY, $map, false);
        update_option(self::POST_MAP_READY_KEY, true, false);
    }

    /**
     * @return array<string, int>
     */
    private static function postMap(): array
    {
        $map = get_option(self::POST_MAP_KEY, []);

        return is_array($map) ? $map : [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'api_base_url' => 'https://auto-blogger.ai',
            'access_token' => '',
            'refresh_token' => '',
            'expires_at' => 0,
            'website_uuid' => '',
            'integration_id' => null,
            'webhook_secret' => '',
            'import_mapping' => [
                'post_type' => 'post',
                'category' => 0,
                'author' => 0,
                'post_status' => 'draft',
            ],
            'seraphinite_auto_revalidate' => false,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodeSettings(string $json): ?array
    {
        if ($json === '') {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function encrypt(string $value): string
    {
        if (! function_exists('openssl_encrypt')) {
            return base64_encode($value);
        }

        $iv = random_bytes(16);
        $cipher = openssl_encrypt($value, 'AES-256-CBC', self::encryptionKey(), OPENSSL_RAW_DATA, $iv);

        if ($cipher === false) {
            return base64_encode($value);
        }

        return base64_encode($iv.$cipher);
    }

    private static function decrypt(string $value, string $key): string
    {
        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            return '';
        }

        if (! function_exists('openssl_decrypt') || strlen($decoded) < 17) {
            return $decoded;
        }

        $iv = substr($decoded, 0, 16);
        $cipher = substr($decoded, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        if (is_string($plain)) {
            return $plain;
        }

        return $decoded;
    }

    /**
     * A key owned by the plugin, so rotating the WordPress salts in wp-config.php
     * (which hosts and security plugins do) no longer makes the settings unreadable.
     */
    private static function encryptionKey(): string
    {
        if (defined('AUTO_BLOGGER_ENCRYPTION_KEY') && (string) AUTO_BLOGGER_ENCRYPTION_KEY !== '') {
            return hash('sha256', (string) AUTO_BLOGGER_ENCRYPTION_KEY, true);
        }

        $stored = get_option(self::ENCRYPTION_KEY_OPTION, '');
        if (! is_string($stored) || $stored === '') {
            $stored = bin2hex(random_bytes(32));
            add_option(self::ENCRYPTION_KEY_OPTION, $stored, '', false);
            $stored = (string) get_option(self::ENCRYPTION_KEY_OPTION, $stored);
        }

        return hash('sha256', $stored, true);
    }

    /**
     * The key used up to 1.0.10, kept so existing installs can be migrated.
     */
    private static function legacyEncryptionKey(): string
    {
        $material = defined('AUTH_KEY') ? AUTH_KEY : 'auto-blogger-fallback-key';

        return hash('sha256', $material, true);
    }

    /**
     * @param  mixed  $value
     */
    private static function isFilled(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        return true;
    }
}
