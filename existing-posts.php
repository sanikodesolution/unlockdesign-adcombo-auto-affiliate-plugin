<?php

namespace UnlockDesign\AdCombo;

defined('ABSPATH') || exit;

const EXISTING_CTA_ACTION = 'udaca_update_existing_ctas';

add_filter('bulk_actions-edit-post', static function (array $actions): array {
    $actions[EXISTING_CTA_ACTION] = 'Update AdCombo affiliate buttons';
    return $actions;
});

add_filter('handle_bulk_actions-edit-post', static function (string $redirect_to, string $action, array $ids): string {
    if ($action !== EXISTING_CTA_ACTION || !current_user_can('manage_options')) {
        return $redirect_to;
    }
    $updated = 0;
    $skipped = 0;
    foreach ($ids as $id) {
        if (!current_user_can('edit_post', $id)) {
            $skipped++;
            continue;
        }
        $result = update_existing_buttons((int) $id);
        if (is_wp_error($result)) {
            $skipped++;
            record('warning', $result->get_error_message(), (int) $id);
        } else {
            $updated++;
        }
    }
    return add_query_arg(['udaca_ctas_updated' => $updated, 'udaca_ctas_skipped' => $skipped], $redirect_to);
}, 10, 3);

add_action('admin_notices', static function (): void {
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'edit-post' || !current_user_can('manage_options')
        || !isset($_GET['udaca_ctas_updated'], $_GET['udaca_ctas_skipped'])) {
        return;
    }
    $updated = absint($_GET['udaca_ctas_updated']);
    $skipped = absint($_GET['udaca_ctas_skipped']);
    echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(sprintf(
        'AdCombo affiliate buttons updated on %d posts. Skipped %d posts. See AdCombo Affiliate posting history for skipped posts.',
        $updated, $skipped
    )) . '</p></div>';
});

function existing_hub_entry($shortener, string $url) {
    $slug = wp_basename((string) wp_parse_url($url, PHP_URL_PATH));
    if ($slug === '' || $url !== home_url('/' . get_option('seo_campaign_hub_shortener_prefix', 'go') . '/' . $slug)) {
        return null;
    }
    $entry = $shortener->get_link_by_slug($slug);
    if (!$entry || empty($entry->is_active) || !empty($entry->expires_at) || $entry->short_url !== $url
        || !http_url($entry->destination_url) || $entry->destination_url === $url) {
        return null;
    }
    return $entry;
}

function existing_product_button_color(\WP_Post $post): ?array {
    $featured = (int) get_post_thumbnail_id($post);
    if ($featured) {
        return offer_button_color($featured);
    }

    $tag = new \WP_HTML_Tag_Processor($post->post_content);
    if (!$tag->next_tag('IMG')) {
        return null;
    }
    $class = $tag->get_attribute('class') ?? '';
    if (preg_match('/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $match)) {
        return offer_button_color((int) $match[1]);
    }
    $url = http_url($tag->get_attribute('src'));
    if ($url === '') {
        return null;
    }
    $image = download_offer_image($url);
    if (is_wp_error($image)) {
        return null;
    }
    try {
        return offer_image_color($image['temp']);
    } finally {
        wp_delete_file($image['temp']);
    }
}

function update_existing_buttons(int $id) {
    $post = get_post($id);
    if (!$post || $post->post_type !== 'post' || !in_array($post->post_status, ['draft', 'pending', 'publish', 'private', 'future'], true)) {
        return new \WP_Error('cta_post', 'Skipped: this is not an editable WordPress post.');
    }
    $offer_id = (string) get_post_meta($id, '_udaca_offer_id', true);
    $country = (string) get_post_meta($id, '_udaca_country', true);
    if ($offer_id === '40806' || preg_match('/\btotalok\b/i', $post->post_title)) {
        return new \WP_Error('cta_excluded', 'Skipped: this offer is excluded.');
    }
    if (!class_exists('\SEO_Campaign_Hub\Services\ShortenerService') || !get_option('seo_campaign_hub_enable_shortener', true)) {
        return new \WP_Error('cta_hub', 'Skipped: enable the URL Shortener in SEO Campaign Hub.');
    }

    $shortener = new \SEO_Campaign_Hub\Services\ShortenerService();
    $tracking_url = http_url(get_post_meta($id, '_udaca_tracking_url', true));
    $chunks = [];
    $link = '';
    $label = '';
    $entry = null;
    foreach (parse_blocks($post->post_content) as $block) {
        $html = serialize_block($block);
        if ($block['blockName'] === 'core/buttons') {
            $tag = new \WP_HTML_Tag_Processor($html);
            if ($tag->next_tag('A')) {
                $href = http_url($tag->get_attribute('href'));
                $rel = preg_split('/\s+/', (string) $tag->get_attribute('rel'), -1, PREG_SPLIT_NO_EMPTY);
                $affiliate = in_array('sponsored', $rel, true) && $href !== '';
                $candidate = $affiliate ? existing_hub_entry($shortener, $href) : null;
                if ($affiliate && ($candidate || ($tracking_url !== '' && $href === $tracking_url))) {
                    if ($tag->next_tag('A') || ($link !== '' && $link !== $href)
                        || ($candidate && $tracking_url !== '' && $candidate->destination_url !== $tracking_url)
                        || !preg_match('/<a\b[^>]*>(.*?)<\/a>/is', $html, $match)) {
                        return new \WP_Error('cta_ambiguous', 'Skipped: this post has more than one affiliate CTA destination or a mixed button group.');
                    }
                    $link = $href;
                    $label = feed_text($match[1]);
                    $entry = $candidate;
                    continue;
                }
            }
        }
        if (trim($html) !== '') {
            $parts = $block['blockName'] === null && $offer_id !== '' ? preg_split('/(?=<h2>)/i', $html, -1, PREG_SPLIT_NO_EMPTY) : [$html];
            foreach ($parts as $part) {
                if (trim($part) !== '') {
                    $chunks[] = $part;
                }
            }
        }
    }

    if ($link === '' || $label === '' || count($chunks) < 3) {
        return new \WP_Error('cta_missing', 'Skipped: the post needs an identifiable sponsored product button and at least three content sections.');
    }
    $tracking = $entry ? $entry->destination_url : $tracking_url;
    if (is_wp_error(check_tracking_url($tracking))) {
        return new \WP_Error('cta_tracking', 'Skipped: the affiliate tracking URL did not reach a usable landing page.');
    }
    $color = existing_product_button_color($post);
    if (!$color) {
        return new \WP_Error('cta_image', 'Skipped: WordPress could not sample a color from the product image. Set a product photo as Featured Image and retry.');
    }
    $short_url = $entry ? $entry->short_url : offer_short_url($shortener, [
        'id' => $offer_id, 'country' => $country, 'name' => $post->post_title, 'link' => $tracking,
    ], (int) $post->post_author);
    if (is_wp_error($short_url)) {
        return $short_url;
    }

    $count = count($chunks);
    $positions = array_unique([(int) ceil($count / 5), (int) ceil(2 * $count / 5), (int) ceil(3 * $count / 5), $count]);
    $button = offer_button($short_url, $label, $color);
    $content = '';
    foreach ($chunks as $index => $chunk) {
        $content .= "\n" . trim($chunk) . "\n";
        if (in_array($index + 1, $positions, true)) {
            $content .= $button;
        }
    }

    // Respect an edit saved while the image or tracking URL was being checked.
    if (get_post_field('post_content', $id, 'raw') !== $post->post_content) {
        return new \WP_Error('cta_changed', 'Skipped: the post changed during the update. Reload and try again.');
    }
    $saved = wp_update_post(wp_slash(['ID' => $id, 'post_content' => trim($content)]), true);
    if (is_wp_error($saved) || !$saved) {
        return new \WP_Error('cta_save', 'WordPress could not save the updated affiliate buttons.');
    }
    return true;
}
