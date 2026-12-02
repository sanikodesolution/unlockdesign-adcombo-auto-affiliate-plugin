<?php

namespace UnlockDesign\AdCombo;

defined('ABSPATH') || exit;

function country_language(array $offer, array $countries): string {
    $country = $offer['country'];
    if (isset($countries[$country])) {
        return $countries[$country];
    }
    if ($offer['language'] !== '') {
        return $offer['language'];
    }
    $groups = [
        'Bengali' => 'BD', 'Hindi' => 'IN', 'Urdu' => 'PK', 'Nepali' => 'NP', 'Sinhala' => 'LK',
        'English' => 'AU CA GB GH IE KE NG NZ PH SG UG US ZA ZM ZW', 'Indonesian' => 'ID', 'Malay' => 'MY',
        'Thai' => 'TH', 'Vietnamese' => 'VN', 'Khmer' => 'KH', 'Lao' => 'LA', 'Burmese' => 'MM',
        'Japanese' => 'JP', 'Korean' => 'KR', 'Simplified Chinese' => 'CN', 'Traditional Chinese' => 'HK TW',
        'Spanish' => 'AR BO CL CO CR CU DO EC ES GT HN MX NI PA PE PR PY SV UY VE',
        'Portuguese' => 'AO BR MZ PT', 'French' => 'BE BJ BF CD CG CI CM FR GA GN LU ML NE SN TG',
        'Arabic' => 'AE BH DZ EG IQ JO KW LB LY MA OM PS QA SA SD TN YE',
        'German' => 'AT CH DE', 'Italian' => 'IT', 'Dutch' => 'NL', 'Polish' => 'PL', 'Romanian' => 'RO MD',
        'Czech' => 'CZ', 'Slovak' => 'SK', 'Hungarian' => 'HU', 'Bulgarian' => 'BG', 'Greek' => 'GR CY',
        'Ukrainian' => 'UA', 'Russian' => 'RU BY', 'Georgian' => 'GE', 'Armenian' => 'AM', 'Turkish' => 'TR',
        'Albanian' => 'AL XK', 'Croatian' => 'HR', 'Serbian' => 'RS ME', 'Slovenian' => 'SI', 'Macedonian' => 'MK',
        'Swedish' => 'SE', 'Norwegian' => 'NO', 'Finnish' => 'FI', 'Danish' => 'DK', 'Icelandic' => 'IS',
        'Estonian' => 'EE', 'Latvian' => 'LV', 'Lithuanian' => 'LT', 'Kazakh' => 'KZ', 'Uzbek' => 'UZ',
        'Azerbaijani' => 'AZ', 'Hebrew' => 'IL', 'Persian' => 'IR', 'Swahili' => 'TZ', 'Amharic' => 'ET',
    ];
    foreach ($groups as $language => $codes) {
        if (in_array($country, explode(' ', $codes), true)) {
            return $language;
        }
    }
    return 'English';
}

function rank_offers(array $offers): array {
    usort($offers, static function (array $left, array $right): int {
        foreach (['sales', 'conversion_rate', 'approval_rate'] as $metric) {
            $comparison = $right['performance'][$metric] <=> $left['performance'][$metric];
            if ($comparison !== 0) {
                return $comparison;
            }
        }
        foreach (['description', 'image', 'price'] as $field) {
            $comparison = ($right[$field] !== '') <=> ($left[$field] !== '');
            if ($comparison !== 0) {
                return $comparison;
            }
        }
        return strcmp($left['id'] . ':' . $left['country'], $right['id'] . ':' . $right['country']);
    });
    return $offers;
}

function record(string $level, string $message, int $post_id = 0): void {
    $history = get_option(HISTORY, []);
    array_unshift($history, [
        'time' => time(), 'level' => $level, 'message' => $message, 'post_id' => $post_id,
    ]);
    update_option(HISTORY, array_slice($history, 0, 100), false);
}

function draft_copy(array $config, array $offer, string $language) {
    $reference = wp_json_encode([
        'product' => substr($offer['name'], 0, 300),
        'description' => substr($offer['description'], 0, 2400),
        'market_code' => $offer['country'],
        'language' => $language,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $prompt = 'Write a concise SEO affiliate article for the given language and market. Keep the exact product name. '
        . 'Use these keys: title, seo_title, seo_description, keyword, intro, price_label, cta, disclosure, sections. '
        . 'Use plain text throughout. Sections must be an array of 2 to 4 objects with heading and body. '
        . 'Make cta a localized label to view the offer, price_label a localized price label, and disclosure a clear statement that we may earn a commission. '
        . 'Avoid medical claims and keep buyer advice generic if the offer provides few facts. Data: ' . $reference;
    $primary = $config['primary'];
    $fallback = $primary === 'openai' ? 'gemini' : 'openai';
    foreach ([$primary, $fallback] as $provider) {
        $data = ai_request($provider, $config, $prompt);
        if (!is_wp_error($data)) {
            $copy = [];
            foreach (['title', 'seo_title', 'seo_description', 'keyword', 'intro', 'price_label', 'cta', 'disclosure'] as $field) {
                $copy[$field] = feed_text($data[$field] ?? null);
            }
            $copy['sections'] = [];
            foreach (is_array($data['sections'] ?? null) ? array_slice($data['sections'], 0, 4) : [] as $section) {
                $heading = feed_text($section['heading'] ?? null);
                $body = feed_text($section['body'] ?? null);
                if ($heading !== '' && $body !== '') {
                    $copy['sections'][] = compact('heading', 'body');
                }
            }
            if (!in_array('', $copy, true) && count($copy['sections']) >= 2) {
                $copy['provider'] = $provider;
                return $copy;
            }
            $data = new \WP_Error('ai_fields', 'Generated copy was missing required fields.');
        }
        record('error', ucfirst($provider) . ': ' . $data->get_error_message());
    }
    return new \WP_Error('ai_unavailable', 'Neither AI provider generated usable copy. See the log for details.');
}

function feature_image(int $post_id, string $url, string $name): void {
    if ($url === '') {
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $max_size = 5 * MB_IN_BYTES;
    $temp = wp_tempnam('udaca-image');
    if (!$temp) {
        record('warning', 'Could not allocate temporary storage for the featured image.', $post_id);
        return;
    }
    try {
        $result = wp_safe_remote_get($url, ['timeout' => 12, 'limit_response_size' => $max_size + 1, 'stream' => true, 'filename' => $temp]);
        $type = wp_get_image_mime($temp);
        $suffix = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'][$type] ?? '';
        $size = wp_getimagesize($temp);
        if (is_wp_error($result) || wp_remote_retrieve_response_code($result) !== 200 || !$suffix || !$size
            || $size[0] * $size[1] > 25000000 || filesize($temp) > $max_size) {
            record('warning', 'Featured image could not be downloaded or was outside the supported image formats or size limits.', $post_id);
            return;
        }
        $attachment = media_handle_sideload(['name' => (sanitize_title($name) ?: 'offer') . '.' . $suffix, 'tmp_name' => $temp], $post_id, $name);
        if (is_wp_error($attachment) || !set_post_thumbnail($post_id, $attachment)) {
            record('warning', 'WordPress could not attach the featured image.', $post_id);
            return;
        }
        update_post_meta($attachment, '_wp_attachment_image_alt', $name);
    } finally {
        if (file_exists($temp)) {
            wp_delete_file($temp);
        }
    }
}

function save_draft(array $offer, string $language, array $copy, int $author) {
    $html = '<p><small>' . esc_html($copy['disclosure']) . '</small></p>' . "\n";
    $html .= '<p>' . esc_html($copy['intro']) . '</p>' . "\n";
    foreach ($copy['sections'] as $section) {
        $html .= '<h2>' . esc_html($section['heading']) . '</h2>' . "\n" . '<p>' . esc_html($section['body']) . '</p>' . "\n";
    }
    if ($offer['price'] !== '') {
        $html .= '<p><strong>' . esc_html($copy['price_label']) . '</strong> ' . esc_html(trim($offer['price'] . ' ' . $offer['currency'])) . '</p>' . "\n";
    }
    $html .= '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button">'
        . '<a class="wp-block-button__link wp-element-button" href="' . esc_url($offer['link']) . '" rel="sponsored nofollow noopener" target="_blank">'
        . esc_html($copy['cta']) . '</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
    return wp_insert_post(wp_slash([
        'post_title' => $copy['title'], 'post_excerpt' => $copy['seo_description'], 'post_content' => $html,
        'post_type' => 'post', 'post_status' => 'draft', 'post_author' => $author,
        'meta_input' => [
            '_udaca_offer_key' => hash('sha256', $offer['id'] . '|' . $offer['country']),
            '_udaca_offer_id' => $offer['id'], '_udaca_country' => $offer['country'], '_udaca_language' => $language,
            '_udaca_price' => $offer['price'], '_udaca_currency' => $offer['currency'], '_udaca_tracking_url' => $offer['link'],
            '_udaca_provider' => $copy['provider'],
            'rank_math_title' => $copy['seo_title'], 'rank_math_description' => $copy['seo_description'],
            'rank_math_focus_keyword' => $copy['keyword'],
        ],
    ]), true);
}

function matching_posts(string $key, string $value, int $limit): array {
    return get_posts([
        'post_type' => 'post', 'post_status' => array_values(get_post_stati()),
        'fields' => 'ids', 'posts_per_page' => $limit, 'suppress_filters' => true,
        'meta_key' => $key, 'meta_value' => $value,
    ]);
}

function generate(array $config, string $offer_id, string $country, string $mode) {
    global $wpdb;
    $lock = 'udaca_' . md5(DB_NAME . '|' . $wpdb->posts);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') {
        return new \WP_Error('busy', 'A generation job is running or the database could not acquire its lock.');
    }
    try {
        $result = generate_locked($config, $offer_id, $country, $mode);
        if (is_wp_error($result) && !in_array($result->get_error_code(), ['daily_limit', 'catalog_pending'], true)) {
            record('error', ucfirst($mode) . ': ' . $result->get_error_message());
        }
        return $result;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function generate_locked(array $config, string $offer_id, string $country, string $mode) {
    $day = current_datetime()->format('Y-m-d');
    $scheduled_count = 0;
    if ($mode === 'scheduled') {
        $tally = get_option('udaca_daily_tally', []);
        $scheduled_count = max($tally[$day] ?? 0, count(matching_posts('_udaca_scheduled_day', $day, DAILY_LIMIT)));
        if ($scheduled_count >= DAILY_LIMIT) {
            return new \WP_Error('daily_limit', 'Today’s three scheduled posts have already been generated.');
        }
    }
    $author = $mode === 'manual' ? get_current_user_id() : (int) $config['author'];
    if (!$author || !user_can($author, $mode === 'scheduled' ? 'publish_posts' : 'edit_posts')) {
        return new \WP_Error('author', 'Save a scheduled author who can publish posts.');
    }
    if ($country === 'BD') {
        return new \WP_Error('excluded_country', 'Bangladesh offers are excluded. Choose another country.');
    }
    $offers = offers($config, $mode === 'scheduled');
    if (is_wp_error($offers)) {
        return $offers;
    }
    $countries = parse_countries($config['countries']);
    foreach (rank_offers($offers) as $offer) {
        if (($offer_id !== '' && $offer['id'] !== $offer_id) || ($country !== '' && $offer['country'] !== $country)) {
            continue;
        }
        $language = country_language($offer, $countries);
        if ($offer['link'] === '' || $language === '' || matching_posts('_udaca_offer_key', hash('sha256', $offer['id'] . '|' . $offer['country']), 1)) {
            continue;
        }
        $copy = draft_copy($config, $offer, $language);
        if (is_wp_error($copy)) {
            return $copy;
        }
        $post = save_draft($offer, $language, $copy, $author);
        if (is_wp_error($post) || !$post) {
            return new \WP_Error('save', 'WordPress could not save the draft.');
        }
        feature_image($post, $offer['image'], $offer['name']);
        if ($mode === 'scheduled') {
            update_post_meta($post, '_udaca_scheduled_day', $day);
            $published = wp_update_post(['ID' => $post, 'post_status' => 'publish'], true);
            if (is_wp_error($published) || !$published || get_post_status($post) !== 'publish') {
                delete_post_meta($post, '_udaca_scheduled_day');
                record('error', 'WordPress kept the scheduled post as a draft because it could not publish it.', $post);
                return new \WP_Error('publish', 'WordPress could not publish the scheduled post.');
            }
            update_option('udaca_daily_tally', [$day => $scheduled_count + 1], false);
        }
        $event = $mode === 'scheduled' ? 'Published' : 'Created draft for';
        record('created', sprintf('%s offer %s (%s) using %s.', $event, $offer['id'], $offer['country'], ucfirst($copy['provider'])), $post);
        return $post;
    }
    return new \WP_Error('no_offer', 'No new eligible offer was found. Check the offer ID, country and tracking links. Existing drafts and trashed posts are skipped.');
}
