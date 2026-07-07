<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Media_Import
{
    /**
     * @param  array<string, mixed>  $images
     */
    public function importFeaturedImage(int $postId, array $images): void
    {
        $url = isset($images['optimizedImage']) ? (string) $images['optimizedImage'] : '';
        if ($url === '') {
            return;
        }

        if (get_post_meta($postId, '_auto_blogger_picture_imported', true) && has_post_thumbnail($postId)) {
            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': featured image already present, skipping.');

            return;
        }

        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';

        $attachmentId = media_sideload_image($url, $postId, null, 'id');
        if (is_wp_error($attachmentId)) {
            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': image import failed — '.$attachmentId->get_error_message());

            return;
        }

        $attachmentId = (int) $attachmentId;
        set_post_thumbnail($postId, $attachmentId);

        $alt = isset($images['alt']) ? sanitize_text_field((string) $images['alt']) : '';
        $title = isset($images['title']) ? sanitize_text_field((string) $images['title']) : '';

        if ($alt !== '') {
            update_post_meta($attachmentId, '_wp_attachment_image_alt', $alt);
        }

        if ($title !== '') {
            wp_update_post([
                'ID' => $attachmentId,
                'post_title' => $title,
            ]);
        }

        update_post_meta($postId, '_auto_blogger_picture_imported', '1');
        Auto_Blogger_Settings::appendRunLog('Post '.$postId.': featured image imported (attachment '.$attachmentId.').');
    }
}
