<?php
/**
 * Plugin Name: Cointelegraph News RSS Import
 * Plugin URI: https://github.com/duckyname
 * Description: Import news from Cointelegraph RSS feed into WordPress posts
 * Version: 0.1.2
 * Author: Duckname
 * Author URI: https://github.com/duckyname
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cointelegraph-news-rss
 */


if (!defined('ABSPATH')) {
    exit;
}

define('CT_NEWS_RSS_VERSION', '1.0.0');
define('CT_NEWS_RSS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CT_NEWS_RSS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CT_NEWS_RSS_FEED_URL', 'https://cointelegraph.com/rss');


require_once CT_NEWS_RSS_PLUGIN_DIR . 'includes/admin.php';
require_once CT_NEWS_RSS_PLUGIN_DIR . 'includes/importer.php';


function ct_news_rss_init() {
    add_action('admin_menu', 'ct_news_rss_admin_menu');
    
    add_action('wp_ajax_ct_news_rss_import', 'ct_news_rss_handle_import');
    
    add_action('ct_news_rss_auto_import', 'ct_news_rss_auto_import_cron');
    
    add_filter('cron_schedules', 'ct_news_rss_add_cron_interval');
}
add_action('plugins_loaded', 'ct_news_rss_init');

register_activation_hook(__FILE__, 'ct_news_rss_activate');
function ct_news_rss_activate() {
    $auto_import_enabled = get_option('ct_news_rss_auto_import', 0);
    $auto_import_interval = get_option('ct_news_rss_auto_import_interval', '2hours');
    
    if ($auto_import_enabled) {
        ct_news_rss_schedule_cron(1, $auto_import_interval);
    }
}

register_deactivation_hook(__FILE__, 'ct_news_rss_deactivate');
function ct_news_rss_deactivate() {
    $timestamp = wp_next_scheduled('ct_news_rss_auto_import');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'ct_news_rss_auto_import');
    }
}

