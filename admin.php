<?php

namespace UnlockDesign\AdCombo;

defined('ABSPATH') || exit;

function register_screen(): void {
    add_menu_page('UnlockDesign AdCombo', 'AdCombo Affiliate', 'manage_options', 'udaca', __NAMESPACE__ . '\screen', 'dashicons-megaphone', 58);
}

function parse_countries(string $value): array {
    $countries = [];
    foreach (preg_split('/\R/', $value, -1, PREG_SPLIT_NO_EMPTY) as $line) {
        [$country, $language] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
        $country = strtoupper($country);
        if (preg_match('/^[A-Z]{2}$/D', $country) && $language !== '') {
            $countries[$country] = sanitize_text_field($language);
        }
    }
    return $countries;
}

function offer_image_overrides(string $value): array {
    $images = [];
    foreach (preg_split('/\R/', $value, -1, PREG_SPLIT_NO_EMPTY) as $line) {
        [$id, $url] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
        $url = http_url($url);
        if (!preg_match('/^[A-Za-z0-9_.-]+(?::[A-Z]{2})?$/D', $id) || $url === '') {
            continue;
        }
        $images[$id][] = $url;
    }
    return $images;
}

function clean_settings(array $input, array $config) {
    foreach (['adcombo_key', 'openai_key', 'gemini_key'] as $field) {
        if (defined('UDACA_' . strtoupper($field))) {
            continue;
        }
        $value = trim((string) ($input[$field] ?? ''));
        if ($value !== '' && preg_match('/[\x00-\x20\x7F]/', $value)) {
            return new \WP_Error('settings', 'API keys cannot contain whitespace.');
        }
        if (!empty($input['clear_' . $field])) {
            $config[$field] = '';
        } elseif ($value !== '') {
            $config[$field] = $value;
        }
    }
    foreach (['start', 'auth', 'parameter', 'openai_model', 'gemini_model', 'primary'] as $field) {
        $config[$field] = sanitize_text_field($input[$field] ?? '');
    }
    if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $config['start'])
        || !in_array($config['auth'], ['query', 'bearer', 'header', 'none'], true)
        || !in_array($config['primary'], ['openai', 'gemini'], true)
        || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $config['parameter'])) {
        return new \WP_Error('settings', 'Check the start time, authentication settings and primary AI provider.');
    }
    if ($config['auth'] === 'header' && in_array(strtolower($config['parameter']), ['host', 'content-length', 'transfer-encoding', 'connection'], true)) {
        return new \WP_Error('settings', 'Enter a valid API authentication header name.');
    }
    $config['gemini_image_model'] = sanitize_text_field($input['gemini_image_model'] ?? $config['gemini_image_model']);
    foreach (['openai_model', 'gemini_model', 'gemini_image_model'] as $field) {
        if (!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $config[$field])) {
            return new \WP_Error('settings', 'Enter a valid model ID for each AI provider.');
        }
    }
    $endpoint = trim((string) ($input['endpoint'] ?? ''));
    $config['endpoint'] = http_url($endpoint, true);
    if ($endpoint !== '' && (!$config['endpoint'] || wp_parse_url($config['endpoint'], PHP_URL_FRAGMENT) !== null)) {
        return new \WP_Error('settings', 'Use a valid HTTPS Offers API URL without a URL fragment.');
    }
    $config['countries'] = sanitize_textarea_field($input['countries'] ?? '');
    $country_lines = preg_split('/\R/', $config['countries'], -1, PREG_SPLIT_NO_EMPTY);
    if (count($country_lines) !== count(parse_countries($config['countries']))) {
        return new \WP_Error('settings', 'Enter one country and language per line, such as BD=Bengali. Use each country code once.');
    }
    $links = [];
    foreach (preg_split('/\R/', (string) ($input['links'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $line) {
        [$id, $link] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
        if (trim($line) === '') {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9_.-]+(?::[A-Z]{2})?$/D', $id) || !http_url($link)) {
            return new \WP_Error('settings', 'Enter each approved tracking link as OFFER_ID=https://… or OFFER_ID:CC=https://…');
        }
        $links[$id] = http_url($link);
    }
    $config['links'] = '';
    foreach ($links as $id => $url) {
        $config['links'] .= $id . '=' . $url . "\n";
    }
    $config['image_overrides'] = trim((string) ($input['image_overrides'] ?? ''));
    $image_lines = preg_split('/\R/', $config['image_overrides'], -1, PREG_SPLIT_NO_EMPTY);
    if (count($image_lines) !== array_sum(array_map('count', offer_image_overrides($config['image_overrides'])))) {
        return new \WP_Error('settings', 'Enter each image URL as OFFER_ID=URL or OFFER_ID:CC=URL.');
    }
    $confirmed = confirmed_offer_markets(sanitize_textarea_field($input['confirmed_offers'] ?? ''));
    foreach ($confirmed as $market) {
        if (!preg_match('/^[A-Z0-9_.-]+:[A-Z]{2}$/D', $market)) {
            return new \WP_Error('settings', 'Enter one confirmed OFFER_ID:CC per line, such as 12345:MX.');
        }
    }
    $config['confirmed_offers'] = implode("\n", $confirmed);
    $config['paths'] = trim((string) ($input['paths'] ?? ''));
    if ($config['paths'] !== '') {
        $paths = json_decode($config['paths']);
        if (!is_object($paths)) {
            return new \WP_Error('settings', 'Enter the field map as a JSON object.');
        }
        foreach ($paths as $key => $path) {
            if (!in_array($key, ['list', 'id', 'name', 'country', 'tracking_url', 'image', 'price', 'currency', 'description', 'language', 'status', 'approval', 'offer_type', 'requires_approval', 'sales', 'conversion_rate', 'approval_rate'], true)
                || !is_string($path) || !preg_match('/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/D', $path)) {
                return new \WP_Error('settings', 'The field map contains an unsupported key or invalid dot path.');
            }
        }
    }
    $config['author'] = absint($input['author'] ?? 0);
    $config['enabled'] = !empty($input['enabled']);
    if ($config['enabled'] && (!$config['endpoint'] || !user_can($config['author'], 'publish_posts')
        || ($config['auth'] !== 'none' && !secret($config, 'adcombo_key'))
        || (!secret($config, 'openai_key') && !secret($config, 'gemini_key')))) {
        return new \WP_Error('settings', 'To enable automatic publishing, enter the Offers API URL, the required AdCombo key, at least one AI key and an author who can publish posts.');
    }
    return $config;
}

function test_service(string $service, array $config): array {
    if ($service === 'adcombo') {
        $result = offers($config);
        if (is_wp_error($result)) {
            return ['error', $result->get_error_message(), 0];
        }
        $review = save_approval_shortlist($result);
        $ready = count(array_filter($result, static function (array $offer): bool {
            return $offer['access'] === 'eligible' && $offer['link'] !== '';
        }));
        return [$ready ? 'success' : 'warning', sprintf(
            'Found %d international offer-market entries on this feed page. %d are confirmed with a tracking URL. %d candidates are listed below for approval review.',
            count($result), $ready, $review
        ), 0];
    }
    $result = ai_request($service, $config, 'Return exactly this JSON object: {"connected":true}');
    if (is_wp_error($result)) {
        return ['error', $result->get_error_message(), 0];
    }
    if (($result['connected'] ?? null) !== true) {
        return ['error', ucfirst($service) . ' returned an unexpected test response.', 0];
    }
    return ['success', ucfirst($service) . ' connection and model test passed.', 0];
}

function admin_action(): void {
    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission to manage this plugin.', '', ['response' => 403]);
    }
    check_admin_referer('udaca_action');
    $input = wp_unslash($_POST);
    $action = sanitize_key($input['operation'] ?? '');
    $config = settings();
    $notice = ['error', 'Unknown action.', 0];
    if ($action === 'save') {
        $data = clean_settings($input, $config);
        if (is_wp_error($data)) {
            $notice = ['error', $data->get_error_message(), 0];
        } else {
            update_option(SETTINGS, $data, false);
            delete_transient('udaca_retry_delay');
            sync_schedule();
            $notice = $data['enabled'] && !wp_next_scheduled(EVENT)
                ? ['warning', 'Settings saved. WordPress was unable to register the scheduled event.', 0]
                : ['success', 'Settings saved.', 0];
        }
    } elseif ($action === 'generate') {
        $offer = sanitize_text_field($input['offer_id'] ?? '');
        $country = strtoupper(sanitize_text_field($input['country'] ?? ''));
        $post = generate($config, $offer, $country, 'manual');
        $notice = is_wp_error($post) ? ['error', $post->get_error_message(), 0] : ['success', 'Draft created.', $post];
    } elseif (in_array($action, ['adcombo', 'openai', 'gemini'], true)) {
        $notice = test_service($action, $config);
    }
    set_transient('udaca_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('admin.php?page=udaca'));
    exit;
}

function field(string $key, string $label, array $config, string $description = '', string $type = 'text'): void {
    $secret_field = $type === 'password';
    $defined = $secret_field && defined('UDACA_' . strtoupper($key));
    echo '<tr><th scope="row"><label for="udaca-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
    if ($type === 'textarea') {
        echo '<textarea class="large-text code" rows="3" name="' . esc_attr($key) . '" id="udaca-' . esc_attr($key) . '">' . esc_textarea($config[$key]) . '</textarea>';
    } else {
        printf('<input class="regular-text" type="%s" name="%s" id="udaca-%s" value="%s"%s>', esc_attr($type), esc_attr($key), esc_attr($key), $secret_field ? '' : esc_attr($config[$key]), $secret_field ? ' autocomplete="new-password"' . disabled($defined, true, false) : '');
    }
    if ($description !== '') {
        echo '<p class="description">' . esc_html($description) . '</p>';
    }
    if ($secret_field && secret($config, $key) !== '') {
        echo $defined ? '<p class="description">Configured in wp-config.php.</p>' : '<label><input type="checkbox" name="clear_' . esc_attr($key) . '" value="1"> Clear saved key</label><p class="description">Leave the field blank to keep the saved key.</p>';
    }
    echo '</td></tr>';
}

function select_field(string $key, string $label, string $value, array $options): void {
    echo '<tr><th scope="row"><label for="udaca-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><select name="' . esc_attr($key) . '" id="udaca-' . esc_attr($key) . '">';
    foreach ($options as $option => $text) {
        echo '<option value="' . esc_attr($option) . '"' . selected($value, (string) $option, false) . '>' . esc_html($text) . '</option>';
    }
    echo '</select></td></tr>';
}

function approval_shortlist_screen(): void {
    $snapshot = get_option(APPROVAL_SHORTLIST, []);
    if (empty($snapshot['offers'])) {
        echo '<h2>Offers to review for approval</h2><p>No candidates recorded yet. Run Test AdCombo or wait for the scheduled catalog check.</p>';
        return;
    }
    echo '<h2>Offers to review for approval</h2>';
    echo '<p>Ranked by the available sales, conversion and approval figures. Request access yourself in AdCombo. A dash means the feed supplied no positive figure.</p>';
    echo '<table class="widefat striped"><thead><tr><th>Offer</th><th>Market</th><th>Access</th><th>Sales</th><th>Conversion</th><th>Approval</th></tr></thead><tbody>';
    foreach ($snapshot['offers'] as $offer) {
        $url = add_query_arg('id', $offer['id'], 'https://my.adcombo.com/offers/offer-details');
        $status = $offer['access'] === 'approval' ? 'Request approval in AdCombo' : 'Verify access in AdCombo';
        printf('<tr><td><a href="%s" target="_blank" rel="noopener">%s (#%s)</a></td><td>%s</td><td>%s</td>',
            esc_url($url), esc_html($offer['name']), esc_html($offer['id']), esc_html($offer['country']), esc_html($status));
        foreach (['sales', 'conversion_rate', 'approval_rate'] as $key) {
            $metric = $offer['performance'][$key] ?? 0;
            echo '<td>' . esc_html($metric > 0 ? (string) $metric : '—') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
}

function screen(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    $config = settings();
    $target = admin_url('admin-post.php');
    $notice_key = 'udaca_notice_' . get_current_user_id();
    $notice = get_transient($notice_key);
    $next = wp_next_scheduled(EVENT);
    echo '<div class="wrap"><h1>UnlockDesign AdCombo Auto Affiliate</h1>';
    if ($notice) {
        delete_transient($notice_key);
        echo '<div class="notice notice-' . esc_attr($notice[0]) . ' is-dismissible"><p>' . esc_html($notice[1]);
        $edit = $notice[2] ? get_edit_post_link($notice[2], 'raw') : '';
        if ($edit) {
            echo ' <a href="' . esc_url($edit) . '">Edit draft</a>';
        }
        echo '</p></div>';
    }
    echo '<h2>Settings</h2><form method="post" action="' . esc_url($target) . '">';
    wp_nonce_field('udaca_action');
    echo '<input type="hidden" name="action" value="udaca_action"><input type="hidden" name="operation" value="save"><table class="form-table" role="presentation">';
    field('endpoint', 'AdCombo Offers API URL', $config, 'Enter the HTTPS JSON offer feed from your AdCombo publisher account.', 'url');
    select_field('auth', 'AdCombo authentication', $config['auth'], ['query' => 'Query parameter', 'bearer' => 'Bearer token', 'header' => 'Named HTTP header', 'none' => 'No authentication']);
    field('parameter', 'API parameter or header name', $config, 'Used for query parameter and named HTTP header authentication.');
    field('adcombo_key', 'AdCombo API key', $config, '', 'password');
    field('openai_key', 'OpenAI API key', $config, '', 'password');
    field('gemini_key', 'Gemini API key', $config, '', 'password');
    select_field('primary', 'Primary AI provider', $config['primary'], ['openai' => 'OpenAI', 'gemini' => 'Gemini']);
    field('openai_model', 'OpenAI model', $config);
    field('gemini_model', 'Gemini model', $config);
    field('gemini_image_model', 'Gemini image model', $config, 'Image generation uses your Gemini key and may incur usage charges.');
    field('confirmed_offers', 'AdCombo access confirmed by you', $config, 'Add one verified OFFER_ID:CC per line only after confirming access in AdCombo. Use this when the feed omits access status.', 'textarea');
    field('countries', 'Country language overrides', $config, 'Optional. One override per line, such as MX=Spanish. All eligible countries remain available except Bangladesh.', 'textarea');
    field('links', 'Tracking link overrides', $config, 'One per line. Use OFFER_ID=URL or OFFER_ID:CC=URL for a country-specific campaign link.', 'textarea');
    field('image_overrides', 'Product image overrides', $config, 'Optional. Enter one approved image URL per line using OFFER_ID=URL or OFFER_ID:CC=URL. Repeat the offer ID for each image.', 'textarea');
    field('paths', 'Offer JSON field map', $config, 'Optional. Example {"list":"data.results","name":"product.title","country":"geo.code"}. See readme.txt for supported keys.', 'textarea');
    field('start', 'Start checking for offers after', $config, 'Site time zone: ' . wp_timezone_string() . '. The catalog is scanned in batches. Up to three scheduled drafts are prepared per day. Rank Math must record a current score of at least 95 before automatic publishing.', 'time');
    echo '<tr><th scope="row"><label for="udaca-author">Scheduled post author</label></th><td>';
    wp_dropdown_users(['name' => 'author', 'id' => 'udaca-author', 'capability' => 'publish_posts', 'selected' => $config['author'] ?: get_current_user_id()]);
    echo '</td></tr><tr><th scope="row">Daily automation</th><td><label><input type="checkbox" name="enabled" value="1"' . checked($config['enabled'], true, false) . '> Prepare up to three international drafts per day and publish qualified drafts after Rank Math records 95+</label>';
    if ($next) {
        echo '<p class="description">Next WordPress check: ' . esc_html(wp_date('Y-m-d H:i', $next)) . '</p>';
    }
    echo '</td></tr></table>';
    submit_button('Save settings');
    echo '</form><h2>Test API connections</h2><form method="post" action="' . esc_url($target) . '">';
    wp_nonce_field('udaca_action');
    echo '<input type="hidden" name="action" value="udaca_action">';
    foreach (['adcombo' => 'AdCombo', 'openai' => 'OpenAI', 'gemini' => 'Gemini'] as $service => $label) {
        echo '<button class="button" name="operation" value="' . esc_attr($service) . '">Test ' . esc_html($label) . '</button> ';
    }
    echo '</form><h2>Generate test post</h2><form method="post" action="' . esc_url($target) . '">';
    wp_nonce_field('udaca_action');
    echo '<input type="hidden" name="action" value="udaca_action"><input type="hidden" name="operation" value="generate">'
        . '<p><label>Offer ID <input type="text" name="offer_id"></label> <label>Country code <input type="text" name="country" size="4" maxlength="2"></label></p>'
        . '<p class="description">Leave both fields blank to use the next eligible offer.</p>';
    submit_button('Generate draft', 'secondary');
    echo '</form>';
    approval_shortlist_screen();
    echo '<h2>Error log and posting history</h2><table class="widefat striped"><thead><tr><th>Time</th><th>Type</th><th>Details</th><th>Post</th></tr></thead><tbody>';
    foreach (get_option(HISTORY, []) as $entry) {
        $edit = $entry['post_id'] ? get_edit_post_link($entry['post_id'], 'raw') : '';
        echo '<tr><td>' . esc_html(wp_date('Y-m-d H:i:s', $entry['time'])) . '</td><td>' . esc_html(ucfirst($entry['level'])) . '</td><td>' . esc_html($entry['message']) . '</td><td>';
        if ($edit) {
            echo '<a href="' . esc_url($edit) . '">#' . esc_html($entry['post_id']) . '</a>';
        }
        echo '</td></tr>';
    }
    if (!get_option(HISTORY, [])) {
        echo '<tr><td colspan="4">No generation activity yet.</td></tr>';
    }
    echo '</tbody></table></div>';
}
