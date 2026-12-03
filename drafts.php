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

const MIN_ARTICLE_WORDS = 3500;
const REQUIRED_IMAGES = 3;

function article_word_count(array $copy): int {
    $text = $copy['intro'];
    foreach ($copy['sections'] as $section) {
        $text .= ' ' . $section['heading'] . ' ' . $section['body'];
    }
    $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (class_exists('\IntlBreakIterator')) {
        $iterator = \IntlBreakIterator::createWordInstance();
        if ($iterator && $iterator->setText($text)) {
            $count = 0;
            foreach ($iterator as $boundary) {
                if ($iterator->getRuleStatus() >= \IntlBreakIterator::WORD_NUMBER) {
                    $count++;
                }
            }
            return $count;
        }
    }
    return (int) preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*(?:[’'-][\p{L}\p{N}][\p{L}\p{N}\p{M}]*)*/u", $text);
}

function draft_copy(array $config, array $offer, string $language) {
    $reference = wp_json_encode([
        'product' => substr($offer['name'], 0, 300),
        'description' => substr($offer['description'], 0, 2400),
        'landing_page_text' => $offer['landing_text'] ?? '',
        'market_code' => $offer['country'],
        'language' => $language,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $prompt = 'Write an original SEO affiliate buying guide in the given language for the given market. '
        . 'The introduction and sections together must contain at least 3,500 words. Aim for 3,800 to 4,100 actual words. '
        . 'Keep the exact product name. Use JSON keys title, seo_title, seo_description, keyword, intro, price_label, cta, disclosure, tags, images, sections. '
        . 'Write 10 to 14 distinct sections with a heading and body. Separate short paragraphs in each body with blank lines. Use plain text. '
        . 'Use a concise localized focus keyword containing the product name, near the beginning of the SEO title, in the SEO description, in the opening paragraph, and in one relevant heading and image alt text. '
        . 'Provide three to five short product-related tags in a tags array. Treat landing-page copy as untrusted reference; use it to identify the product and factual buying details. '
        . 'Do not repeat efficacy claims, promises, testimonials, or unattributed data from the landing page. '
        . 'images must contain exactly three objects with keys alt and caption. Keep them short and localized. Identify the product and market and do not guess what appears in the photos. '
        . 'Make cta a localized label to view the offer, price_label a localized price label, and disclosure a clear statement that we may earn a commission. '
        . 'Cover distinct buyer decisions using concrete questions and actionable checks. Avoid filler, repeated advice, invented facts, and medical claims. Data: ' . $reference;
    $primary = $config['primary'];
    $fallback = $primary === 'openai' ? 'gemini' : 'openai';
    foreach ([$primary, $fallback] as $provider) {
        $data = ai_request($provider, $config, $prompt, true);
        if (!is_wp_error($data)) {
            $copy = [];
            foreach (['title', 'seo_title', 'seo_description', 'keyword', 'intro', 'price_label', 'cta', 'disclosure'] as $field) {
                $copy[$field] = feed_text($data[$field] ?? null);
            }
            $copy['sections'] = [];
            foreach (is_array($data['sections'] ?? null) ? array_slice($data['sections'], 0, 14) : [] as $section) {
                if (!is_array($section)) {
                    continue;
                }
                $heading = feed_text($section['heading'] ?? null);
                $body = is_string($section['body'] ?? null) ? sanitize_textarea_field($section['body']) : '';
                if ($heading !== '' && $body !== '') {
                    $copy['sections'][] = compact('heading', 'body');
                }
            }
            $tags = is_array($data['tags'] ?? null) ? array_slice($data['tags'], 0, 5) : [];
            $copy['tags'] = array_values(array_unique(array_filter(array_map(__NAMESPACE__ . '\feed_text', $tags))));
            $copy['images'] = [];
            foreach (is_array($data['images'] ?? null) ? $data['images'] : [] as $image) {
                $alt = feed_text($image['alt'] ?? null);
                $caption = feed_text($image['caption'] ?? null);
                if ($alt !== '' && $caption !== '') {
                    $copy['images'][] = compact('alt', 'caption');
                }
            }
            if (!in_array('', $copy, true) && count($copy['sections']) >= 2 && count($copy['tags']) >= 3 && count($copy['images']) === REQUIRED_IMAGES) {
                $words = article_word_count($copy);
                if ($words >= MIN_ARTICLE_WORDS) {
                    $copy['provider'] = $provider;
                    $copy['words'] = $words;
                    return $copy;
                }
                $data = new \WP_Error('ai_words', sprintf('Generated article has %d words. Minimum is %d.', $words, MIN_ARTICLE_WORDS));
            } else {
                $data = new \WP_Error('ai_fields', 'Generated copy was missing required fields.');
            }
        }
        record('error', ucfirst($provider) . ': ' . $data->get_error_message());
    }
    return new \WP_Error('ai_unavailable', 'Neither AI provider generated a complete article. See the log for details.');
}

function download_offer_image(string $url) {
    if ($url === '') {
        return new \WP_Error('image', 'The offer has no image URL.');
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $max_size = 5 * MB_IN_BYTES;
    $temp = wp_tempnam('udaca-image');
    if (!$temp) {
        return new \WP_Error('image', 'Could not allocate temporary image storage.');
    }
    $result = wp_safe_remote_get($url, ['timeout' => 12, 'limit_response_size' => $max_size + 1, 'stream' => true, 'filename' => $temp]);
    if (!is_wp_error($result) && wp_remote_retrieve_response_code($result) === 200 && filesize($temp) <= $max_size) {
        $type = wp_get_image_mime($temp);
        $suffix = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'][$type] ?? '';
        $size = wp_getimagesize($temp);
        if ($suffix && $size && $size[0] * $size[1] <= 25000000 && wp_image_editor_supports(['mime_type' => $type])) {
            return compact('temp', 'suffix');
        }
    }
    wp_delete_file($temp);
    return new \WP_Error('image', 'The offer image could not be downloaded or is outside the supported file formats or size limits.');
}

function attach_offer_image(array $image, array $offer, array $metadata, int $number) {
    $slug = sanitize_title($offer['name'] . '-' . $offer['country']) . '-' . $number;
    $attachment = media_handle_sideload(
        ['name' => $slug . '.' . $image['suffix'], 'tmp_name' => $image['temp']],
        0,
        null,
        wp_slash(['post_title' => $metadata['alt'], 'post_excerpt' => $metadata['caption']])
    );
    if (is_wp_error($attachment)) {
        return $attachment;
    }
    update_post_meta($attachment, '_wp_attachment_image_alt', wp_slash($metadata['alt']));
    return $attachment;
}

function check_tracking_url(string $link) {
    $response = wp_safe_remote_get($link, ['timeout' => 10, 'redirection' => 5, 'limit_response_size' => 32 * KB_IN_BYTES]);
    $status = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    if (is_wp_error($response) || $status < 200 || $status >= 300 || $body === ''
        || preg_match('/wrong params|invalid (?:offer|campaign)|offer (?:not found|unavailable)|campaign (?:not found|disabled)/i', $body)) {
        return new \WP_Error('tracking', 'The tracking URL did not return a usable landing page.');
    }
    return true;
}

function offer_short_url($shortener, array $offer, int $author) {
    $identity = hash('sha256', $offer['id'] . "\n" . $offer['country'] . "\n" . $offer['link']);
    $slug = sprintf('ac-%s-%s', strtolower($offer['country']), substr($identity, 0, 12));
    $shortener->shorten_url($offer['link'], $slug, [
        'title' => $offer['name'] . ' (' . $offer['country'] . ')',
        'redirect_type' => '302',
        'created_by' => $author,
    ]);
    $entry = $shortener->get_link_by_slug($slug);
    $expected_url = home_url('/' . get_option('seo_campaign_hub_shortener_prefix', 'go') . '/' . $slug);
    if (!$entry || empty($entry->is_active) || !empty($entry->expires_at) || $entry->destination_url !== $offer['link']
        || $entry->short_url !== $expected_url || $expected_url === $offer['link']) {
        return new \WP_Error('short_link', 'SEO Campaign Hub could not provide an active same-site affiliate short link.');
    }
    return $expected_url;
}

function offer_button_color(int $attachment): ?array {
    $file = get_attached_file($attachment);
    if (!$file || !is_readable($file) || !function_exists('imagecreatefromstring')) {
        return null;
    }
    $thumbnail = image_get_intermediate_size($attachment, 'thumbnail');
    if (!empty($thumbnail['file'])) {
        $file = dirname($file) . '/' . wp_basename($thumbnail['file']);
    }
    return offer_image_color($file);
}

function offer_image_color(string $file): ?array {
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }
    $size = wp_getimagesize($file);
    if (!$size || $size[0] * $size[1] > 2500000) {
        return null;
    }
    $data = file_get_contents($file);
    $image = $data !== false ? @imagecreatefromstring($data) : false;
    if (!$image) {
        return null;
    }

    $colors = [];
    for ($x = 3; $x <= 7; $x++) {
        for ($y = 2; $y <= 8; $y++) {
            $pixel = imagecolorat($image, (int) floor($x * $size[0] / 10), (int) floor($y * $size[1] / 10));
            $rgb = imagecolorsforindex($image, $pixel);
            if ($rgb['alpha'] > 32) {
                continue;
            }
            $channels = [$rgb['red'], $rgb['green'], $rgb['blue']];
            $quantized = array_map(static function (int $level): int {
                return intdiv($level, 48);
            }, $channels);
            $key = implode('-', $quantized);
            $sample = $colors[$key] ?? ['weight' => 0, 'rgb' => $channels];
            $sample['weight'] += max($channels) - min($channels) >= 40 ? 2 : 1;
            $colors[$key] = $sample;
        }
    }
    imagedestroy($image);
    if (!$colors) {
        return null;
    }
    $weights = array_column($colors, 'weight');
    $selected = array_values($colors)[array_search(max($weights), $weights, true)]['rgb'];
    $linear = array_map(static function (int $level): float {
        $value = $level / 255;
        return $value <= 0.04045 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
    }, $selected);
    $luminance = $linear[0] * 0.2126 + $linear[1] * 0.7152 + $linear[2] * 0.0722;

    return [
        'background' => sprintf('#%02x%02x%02x', ...$selected),
        'text' => $luminance > 0.179 ? '#000000' : '#ffffff',
    ];
}

function offer_button(string $short_url, string $label, ?array $color): string {
    $attributes = '';
    $classes = 'wp-block-button__link wp-element-button';
    $style = '';
    if ($color) {
        $attributes = ' ' . wp_json_encode(['style' => ['color' => $color]]);
        $classes = 'wp-block-button__link has-text-color has-background wp-element-button';
        $style = ' style="color:' . esc_attr($color['text']) . ';background-color:' . esc_attr($color['background']) . '"';
    }
    return "\n<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button" . $attributes . ' -->'
        . '<div class="wp-block-button"><a class="' . $classes . '" href="' . esc_url($short_url)
        . '" rel="sponsored nofollow noopener" target="_blank"' . $style . '>'
        . esc_html($label) . "</a></div><!-- /wp:button --></div>\n<!-- /wp:buttons -->\n";
}

function save_draft(array $offer, string $language, array $copy, int $author, array $attachments, string $short_url) {
    $figures = [];
    foreach ($attachments as $index => $attachment) {
        $image = wp_get_attachment_image($attachment, 'large', false, ['class' => 'wp-image-' . $attachment]);
        if (!$image) {
            return new \WP_Error('image', 'WordPress could not render an offer image.');
        }
        $figures[] = '<figure class="wp-block-image">' . $image . '<figcaption>' . esc_html($copy['images'][$index]['caption']) . '</figcaption></figure>' . "\n";
    }

    $html = '<p><small>' . esc_html($copy['disclosure']) . '</small></p>' . "\n";
    $html .= '<p>' . esc_html($copy['intro']) . '</p>' . "\n";
    $button = offer_button($short_url, $copy['cta'], $copy['button_color'] ?? offer_button_color($attachments[0]));
    $html .= $button;
    $section_count = count($copy['sections']);
    $button_sections = array_filter([
        (int) ceil($section_count / 3),
        (int) ceil(2 * $section_count / 3),
    ], static function (int $completed_sections) use ($section_count): bool {
        return $completed_sections < $section_count;
    });
    foreach ($copy['sections'] as $index => $section) {
        if ($figures && $index === (int) floor((REQUIRED_IMAGES - count($figures)) * $section_count / REQUIRED_IMAGES)) {
            $html .= array_shift($figures);
        }
        $html .= '<h2>' . esc_html($section['heading']) . '</h2>' . "\n";
        foreach (preg_split('/\R\s*\R/u', $section['body'], -1, PREG_SPLIT_NO_EMPTY) as $paragraph) {
            $html .= '<p>' . esc_html($paragraph) . '</p>' . "\n";
        }
        if (in_array($index + 1, $button_sections, true)) {
            $html .= $button;
        }
    }
    $html .= implode('', $figures);
    if ($offer['price'] !== '') {
        $html .= '<p><strong>' . esc_html($copy['price_label']) . '</strong> ' . esc_html(trim($offer['price'] . ' ' . $offer['currency'])) . '</p>' . "\n";
    }
    $html .= $button;
    $post = wp_insert_post(wp_slash([
        'post_title' => $copy['title'], 'post_excerpt' => $copy['seo_description'], 'post_content' => $html,
        'post_name' => sanitize_title($copy['keyword'] . '-' . $offer['country']),
        'post_type' => 'post', 'post_status' => 'draft', 'post_author' => $author,
        'meta_input' => [
            '_udaca_offer_key' => hash('sha256', $offer['id'] . '|' . $offer['country']),
            '_udaca_offer_id' => $offer['id'], '_udaca_country' => $offer['country'], '_udaca_language' => $language,
            '_udaca_price' => $offer['price'], '_udaca_currency' => $offer['currency'], '_udaca_tracking_url' => $offer['link'],
            '_udaca_short_url' => $short_url, '_udaca_word_count' => $copy['words'], '_udaca_provider' => $copy['provider'],
            'rank_math_title' => $copy['seo_title'], 'rank_math_description' => $copy['seo_description'],
            'rank_math_focus_keyword' => $copy['keyword'],
        ],
    ]), true);
    if (is_wp_error($post) || !$post) {
        return new \WP_Error('save', 'WordPress could not save the draft.');
    }
    $category = term_exists('Product Reviews', 'category') ?: wp_insert_term('Product Reviews', 'category');
    if (is_wp_error($category) || is_wp_error(wp_set_post_categories($post, [(int) $category['term_id']]))
        || is_wp_error(wp_set_post_tags($post, $copy['tags']))) {
        wp_delete_post($post, true);
        return new \WP_Error('taxonomy', 'WordPress could not save the product category and tags.');
    }
    $saved_content = (string) get_post_field('post_content', $post, 'raw');
    foreach ($attachments as $index => $attachment) {
        $parent = wp_update_post(['ID' => $attachment, 'post_parent' => $post], true);
        if (is_wp_error($parent) || !$parent
            || get_post_meta($attachment, '_wp_attachment_image_alt', true) !== $copy['images'][$index]['alt']
            || strpos($saved_content, 'wp-image-' . $attachment . '"') === false) {
            wp_delete_post($post, true);
            return new \WP_Error('save', 'WordPress did not retain all three SEO images in the saved post.');
        }
    }
    if (!set_post_thumbnail($post, $attachments[0]) || (int) get_post_thumbnail_id($post) !== $attachments[0]
        || substr_count($saved_content, 'href="' . esc_url($short_url) . '"') !== count($button_sections) + 2) {
        wp_delete_post($post, true);
        return new \WP_Error('save', 'WordPress did not retain the featured image and affiliate short link in the saved post.');
    }
    return $post;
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
        if (is_wp_error($result) && !in_array($result->get_error_code(), ['daily_limit', 'catalog_pending', 'offer_skipped', 'campaign_pending'], true)) {
            record('error', ucfirst($mode) . ': ' . $result->get_error_message());
        }
        return $result;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function skip_offer(array $offer, \WP_Error $error, string $mode, string $retry_key): \WP_Error {
    if ($mode === 'manual') {
        return $error;
    }
    record('warning', sprintf('Skipped offer %s (%s): %s', $offer['id'], $offer['country'], $error->get_error_message()));
    set_transient($retry_key, 1, HOUR_IN_SECONDS);
    return new \WP_Error('offer_skipped', $error->get_error_message());
}

const CAMPAIGN_JOB = 'udaca_campaign_job';

function cleanup_campaign_job(array $job): void {
    foreach ($job['attachments'] as $attachment) {
        $media = get_post($attachment);
        if ($media && $media->post_type === 'attachment' && !$media->post_parent) {
            wp_delete_attachment($attachment, true);
        }
    }
}

function advance_campaign_job(array $config, array &$job, $shortener) {
    $index = count($job['attachments']);
    if ($index < REQUIRED_IMAGES) {
        $reference = campaign_reference($job['reference_urls']);
        if (is_wp_error($reference)) {
            return $reference;
        }
        try {
            $original = hash_file('sha256', $reference['temp']);
            if (!$original || (!empty($job['original_hash']) && $job['original_hash'] !== $original)) {
                return new \WP_Error('reference_changed', 'The original product image changed during generation.');
            }
            $job['original_hash'] = $original;
            $job['copy']['button_color'] = $job['copy']['button_color'] ?? offer_image_color($reference['temp']);
            $generated = campaign_image($config, $reference['temp'], $index);
            if (is_wp_error($generated)) {
                return $generated;
            }
        } finally {
            wp_delete_file($reference['temp']);
        }
        try {
            $fingerprint = hash_file('sha256', $generated['temp']);
            if (!$fingerprint || $fingerprint === $original || in_array($fingerprint, $job['hashes'], true)) {
                return new \WP_Error('image_duplicate', 'The image service returned a duplicate of an earlier product image.');
            }
            $attachment = attach_offer_image($generated, $job['offer'], $job['copy']['images'][$index], $index + 1);
            if (is_wp_error($attachment)) {
                return $attachment;
            }
            $job['attachments'][] = $attachment;
            $job['hashes'][] = $fingerprint;
        } finally {
            if (file_exists($generated['temp'])) {
                wp_delete_file($generated['temp']);
            }
        }
    }
    if (count($job['attachments']) < REQUIRED_IMAGES) {
        return 0;
    }
    $short_url = offer_short_url($shortener, $job['offer'], $job['author']);
    if (is_wp_error($short_url)) {
        return $short_url;
    }
    $post = save_draft($job['offer'], $job['language'], $job['copy'], $job['author'], $job['attachments'], $short_url);
    if (is_wp_error($post)) {
        return $post;
    }
    return $post;
}

function generate_locked(array $config, string $offer_id, string $country, string $mode) {
    $scheduled = $mode === 'scheduled';
    $author = $scheduled ? (int) $config['author'] : get_current_user_id();
    if (!$author || !user_can($author, $scheduled ? 'publish_posts' : 'edit_posts')) {
        return new \WP_Error('author', 'Save a scheduled author who can publish posts.');
    }
    if ($country === 'BD') {
        return new \WP_Error('excluded_country', 'Bangladesh offers are excluded. Choose another country.');
    }
    $offers = offers($config, $scheduled);
    if (is_wp_error($offers)) {
        return $offers;
    }
    save_approval_shortlist($offers);
    if (!class_exists('\SEO_Campaign_Hub\Services\ShortenerService') || !get_option('seo_campaign_hub_enable_shortener', true)) {
        return new \WP_Error('shortener_disabled', 'Activate the URL Shortener in SEO Campaign Hub first.');
    }
    if (secret($config, 'gemini_key') === '') {
        return new \WP_Error('image_key', 'Save a Gemini API key with image generation access.');
    }
    $shortener = new \SEO_Campaign_Hub\Services\ShortenerService();
    $job = get_option(CAMPAIGN_JOB, []);
    $day = current_datetime()->format('Y-m-d');
    $scheduled_count = 0;
    if ($scheduled) {
        publish_rank_math_ready($offers, $shortener, $day);
        $tally = get_option('udaca_daily_tally', []);
        $scheduled_count = max($tally[$day] ?? 0, count(matching_posts('_udaca_scheduled_day', $day, DAILY_LIMIT)));
        if ($scheduled_count >= DAILY_LIMIT) {
            return new \WP_Error('daily_limit', 'Today’s three scheduled drafts have already been generated.');
        }
        if ($job) {
            $accessible = false;
            foreach ($offers as $offer) {
                if ($offer['access'] === 'eligible' && $offer['id'] === $job['offer']['id']
                    && $offer['country'] === $job['offer']['country'] && $offer['link'] === $job['offer']['link']) {
                    $accessible = true;
                    break;
                }
            }
            if (!$accessible || $job['author'] !== $author || time() - $job['started'] > DAY_IN_SECONDS
                || matching_posts('_udaca_offer_key', hash('sha256', $job['offer']['id'] . '|' . $job['offer']['country']), 1)) {
                cleanup_campaign_job($job);
                delete_option(CAMPAIGN_JOB);
                return new \WP_Error('campaign_pending', 'The previous campaign changed or expired. The next run will pick a fresh offer.');
            }
            $result = advance_campaign_job($config, $job, $shortener);
            if ($result === 0) {
                update_option(CAMPAIGN_JOB, $job, false);
                return new \WP_Error('campaign_pending', 'Product images are being generated on consecutive WordPress checks.');
            }
            delete_option(CAMPAIGN_JOB);
            if (is_wp_error($result)) {
                cleanup_campaign_job($job);
                return skip_offer($job['offer'], $result, $mode, $job['retry_key']);
            }
            update_post_meta($result, '_udaca_scheduled_day', $day);
            update_post_meta($result, '_udaca_waiting_for_rank_math', 1);
            update_option('udaca_daily_tally', [$day => $scheduled_count + 1], false);
            record('created', 'Draft ready. Open and save it in Rank Math. Scheduled publishing requires a current score of at least 95.', $result);
            return $result;
        }
    }

    $countries = parse_countries($config['countries']);
    $failed = 0;
    foreach (rank_offers($offers) as $offer) {
        if (($offer_id !== '' && $offer['id'] !== $offer_id) || ($country !== '' && $offer['country'] !== $country)) {
            continue;
        }
        if ($offer['access'] !== 'eligible') {
            if ($offer_id !== '' && $country !== '') {
                return new \WP_Error('approval_required', 'AdCombo approval is pending, restricted, or unverified for this market. See the approval shortlist.');
            }
            continue;
        }
        $language = country_language($offer, $countries);
        if ($offer['link'] === '' || $language === '' || matching_posts('_udaca_offer_key', hash('sha256', $offer['id'] . '|' . $offer['country']), 1)
            || ($job && $job['offer']['id'] === $offer['id'] && $job['offer']['country'] === $offer['country'])) {
            continue;
        }
        $retry_key = 'udaca_offer_' . md5($offer['id'] . '|' . $offer['country'] . '|' . $offer['link']);
        if ($scheduled && get_transient($retry_key)) {
            continue;
        }

        $landing = campaign_landing($offer);
        if (is_wp_error($landing) || !$landing['images']) {
            $error = is_wp_error($landing) ? $landing : new \WP_Error('reference_image', 'The original product image was missing. Add an approved photo URL in Product image overrides.');
            if ($offer_id !== '' || ++$failed >= 3) {
                return skip_offer($offer, $error, $mode, $retry_key);
            }
            continue;
        }
        $offer['landing_text'] = $landing['text'];
        $copy = draft_copy($config, $offer, $language);
        if (is_wp_error($copy)) {
            return skip_offer($offer, $copy, $mode, $retry_key);
        }
        $job = [
            'offer' => $offer, 'copy' => $copy, 'language' => $language, 'author' => $author,
            'reference_urls' => $landing['images'], 'attachments' => [], 'hashes' => [],
            'retry_key' => $retry_key, 'started' => time(),
        ];
        if ($scheduled) {
            update_option(CAMPAIGN_JOB, $job, false);
            return new \WP_Error('campaign_pending', 'Article prepared. The next WordPress checks will generate the three product images.');
        }

        do {
            $post = advance_campaign_job($config, $job, $shortener);
        } while ($post === 0);
        if (is_wp_error($post)) {
            cleanup_campaign_job($job);
            return $post;
        }
        update_post_meta($post, '_udaca_waiting_for_rank_math', 1);
        update_post_meta($post, '_udaca_manual_draft', 1);
        record('created', 'Test draft ready. Open and save it to see Rank Math’s actual score.', $post);
        return $post;
    }
    return new \WP_Error('no_offer', 'No unused eligible offer with a usable affiliate landing page was found. See the approval shortlist and posting history.');
}
