<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Cache_Purge
{
    public static function isAvailable(): bool
    {
        return class_exists(\seraph_accel\API::class);
    }

    public static function isEnabled(): bool
    {
        if (! self::isAvailable()) {
            return false;
        }

        $settings = Auto_Blogger_Settings::get();

        return (bool) ($settings['seraphinite_auto_revalidate'] ?? false);
    }

    public static function maybePurgeAfterImport(int $postId): void
    {
        if (! self::isEnabled()) {
            return;
        }

        $post = get_post($postId);
        if (! $post instanceof WP_Post || $post->post_status !== 'publish') {
            return;
        }

        self::purgeSite();
    }

    public static function maybePurgeAfterBulkImport(): void
    {
        if (! self::isEnabled()) {
            return;
        }

        self::purgeSite();
    }

    public static function purgeSite(): void
    {
        if (! self::isAvailable()) {
            return;
        }

        $api = \seraph_accel\API::class;

        $api::OperateCache($api::CACHE_OP_SRVDEL, null);
        $api::OperateCache($api::CACHE_OP_DEL, null);
        $api::OperateCache($api::CACHE_OP_REVALIDATE, null);

        Auto_Blogger_Settings::appendRunLog('Seraphinite Accelerator cache cleared and revalidation queued.');
    }
}
