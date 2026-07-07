<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! isset($auto_blogger_view) || ! is_array($auto_blogger_view)) {
    return;
}
?>
<div class="wrap">
    <h1><?php echo esc_html(__('Auto Blogger', 'auto-blogger-automated-ai-blogging')); ?></h1>

    <?php settings_errors('auto_blogger'); ?>

    <?php if ($auto_blogger_view['connected_notice']) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php echo esc_html(__('Signed in to Auto Blogger. Choose your website and register the webhook below.', 'auto-blogger-automated-ai-blogging')); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($auto_blogger_view['connected_notice'] && ! $auto_blogger_view['authenticated']) : ?>
        <div class="notice notice-warning is-dismissible">
            <p><?php echo esc_html(__('Sign-in completed but this site could not store your session. Try connecting again, or ask your host to confirm WordPress security keys are configured.', 'auto-blogger-automated-ai-blogging')); ?></p>
        </div>
    <?php endif; ?>

    <form method="post">
        <?php wp_nonce_field('auto_blogger_settings'); ?>
        <input type="hidden" name="auto_blogger_action" value="save_settings">

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="api_base_url"><?php echo esc_html(__('Auto Blogger URL', 'auto-blogger-automated-ai-blogging')); ?></label></th>
                <td>
                    <input name="api_base_url" id="api_base_url" type="url" class="regular-text" value="<?php echo esc_attr((string) $auto_blogger_view['settings']['api_base_url']); ?>" required>
                    <p class="description"><?php echo esc_html(__('Leave the default unless Auto Blogger support gave you a different app URL.', 'auto-blogger-automated-ai-blogging')); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php echo esc_html(__('Import as', 'auto-blogger-automated-ai-blogging')); ?></th>
                <td>
                    <select name="import_post_type">
                        <?php foreach ($auto_blogger_view['post_types'] as $auto_blogger_post_type) : ?>
                            <option value="<?php echo esc_attr($auto_blogger_post_type->name); ?>" <?php selected($auto_blogger_view['mapping']['post_type'] ?? 'post', $auto_blogger_post_type->name); ?>>
                                <?php echo esc_html($auto_blogger_post_type->label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="import_post_status">
                        <option value="draft" <?php selected($auto_blogger_view['mapping']['post_status'] ?? 'draft', 'draft'); ?>><?php echo esc_html(__('Draft', 'auto-blogger-automated-ai-blogging')); ?></option>
                        <option value="publish" <?php selected($auto_blogger_view['mapping']['post_status'] ?? 'draft', 'publish'); ?>><?php echo esc_html(__('Published', 'auto-blogger-automated-ai-blogging')); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php echo esc_html(__('Author & category', 'auto-blogger-automated-ai-blogging')); ?></th>
                <td>
                    <select name="import_author">
                        <option value="0"><?php echo esc_html(__('Current user', 'auto-blogger-automated-ai-blogging')); ?></option>
                        <?php foreach ($auto_blogger_view['users'] as $auto_blogger_user) : ?>
                            <option value="<?php echo esc_attr((string) $auto_blogger_user->ID); ?>" <?php selected((int) ($auto_blogger_view['mapping']['author'] ?? 0), (int) $auto_blogger_user->ID); ?>>
                                <?php echo esc_html($auto_blogger_user->display_name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="import_category">
                        <option value="0"><?php echo esc_html(__('No category', 'auto-blogger-automated-ai-blogging')); ?></option>
                        <?php foreach ($auto_blogger_view['categories'] as $auto_blogger_category) : ?>
                            <option value="<?php echo esc_attr((string) $auto_blogger_category->term_id); ?>" <?php selected((int) ($auto_blogger_view['mapping']['category'] ?? 0), (int) $auto_blogger_category->term_id); ?>>
                                <?php echo esc_html($auto_blogger_category->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php echo esc_html(__('Auto Blogger “published” only controls eligibility; WordPress status uses the setting above.', 'auto-blogger-automated-ai-blogging')); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php echo esc_html(__('Caching', 'auto-blogger-automated-ai-blogging')); ?></h2>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php echo esc_html(__('After import', 'auto-blogger-automated-ai-blogging')); ?></th>
                <td>
                    <?php if ($auto_blogger_view['seraphinite_detected']) : ?>
                        <label for="seraphinite_auto_revalidate">
                            <input
                                name="seraphinite_auto_revalidate"
                                id="seraphinite_auto_revalidate"
                                type="checkbox"
                                value="1"
                                <?php checked($auto_blogger_view['seraphinite_auto_revalidate']); ?>
                            >
                            <?php echo esc_html(__('Automatically revalidate cache after import', 'auto-blogger-automated-ai-blogging')); ?>
                        </label>
                        <p class="description">
                            <?php echo esc_html(__('When Seraphinite Accelerator is active, clears and rebuilds the full site cache after each webhook import and once after Sync posts. Imports must be set to Published above.', 'auto-blogger-automated-ai-blogging')); ?>
                        </p>
                    <?php else : ?>
                        <p class="description">
                            <?php echo esc_html(__('Cache revalidation is available when Seraphinite Accelerator is already installed and active on this site.', 'auto-blogger-automated-ai-blogging')); ?>
                        </p>
                    <?php endif; ?>
                </td>
            </tr>
        </table>

        <?php submit_button(__('Save settings', 'auto-blogger-automated-ai-blogging')); ?>
    </form>

    <hr>

    <h2><?php echo esc_html(__('Connection', 'auto-blogger-automated-ai-blogging')); ?></h2>

    <?php if (! $auto_blogger_view['authenticated']) : ?>
        <p class="description">
            <?php
            printf(
                wp_kses(
                    /* translators: 1: terms of use link, 2: privacy policy link */
                    __('Connecting shares your site URL with Auto Blogger and stores OAuth tokens on this site. By connecting you agree to Auto Blogger\'s %1$s and %2$s.', 'auto-blogger-automated-ai-blogging'),
                    [
                        'a' => [
                            'href' => [],
                            'target' => [],
                            'rel' => [],
                        ],
                    ],
                ),
                '<a href="https://auto-blogger.ai/terms" target="_blank" rel="noopener noreferrer">'.esc_html__('terms of use', 'auto-blogger-automated-ai-blogging').'</a>',
                '<a href="https://auto-blogger.ai/privacy" target="_blank" rel="noopener noreferrer">'.esc_html__('privacy policy', 'auto-blogger-automated-ai-blogging').'</a>',
            );
            ?>
        </p>
        <form method="post">
            <?php wp_nonce_field('auto_blogger_settings'); ?>
            <input type="hidden" name="auto_blogger_action" value="connect">
            <?php submit_button(__('Connect to Auto Blogger', 'auto-blogger-automated-ai-blogging'), 'primary', 'submit', false); ?>
        </form>
        <p class="description"><?php echo esc_html(__('You will sign in on Auto Blogger and approve access for this site.', 'auto-blogger-automated-ai-blogging')); ?></p>
    <?php else : ?>
        <p>
            <strong><?php echo esc_html(__('Status:', 'auto-blogger-automated-ai-blogging')); ?></strong>
            <?php echo esc_html(__('Signed in', 'auto-blogger-automated-ai-blogging')); ?>
            <?php if ($auto_blogger_view['webhook_registered']) : ?>
                · <?php echo esc_html(__('Webhook active', 'auto-blogger-automated-ai-blogging')); ?>
            <?php endif; ?>
        </p>

        <?php if (is_array($auto_blogger_view['account']) && is_array($auto_blogger_view['account']['user'] ?? null)) : ?>
            <p class="description">
                <?php
                printf(
                    /* translators: 1: user name, 2: email */
                    esc_html__('Account: %1$s (%2$s)', 'auto-blogger-automated-ai-blogging'),
                    esc_html((string) ($auto_blogger_view['account']['user']['name'] ?? '')),
                    esc_html((string) ($auto_blogger_view['account']['user']['email'] ?? '')),
                );
                ?>
            </p>
        <?php endif; ?>

        <?php if ($auto_blogger_view['api_error'] !== '') : ?>
            <p class="description" style="color:#b32d2e;"><?php echo esc_html($auto_blogger_view['api_error']); ?></p>
        <?php endif; ?>

        <?php if ($auto_blogger_view['webhook_registered'] && $auto_blogger_view['selected_website_label'] !== '') : ?>
            <p class="description">
                <?php
                printf(
                    /* translators: %s: website label */
                    esc_html__('Publishing to: %s', 'auto-blogger-automated-ai-blogging'),
                    esc_html($auto_blogger_view['selected_website_label']),
                );
                ?>
            </p>
        <?php endif; ?>

        <p class="description">
            <?php
            printf(
                /* translators: %s: WordPress site URL */
                esc_html__('This WordPress site: %s', 'auto-blogger-automated-ai-blogging'),
                esc_html($auto_blogger_view['wp_site_url']),
            );
            ?>
        </p>

        <?php if ($auto_blogger_view['matched_website'] !== null) : ?>
            <div class="notice notice-success inline" style="margin: 0 0 1em;">
                <p>
                    <?php
                    printf(
                        /* translators: %s: matched website label */
                        esc_html__('Found in Auto Blogger: %s', 'auto-blogger-automated-ai-blogging'),
                        esc_html(Auto_Blogger_Website_Catalog::label($auto_blogger_view['matched_website'])),
                    );
                    ?>
                </p>
            </div>
        <?php elseif ($auto_blogger_view['websites'] !== []) : ?>
            <p class="description">
                <?php echo esc_html(__('This site URL is not in your Auto Blogger account yet. Add it below or choose another website.', 'auto-blogger-automated-ai-blogging')); ?>
            </p>
            <form method="post" style="margin-bottom: 1em;">
                <?php wp_nonce_field('auto_blogger_settings'); ?>
                <input type="hidden" name="auto_blogger_action" value="create_website">
                <?php
                submit_button(
                    sprintf(
                        /* translators: %s: WordPress site URL */
                        __('Add %s to Auto Blogger', 'auto-blogger-automated-ai-blogging'),
                        $auto_blogger_view['wp_site_url'],
                    ),
                    'secondary',
                    'submit',
                    false,
                );
                ?>
            </form>
        <?php else : ?>
            <p class="description">
                <?php echo esc_html(__('No websites in your account yet. Add this WordPress site to Auto Blogger to continue.', 'auto-blogger-automated-ai-blogging')); ?>
            </p>
            <form method="post" style="margin-bottom: 1em;">
                <?php wp_nonce_field('auto_blogger_settings'); ?>
                <input type="hidden" name="auto_blogger_action" value="create_website">
                <?php
                submit_button(
                    sprintf(
                        /* translators: %s: WordPress site URL */
                        __('Add %s to Auto Blogger', 'auto-blogger-automated-ai-blogging'),
                        $auto_blogger_view['wp_site_url'],
                    ),
                    'primary',
                    'submit',
                    false,
                );
                ?>
            </form>
        <?php endif; ?>

        <?php if ($auto_blogger_view['websites'] !== []) : ?>
            <form method="post" style="margin-bottom: 1.5em;">
                <?php wp_nonce_field('auto_blogger_settings'); ?>
                <input type="hidden" name="auto_blogger_action" value="register_webhook">
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="website_uuid"><?php echo esc_html(__('Auto Blogger website', 'auto-blogger-automated-ai-blogging')); ?></label></th>
                        <td>
                            <?php if ($auto_blogger_view['matched_website'] !== null && count($auto_blogger_view['websites']) === 1) : ?>
                                <input type="hidden" name="website_uuid" value="<?php echo esc_attr((string) ($auto_blogger_view['matched_website']['uuid'] ?? '')); ?>">
                                <p><strong><?php echo esc_html(Auto_Blogger_Website_Catalog::label($auto_blogger_view['matched_website'])); ?></strong></p>
                            <?php else : ?>
                                <select name="website_uuid" id="website_uuid" required>
                                    <option value=""><?php echo esc_html(__('Select a website…', 'auto-blogger-automated-ai-blogging')); ?></option>
                                    <?php foreach ($auto_blogger_view['websites'] as $auto_blogger_website) : ?>
                                        <option value="<?php echo esc_attr((string) ($auto_blogger_website['uuid'] ?? '')); ?>" <?php selected($auto_blogger_view['default_website_uuid'], (string) ($auto_blogger_website['uuid'] ?? '')); ?>>
                                            <?php echo esc_html((string) ($auto_blogger_website['label'] ?? $auto_blogger_website['url'] ?? '')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($auto_blogger_view['matched_website'] !== null) : ?>
                                    <p class="description"><?php echo esc_html(__('You can choose a different website if this install should publish to another property.', 'auto-blogger-automated-ai-blogging')); ?></p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html(__('Webhook URL', 'auto-blogger-automated-ai-blogging')); ?></th>
                        <td>
                            <code><?php echo esc_html($auto_blogger_view['webhook_url']); ?></code>
                            <?php if (str_contains($auto_blogger_view['webhook_url'], 'rest_route=')) : ?>
                                <p class="description"><?php echo esc_html(__('WordPress is using plain permalinks, so the URL includes rest_route. Auto Blogger can use it as shown. For the shorter /wp-json/… style, set Settings → Permalinks to anything other than Plain and save.', 'auto-blogger-automated-ai-blogging')); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
                <?php
                submit_button(
                    $auto_blogger_view['webhook_registered']
                        ? __('Update webhook', 'auto-blogger-automated-ai-blogging')
                        : __('Register webhook', 'auto-blogger-automated-ai-blogging'),
                    'secondary',
                    'submit',
                    false,
                );
                ?>
            </form>
        <?php endif; ?>

        <?php if ($auto_blogger_view['sync_website_uuid'] !== '') : ?>
            <form method="post" style="margin-bottom: 1.5em;">
                <?php wp_nonce_field('auto_blogger_settings'); ?>
                <input type="hidden" name="auto_blogger_action" value="sync_posts">
                <input type="hidden" name="website_uuid" value="<?php echo esc_attr($auto_blogger_view['sync_website_uuid']); ?>">
                <p class="description"><?php echo esc_html(__('Import all published posts from Auto Blogger into WordPress. Posts already imported are skipped.', 'auto-blogger-automated-ai-blogging')); ?></p>
                <?php submit_button(__('Sync posts', 'auto-blogger-automated-ai-blogging'), 'secondary', 'submit', false); ?>
            </form>
        <?php endif; ?>

        <form method="post">
            <?php wp_nonce_field('auto_blogger_settings'); ?>
            <input type="hidden" name="auto_blogger_action" value="disconnect">
            <?php submit_button(__('Disconnect', 'auto-blogger-automated-ai-blogging'), 'delete', 'submit', false); ?>
        </form>
    <?php endif; ?>

    <hr>

    <h2><?php echo esc_html(__('Webhook run log', 'auto-blogger-automated-ai-blogging')); ?></h2>
    <form method="post" style="margin-bottom: 0.5em;">
        <?php wp_nonce_field('auto_blogger_settings'); ?>
        <input type="hidden" name="auto_blogger_action" value="clear_log">
        <?php submit_button(__('Clear log', 'auto-blogger-automated-ai-blogging'), 'secondary', 'submit', false); ?>
    </form>
    <textarea readonly rows="12" class="large-text code"><?php echo esc_textarea($auto_blogger_view['run_log'] !== '' ? $auto_blogger_view['run_log'] : __('No webhook deliveries logged yet.', 'auto-blogger-automated-ai-blogging')); ?></textarea>
</div>
