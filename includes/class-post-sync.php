<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Post_Sync
{
    public function __construct(
        private readonly Auto_Blogger_Media_Import $mediaImport = new Auto_Blogger_Media_Import(),
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handlePublished(array $payload): bool
    {
        return $this->importPublishedPayload($payload) !== 'failed';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return 'imported'|'skipped'|'failed'
     */
    public function importPublishedPayload(array $payload, bool $purgeCache = true): string
    {
        if (($payload['event'] ?? '') !== 'post.published') {
            return 'failed';
        }

        $post = $payload['post'] ?? null;
        if (! is_array($post)) {
            return 'failed';
        }

        $externalId = isset($post['id']) ? (string) $post['id'] : '';
        if ($externalId === '') {
            return 'failed';
        }

        $existing = Auto_Blogger_Settings::findImportedPostId($externalId);
        if ($existing !== null) {
            Auto_Blogger_Settings::appendRunLog('Post '.$externalId.' already imported (WP #'.$existing.').');

            return 'skipped';
        }

        $mapping = Auto_Blogger_Settings::get()['import_mapping'] ?? [];
        if (! is_array($mapping)) {
            $mapping = Auto_Blogger_Settings::defaults()['import_mapping'];
        }

        $author = (int) ($mapping['author'] ?? 0);
        if ($author <= 0) {
            $author = (int) get_current_user_id();
        }
        if ($author <= 0) {
            $author = 1;
        }

        $category = (int) ($mapping['category'] ?? 0);
        $postarr = [
            'post_title' => sanitize_text_field((string) ($post['title'] ?? '')),
            'post_content' => wp_kses_post((string) ($post['html'] ?? '')),
            'post_status' => sanitize_key((string) ($mapping['post_status'] ?? 'draft')),
            'post_type' => sanitize_key((string) ($mapping['post_type'] ?? 'post')),
            'post_author' => $author,
            'post_name' => sanitize_title((string) ($post['slug'] ?? '')),
        ];

        $publishedAt = (string) ($post['published_at'] ?? '');
        if ($publishedAt !== '') {
            $timestamp = strtotime($publishedAt);
            if ($timestamp !== false) {
                $postarr['post_date'] = gmdate('Y-m-d H:i:s', $timestamp);
                $postarr['post_date_gmt'] = gmdate('Y-m-d H:i:s', $timestamp);
            }
        }

        if ($category > 0) {
            $postarr['post_category'] = [$category];
        }

        $postId = wp_insert_post($postarr, true);
        if (is_wp_error($postId)) {
            Auto_Blogger_Settings::appendRunLog('Import failed: '.$postId->get_error_message());

            return 'failed';
        }

        $postId = (int) $postId;
        update_post_meta($postId, '_auto_blogger_post_id', $externalId);
        Auto_Blogger_Settings::mapImportedPost($externalId, $postId);

        $this->applySeoMeta($postId, $post);

        $images = $post['images'] ?? null;
        if (is_array($images)) {
            $this->mediaImport->importFeaturedImage($postId, $images);
        }

        $audio = $post['audio'] ?? null;
        if (is_array($audio)) {
            $this->mediaImport->importAudioNarration($postId, $audio);
        }

        Auto_Blogger_Settings::appendRunLog('Imported post '.$externalId.' as WP #'.$postId.'.');

        if ($purgeCache) {
            Auto_Blogger_Cache_Purge::maybePurgeAfterImport($postId);
        }

        return 'imported';
    }

    /**
     * @param  array<string, mixed>  $post
     */
    private function applySeoMeta(int $postId, array $post): void
    {
        $metaTitle = sanitize_text_field((string) ($post['meta_title'] ?? ''));
        $metaDescription = sanitize_text_field((string) ($post['meta_description'] ?? ''));

        if ($metaTitle !== '') {
            update_post_meta($postId, '_auto_blogger_meta_title', $metaTitle);
            if (defined('WPSEO_VERSION')) {
                update_post_meta($postId, '_yoast_wpseo_title', $metaTitle);
            }
            if (defined('RANK_MATH_VERSION')) {
                update_post_meta($postId, 'rank_math_title', $metaTitle);
            }
        }

        if ($metaDescription !== '') {
            update_post_meta($postId, '_auto_blogger_meta_description', $metaDescription);
            if (defined('WPSEO_VERSION')) {
                update_post_meta($postId, '_yoast_wpseo_metadesc', $metaDescription);
            }
            if (defined('RANK_MATH_VERSION')) {
                update_post_meta($postId, 'rank_math_description', $metaDescription);
            }
        }
    }
}
