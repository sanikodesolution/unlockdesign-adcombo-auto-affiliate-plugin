<?php
/**
 * Plugin Name: UnlockDesign AdCombo Auto Affiliate
 * Description: Find international AdCombo offers and publish localized affiliate articles with OpenAI and Gemini.
 * Version: 1.4.0
 * Author: UnlockDesign
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

namespace UnlockDesign\AdCombo;

defined('ABSPATH') || exit;

require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/drafts.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/existing-posts.php';
require_once __DIR__ . '/campaign-workflow.php';

const SETTINGS = 'udaca_settings';
const EVENT = 'udaca_generate_draft';
const HISTORY = 'udaca_history';
const DAILY_LIMIT = 3;

function settings(): array {
    return wp_parse_args(get_option(SETTINGS, []), [
        'enabled' => false,
        'start' => '09:00',
        'endpoint' => 'https://api.adcombo.com/offer/info/?per_page=100&page=1',
        'auth' => 'query',
        'parameter' => 'api_key',
        'adcombo_key' => '',
        'openai_key' => '',
        'gemini_key' => '',
        'openai_model' => 'gpt-4.1-mini',
        'gemini_model' => 'gemini-2.5-flash',
        'primary' => 'openai',
        'countries' => '',
        'links' => '',
        'image_overrides' => '',
        'confirmed_offers' => '',
        'gemini_image_model' => 'gemini-nano-banana-2.1',
        'paths' => '',
        'author' => 0,
    ]);
}

function secret(array $config, string $field): string {
    $constant = 'UDACA_' . strtoupper($field);
    return (string) (defined($constant) ? constant($constant) : $config[$field]);
}

add_filter('cron_schedules', static function (array $schedules): array {
    $schedules['udaca_ten_minutes'] = ['interval' => 600, 'display' => 'Every 10 minutes (UnlockDesign)'];
    return $schedules;
});

function sync_schedule(): void {
    $config = settings();
    if (empty($config['enabled'])) {
        if (wp_next_scheduled(EVENT)) {
            wp_clear_scheduled_hook(EVENT);
        }
        return;
    }
    if (!wp_next_scheduled(EVENT)) {
        wp_schedule_event(time() + 15, 'udaca_ten_minutes', EVENT);
    }
}

register_activation_hook(__FILE__, __NAMESPACE__ . '\sync_schedule');
register_deactivation_hook(__FILE__, static function () { wp_clear_scheduled_hook(EVENT); });
add_action('admin_init', __NAMESPACE__ . '\sync_schedule');
add_action(EVENT, static function () {
    $config = settings();
    $now = current_datetime();
    if (empty($config['enabled']) || $now->format('H:i') < $config['start'] || get_transient('udaca_retry_delay')) {
        return;
    }
    $result = generate($config, '', '', 'scheduled');
    if (is_wp_error($result) && !in_array($result->get_error_code(), ['busy', 'daily_limit', 'catalog_pending', 'offer_skipped', 'campaign_pending'], true)) {
        set_transient('udaca_retry_delay', 1, 30 * MINUTE_IN_SECONDS);
    }
});

add_action('admin_menu', __NAMESPACE__ . '\register_screen');
add_action('admin_post_udaca_action', __NAMESPACE__ . '\admin_action');
