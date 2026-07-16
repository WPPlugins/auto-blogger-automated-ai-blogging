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

    /**
     * @param  array<string, mixed>  $audio
     */
    public function importAudioNarration(int $postId, array $audio): void
    {
        $url = isset($audio['url']) ? (string) $audio['url'] : '';
        if ($url === '') {
            return;
        }

        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return;
        }

        if (str_contains((string) $post->post_content, 'auto-blogger-audio-narration')) {
            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': audio narration already present, skipping embed.');

            return;
        }

        $existingAttachmentId = (int) get_post_meta($postId, '_auto_blogger_audio_attachment_id', true);
        if ($existingAttachmentId > 0 && get_post($existingAttachmentId) instanceof WP_Post) {
            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': audio narration already imported, skipping.');

            return;
        }

        $mimeType = isset($audio['mimeType']) ? sanitize_text_field((string) $audio['mimeType']) : 'audio/mpeg';
        $voice = isset($audio['voice']) ? sanitize_text_field((string) $audio['voice']) : '';

        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';

        $tmp = download_url($url);
        if (is_wp_error($tmp)) {
            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': audio download failed — '.$tmp->get_error_message());

            return;
        }

        $extension = $this->audioExtensionForMimeType($mimeType);
        $slug = sanitize_file_name((string) $post->post_name);
        $filename = ($slug !== '' ? $slug : 'post-'.$postId).'-narration.'.$extension;

        $file = [
            'name' => $filename,
            'tmp_name' => $tmp,
        ];

        $attachmentId = media_handle_sideload(
            $file,
            $postId,
            __('Article narration', 'auto-blogger-automated-ai-blogging'),
        );

        if (is_wp_error($attachmentId)) {
            if (is_file($tmp)) {
                @unlink($tmp);
            }

            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': audio import failed — '.$attachmentId->get_error_message());

            return;
        }

        $attachmentId = (int) $attachmentId;
        $playerUrl = (string) wp_get_attachment_url($attachmentId);
        if ($playerUrl === '') {
            Auto_Blogger_Settings::appendRunLog('Post '.$postId.': audio attachment URL missing after import.');

            return;
        }

        update_post_meta($postId, '_auto_blogger_audio_attachment_id', $attachmentId);
        update_post_meta($postId, '_auto_blogger_audio_url', esc_url_raw($playerUrl));
        update_post_meta($postId, '_auto_blogger_audio_mime_type', $mimeType);

        if ($voice !== '') {
            update_post_meta($postId, '_auto_blogger_audio_voice', $voice);
        }

        wp_update_post([
            'ID' => $postId,
            'post_content' => $this->buildAudioNarrationBlock($playerUrl)."\n\n".ltrim((string) $post->post_content),
        ]);

        Auto_Blogger_Settings::appendRunLog('Post '.$postId.': audio narration downloaded and embedded (attachment '.$attachmentId.').');
    }

    private function buildAudioNarrationBlock(string $audioUrl): string
    {
        return sprintf(
            '<section class="auto-blogger-audio-narration"><h3 class="auto-blogger-audio-narration__heading">%s</h3><audio controls preload="none" src="%s"></audio></section>',
            esc_html__('Listen to this article', 'auto-blogger-automated-ai-blogging'),
            esc_url($audioUrl),
        );
    }

    private function audioExtensionForMimeType(string $mimeType): string
    {
        return match ($mimeType) {
            'audio/wav', 'audio/x-wav' => 'wav',
            'audio/ogg' => 'ogg',
            'audio/mpeg', 'audio/mp3' => 'mp3',
            default => 'mp3',
        };
    }
}
