<?php

namespace UnlockDesign\AdCombo;

defined('ABSPATH') || exit;

const MIN_RANK_MATH_SCORE = 95;
const APPROVAL_SHORTLIST = 'udaca_approval_shortlist';

function offer_access(array $row, array $market, array $mapping, bool $manually_confirmed): string {
    $read = static function (string $field, array $paths) use ($row, $market, $mapping) {
        return feed_value($market, $field, $mapping, $paths) ?? feed_value($row, $field, $mapping, $paths);
    };
    $normalize = static function ($value): string {
        return str_replace(['_', '-'], ' ', strtolower(feed_text($value)));
    };
    $approval = $normalize($read('approval', ['approval_status', 'approval.status', 'affiliate.approval_status', 'access_status'])) ?: $normalize($row['status'] ?? '');
    $type = $normalize($read('offer_type', ['offer_type', 'type', 'access_type']));
    $required = $read('requires_approval', ['requires_approval', 'approval_required', 'approval.required']);
    if (in_array($approval, ['denied', 'declined', 'rejected', 'blocked', 'disabled', 'unavailable'], true)) {
        return 'blocked';
    }
    if (in_array($approval, ['approved', 'accepted', 'granted', 'connected'], true)) {
        return 'eligible';
    }
    if (in_array($approval, ['pending', 'requested', 'in review', 'approval pending'], true)) {
        return 'approval';
    }
    if ($manually_confirmed) {
        return 'eligible';
    }
    if (in_array($required, [true, 1, '1', 'true', 'yes'], true)
        || in_array($approval, ['vip', 'not approved', 'not requested', 'request approval', 'approval required'], true)
        || in_array($type, ['vip', 'private', 'restricted'], true)) {
        return 'approval';
    }
    if (in_array($required, [false, 0, '0', 'false', 'no'], true)
        || in_array($type, ['regular', 'public'], true) || in_array($approval, ['regular', 'public', 'no approval required'], true)) {
        return 'eligible';
    }
    return 'unknown';
}

function confirmed_offer_markets(string $lines): array {
    return array_values(array_unique(preg_split('/[\r\n]+/', strtoupper(trim($lines)), -1, PREG_SPLIT_NO_EMPTY)));
}

function save_approval_shortlist(array $offers): int {
    $candidates = [];
    foreach (rank_offers($offers) as $offer) {
        if (in_array($offer['access'], ['approval', 'unknown'], true)) {
            $candidates[] = array_intersect_key($offer, array_flip(['id', 'name', 'country', 'access', 'performance']));
        }
        if (count($candidates) === 10) {
            break;
        }
    }
    update_option(APPROVAL_SHORTLIST, ['time' => time(), 'offers' => $candidates], false);
    return count($candidates);
}

function campaign_landing(array $offer) {
    $response = wp_safe_remote_get($offer['link'], [
        'timeout' => 12, 'redirection' => 5, 'limit_response_size' => 256 * KB_IN_BYTES,
    ]);
    $status = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    if (is_wp_error($response) || $status < 200 || $status >= 300 || $body === ''
        || preg_match('/wrong params|invalid (?:offer|campaign)|offer (?:not found|unavailable)|campaign (?:not found|disabled)/i', $body)) {
        return new \WP_Error('landing', 'The affiliate link did not open a usable product landing page.');
    }
    $redirected = isset($response['http_response']) && $response['http_response'] instanceof \WP_HTTP_Requests_Response
        ? $response['http_response']->get_response_object()->url : $offer['link'];
    $body = preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1\s*>#is', ' ', $body);
    $text = preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    preg_match('/[\p{L}\p{N}][\p{L}\p{N}\p{M}-]{2,}/u', $offer['name'], $brand);
    if (!$text || empty($brand[0]) || !preg_match('/' . preg_quote($brand[0], '/') . '/iu', $text)) {
        return new \WP_Error('landing_product', 'The landing page did not identify the product from the offer.');
    }

    $tag = new \WP_HTML_Tag_Processor($body);
    $meta_image = '';
    $packshots = [];
    while ($tag->next_tag()) {
        if ($tag->get_tag() === 'META' && $tag->get_attribute('property') === 'og:image') {
            $meta_image = $tag->get_attribute('content');
        } elseif ($tag->get_tag() === 'IMG' && count($packshots) < 4) {
            $src = $tag->get_attribute('data-src') ?: $tag->get_attribute('src');
            $alt = (string) $tag->get_attribute('alt');
            if (is_string($src) && preg_match('/' . preg_quote($brand[0], '/') . '|(?:^|[\/_-])(?:prod(?:uct)?|packshot|pack)(?:[\/_.-]|$)/i', $src . ' ' . $alt)) {
                $packshots[] = $src;
            }
        }
    }

    $images = $offer['images'];
    foreach (array_merge($packshots, [$meta_image]) as $source) {
        if (!is_string($source) || $source === '') {
            continue;
        }
        $url = http_url(\WP_Http::make_absolute_url($source, $redirected));
        if ($url !== '' && !in_array($url, $images, true)) {
            $images[] = $url;
        }
    }
    return ['text' => wp_html_excerpt($text, 3000), 'images' => array_slice($images, 0, 6)];
}

function campaign_reference(array $images) {
    foreach ($images as $url) {
        $image = download_offer_image($url);
        if (!is_wp_error($image)) {
            $mime = wp_get_image_mime($image['temp']);
            if (in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                return $image;
            }
            wp_delete_file($image['temp']);
        }
    }
    return new \WP_Error('reference_image', 'No downloadable original product image was found on the offer or landing page.');
}

function campaign_image(array $config, string $source, int $index) {
    $key = secret($config, 'gemini_key');
    if ($key === '') {
        return new \WP_Error('image_key', 'Save a Gemini API key with image generation access.');
    }
    $image = file_get_contents($source);
    $type = wp_get_image_mime($source);
    if ($image === false || !$type) {
        return new \WP_Error('image_reference', 'The original product image could not be read.');
    }
    $scenes = [
        'A clean studio front packshot on a warm neutral background with the full product in frame.',
        'A product-only editorial tabletop scene in natural side light. Use a distinct setting and framing without lifestyle claims, props suggesting results, or made-up accessories.',
        'A close editorial view of the original package design in a neutral setting. Make the original brand and warnings legible; do not invent a back label.',
    ];
    $prompt = 'Create a new product editorial illustration using this original campaign photo as the source. '
        . 'Preserve the original product, packaging color and shape, logo, warning labels and legible copy. '
        . 'Never add new quantities, ingredients, claims, people, prices, badges, or words. If a detail is unclear, do not invent it. '
        . $scenes[$index];
    $request = [
        'model' => $config['gemini_image_model'],
        'input' => [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'image', 'mime_type' => $type, 'data' => base64_encode($image)],
        ],
        'response_format' => ['type' => 'image', 'aspect_ratio' => '3:2', 'image_size' => '1K'],
    ];
    $response = request_json('Gemini image generation', 'https://generativelanguage.googleapis.com/v1beta/interactions', [
        'method' => 'POST', 'timeout' => 75, 'limit_response_size' => 9 * MB_IN_BYTES,
        'headers' => ['Content-Type' => 'application/json', 'x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'],
        'body' => wp_json_encode($request),
    ]);
    if (is_wp_error($response)) {
        return $response;
    }
    foreach ($response['steps'] ?? [] as $step) {
        if (($step['type'] ?? '') !== 'model_output') {
            continue;
        }
        foreach ($step['content'] ?? [] as $part) {
            if (($part['type'] ?? '') !== 'image' || empty($part['data'])) {
                continue;
            }
            $bytes = base64_decode($part['data'], true);
            if ($bytes === false || strlen($bytes) > 5 * MB_IN_BYTES) {
                continue;
            }
            $size = @getimagesizefromstring($bytes);
            $suffix = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$size['mime'] ?? ''] ?? '';
            if (!$suffix || $size[0] * $size[1] > 2500000 || !wp_image_editor_supports(['mime_type' => $size['mime']])) {
                continue;
            }
            $temp = wp_tempnam('udaca-generated-image');
            if (!$temp || file_put_contents($temp, $bytes) !== strlen($bytes)) {
                if ($temp) {
                    wp_delete_file($temp);
                }
                break;
            }
            return compact('temp', 'suffix');
        }
    }
    return new \WP_Error('image_generation', 'Gemini did not return a supported product image.');
}

function rank_math_fingerprint(int $post_id): string {
    $post = get_post($post_id);
    if (!$post) {
        return '';
    }
    $values = [$post->post_title, $post->post_name, $post->post_content, get_post_thumbnail_id($post_id)];
    foreach (['rank_math_title', 'rank_math_description', 'rank_math_focus_keyword'] as $key) {
        $values[] = get_post_meta($post_id, $key, true);
    }
    return hash('sha256', serialize($values));
}

function capture_rank_math_score($meta_id, $post_id, $key, $value): void {
    if ($key !== 'rank_math_seo_score' || !defined('RANK_MATH_VERSION')
        || !get_post_meta($post_id, '_udaca_waiting_for_rank_math', true)) {
        return;
    }
    if (is_numeric($value) && (int) $value >= MIN_RANK_MATH_SCORE && (int) $value <= 100) {
        update_post_meta($post_id, '_udaca_rank_math_fingerprint', rank_math_fingerprint((int) $post_id));
    } else {
        delete_post_meta($post_id, '_udaca_rank_math_fingerprint');
    }
}
add_action('added_post_meta', __NAMESPACE__ . '\capture_rank_math_score', 10, 4);
add_action('updated_post_meta', __NAMESPACE__ . '\capture_rank_math_score', 10, 4);

// WordPress skips the update action when Rank Math saves the same score on a new revision.
add_filter('update_post_metadata', static function ($check, $post_id, $key, $value) {
    if ($key === 'rank_math_seo_score' && (string) $value === (string) get_post_meta($post_id, $key, true)) {
        capture_rank_math_score(0, $post_id, $key, $value);
    }
    return $check;
}, 10, 4);

function campaign_post_is_complete(\WP_Post $post, string $short_url): bool {
    $tag = new \WP_HTML_Tag_Processor($post->post_content);
    $images = [];
    $buttons = 0;
    while ($tag->next_tag()) {
        if ($tag->get_tag() === 'IMG' && trim((string) $tag->get_attribute('alt')) !== ''
            && preg_match('/(?:^|\s)wp-image-(\d+)(?:\s|$)/', (string) $tag->get_attribute('class'), $match)) {
            $attachment = get_post((int) $match[1]);
            if ($attachment && (int) $attachment->post_parent === $post->ID && wp_attachment_is_image($attachment)
                && get_post_meta($attachment->ID, '_wp_attachment_image_alt', true) !== '') {
                $images[$attachment->ID] = true;
            }
        } elseif ($tag->get_tag() === 'A' && $tag->has_class('wp-block-button__link')) {
            $rel = preg_split('/\s+/', (string) $tag->get_attribute('rel'), -1, PREG_SPLIT_NO_EMPTY);
            if (in_array('sponsored', $rel, true)) {
                if ($tag->get_attribute('href') !== $short_url) {
                    return false;
                }
                $buttons++;
            }
        }
    }
    if (count($images) !== REQUIRED_IMAGES || $buttons < 3 || $buttons > 5) {
        return false;
    }
    $article = preg_replace('#<figure\b[^>]*>.*?</figure>|<small\b[^>]*>.*?</small>|<a\b[^>]*\brel=["\x27][^"\x27]*\bsponsored\b[^"\x27]*["\x27][^>]*>.*?</a>#is', ' ', $post->post_content);
    $article = preg_replace('/<!--.*?-->|<[^>]*>/s', ' ', $article);
    return article_word_count(['intro' => $article, 'sections' => []]) >= MIN_ARTICLE_WORDS;
}

function publish_rank_math_ready(array $offers, $shortener, string $day): void {
    if (!defined('RANK_MATH_VERSION')) {
        return;
    }
    $published = count(matching_posts('_udaca_published_day', $day, DAILY_LIMIT));
    if ($published >= DAILY_LIMIT) {
        return;
    }
    $eligible = [];
    foreach ($offers as $offer) {
        if ($offer['access'] === 'eligible' && $offer['link'] !== '') {
            $eligible[$offer['id'] . ':' . $offer['country']] = $offer['link'];
        }
    }
    $queue = get_posts([
        'post_type' => 'post', 'post_status' => 'draft', 'fields' => 'ids', 'posts_per_page' => 20, 'orderby' => 'ID', 'order' => 'ASC',
        'meta_query' => [
            ['key' => '_udaca_waiting_for_rank_math', 'value' => '1'],
            ['key' => '_udaca_manual_draft', 'compare' => 'NOT EXISTS'],
            ['key' => '_udaca_rank_math_fingerprint', 'compare' => 'EXISTS'],
            ['key' => 'rank_math_seo_score', 'value' => MIN_RANK_MATH_SCORE, 'compare' => '>=', 'type' => 'NUMERIC'],
        ],
    ]);
    foreach ($queue as $id) {
        $post = get_post($id);
        $market = get_post_meta($id, '_udaca_offer_id', true) . ':' . get_post_meta($id, '_udaca_country', true);
        $tracking = get_post_meta($id, '_udaca_tracking_url', true);
        $short_url = get_post_meta($id, '_udaca_short_url', true);
        $fingerprint = (string) get_post_meta($id, '_udaca_rank_math_fingerprint', true);
        if (!user_can($post->post_author, 'publish_posts') || !isset($eligible[$market]) || $eligible[$market] !== $tracking
            || !hash_equals($fingerprint, rank_math_fingerprint((int) $id)) || !has_post_thumbnail($id)
            || (int) get_post_meta($id, 'rank_math_seo_score', true) > 100 || !campaign_post_is_complete($post, $short_url)) {
            continue;
        }
        $entry = existing_hub_entry($shortener, $short_url);
        if (!$entry || $entry->destination_url !== $tracking || is_wp_error(check_tracking_url($tracking))) {
            continue;
        }
        if (!hash_equals($fingerprint, rank_math_fingerprint((int) $id))) {
            continue;
        }
        update_post_meta($id, '_udaca_published_day', $day);
        $saved = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
        if (is_wp_error($saved) || !$saved || get_post_status($id) !== 'publish') {
            delete_post_meta($id, '_udaca_published_day');
            continue;
        }
        delete_post_meta($id, '_udaca_waiting_for_rank_math');
        record('created', 'Published after Rank Math recorded a score of at least 95.', $id);
        if (++$published >= DAILY_LIMIT) {
            break;
        }
    }
}
