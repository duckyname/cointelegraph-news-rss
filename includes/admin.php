<?php
/**
 * Admin functionality for Cointelegraph News RSS Import
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add admin menu page
 */
function ct_news_rss_admin_menu() {
    add_menu_page(
        __('Cointelegraph News', 'cointelegraph-news-rss'),
        __('Cointelegraph News', 'cointelegraph-news-rss'),
        'publish_posts',
        'cointelegraph-news-rss',
        'ct_news_rss_admin_page',
        'dashicons-rss',
        30
    );
}

/**
 * Admin page content
 */
function ct_news_rss_admin_page() {
    $default_count = get_option('ct_news_rss_count', 10);
    $default_author = get_option('ct_news_rss_author', get_current_user_id());
    $default_category = get_option('ct_news_rss_category', '');
    $default_auto_import = get_option('ct_news_rss_auto_import', 0);
    $default_auto_import_interval = get_option('ct_news_rss_auto_import_interval', '2hours');
    
    $current_count = isset($_POST['ct_news_count']) ? intval($_POST['ct_news_count']) : $default_count;
    $current_author = isset($_POST['ct_news_author']) ? intval($_POST['ct_news_author']) : $default_author;
    $current_category = isset($_POST['ct_news_category']) ? intval($_POST['ct_news_category']) : $default_category;
    $current_auto_import = isset($_POST['ct_news_auto_import']) ? 1 : 0;
    $current_auto_import_interval = isset($_POST['ct_news_auto_import_interval']) ? sanitize_text_field($_POST['ct_news_auto_import_interval']) : $default_auto_import_interval;
    
    if (isset($_POST['ct_news_count']) && check_admin_referer('ct_news_rss_settings')) {
        update_option('ct_news_rss_count', $current_count);
        update_option('ct_news_rss_author', $current_author);
        update_option('ct_news_rss_category', $current_category);
        update_option('ct_news_rss_auto_import', $current_auto_import);
        update_option('ct_news_rss_auto_import_interval', $current_auto_import_interval);
        
        ct_news_rss_schedule_cron($current_auto_import, $current_auto_import_interval);
        
        echo '<div class="notice notice-success"><p>' . __('Settings saved!', 'cointelegraph-news-rss') . '</p></div>';
    }
    
    if (!isset($_POST['ct_news_count'])) {
        $current_auto_import = $default_auto_import;
        $current_auto_import_interval = $default_auto_import_interval;
    }
    
    $authors = get_users(array(
        'who' => 'authors',
        'orderby' => 'display_name'
    ));
    
    $categories = get_categories(array(
        'orderby' => 'name',
        'order' => 'ASC',
        'hide_empty' => false
    ));
    
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        
        <form method="post" action="">
            <?php wp_nonce_field('ct_news_rss_settings'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="ct_news_count"><?php _e('Number of News:', 'cointelegraph-news-rss'); ?></label>
                    </th>
                    <td>
                        <input type="number" 
                               id="ct_news_count" 
                               name="ct_news_count" 
                               value="<?php echo esc_attr($current_count); ?>" 
                               min="1" 
                               max="50" 
                               class="small-text" />
                        <p class="description"><?php _e('Number of latest news items to import (default: 10). Duplicates will be skipped.', 'cointelegraph-news-rss'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ct_news_author"><?php _e('Author:', 'cointelegraph-news-rss'); ?></label>
                    </th>
                    <td>
                        <select id="ct_news_author" name="ct_news_author" class="regular-text">
                            <?php foreach ($authors as $author): ?>
                                <option value="<?php echo esc_attr($author->ID); ?>" <?php selected($current_author, $author->ID); ?>>
                                    <?php echo esc_html($author->display_name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php _e('Select the author for imported news posts.', 'cointelegraph-news-rss'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ct_news_category"><?php _e('Category:', 'cointelegraph-news-rss'); ?></label>
                    </th>
                    <td>
                        <select id="ct_news_category" name="ct_news_category" class="regular-text">
                            <option value=""><?php _e('-- No Category --', 'cointelegraph-news-rss'); ?></option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo esc_attr($category->term_id); ?>" <?php selected($current_category, $category->term_id); ?>>
                                    <?php echo esc_html($category->name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php _e('Select the category for imported news posts (optional).', 'cointelegraph-news-rss'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ct_news_auto_import"><?php _e('Auto Import:', 'cointelegraph-news-rss'); ?></label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="ct_news_auto_import" 
                                   name="ct_news_auto_import" 
                                   value="1" 
                                   <?php checked($current_auto_import, 1); ?> />
                            <?php _e('Enable Auto Import', 'cointelegraph-news-rss'); ?>
                        </label>
                        <p class="description"><?php _e('Automatically import news from RSS feed at specified intervals.', 'cointelegraph-news-rss'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ct_news_auto_import_interval"><?php _e('Timeframe:', 'cointelegraph-news-rss'); ?></label>
                    </th>
                    <td>
                        <select id="ct_news_auto_import_interval" name="ct_news_auto_import_interval" class="regular-text">
                            <option value="1hour" <?php selected($current_auto_import_interval, '1hour'); ?>><?php _e('1 Hour', 'cointelegraph-news-rss'); ?></option>
                            <option value="2hours" <?php selected($current_auto_import_interval, '2hours'); ?>><?php _e('2 Hours', 'cointelegraph-news-rss'); ?></option>
                            <option value="4hours" <?php selected($current_auto_import_interval, '4hours'); ?>><?php _e('4 Hours', 'cointelegraph-news-rss'); ?></option>
                            <option value="6hours" <?php selected($current_auto_import_interval, '6hours'); ?>><?php _e('6 Hours', 'cointelegraph-news-rss'); ?></option>
                            <option value="12hours" <?php selected($current_auto_import_interval, '12hours'); ?>><?php _e('12 Hours', 'cointelegraph-news-rss'); ?></option>
                            <option value="24hours" <?php selected($current_auto_import_interval, '24hours'); ?>><?php _e('24 Hours', 'cointelegraph-news-rss'); ?></option>
                        </select>
                        <p class="description"><?php _e('How often to check for new news items.', 'cointelegraph-news-rss'); ?></p>
                    </td>
                </tr>
            </table>
            <p class="description" style="margin-top: 10px;">
                <strong><?php _e('Note:', 'cointelegraph-news-rss'); ?></strong> 
                <?php _e('Tags will be automatically extracted from article titles.', 'cointelegraph-news-rss'); ?>
            </p>
            
            <?php submit_button(__('Save Settings', 'cointelegraph-news-rss')); ?>
        </form>
        
        <hr>
        
        <h2><?php _e('Import News', 'cointelegraph-news-rss'); ?></h2>
        <p><?php _e('Click the button below to import news from Cointelegraph RSS feed.', 'cointelegraph-news-rss'); ?></p>
        
        <button type="button" 
                id="ct-news-import-btn" 
                class="button button-primary button-large">
            <?php _e('Import Now', 'cointelegraph-news-rss'); ?>
        </button>
        
        <div id="ct-news-import-status" style="margin-top: 20px;"></div>
    </div>
    
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        $('#ct-news-import-btn').on('click', function() {
            var $btn = $(this);
            var $status = $('#ct-news-import-status');
            var count = $('#ct_news_count').val();
            
            $btn.prop('disabled', true).text('<?php _e('Importing...', 'cointelegraph-news-rss'); ?>');
            $status.html('<p><span class="spinner is-active" style="float:none;margin:0 5px 0 0;"></span><?php _e('Importing news...', 'cointelegraph-news-rss'); ?></p>');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'ct_news_rss_import',
                    count: count,
                    nonce: '<?php echo wp_create_nonce('ct_news_rss_import'); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        $status.html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>');
                    } else {
                        $status.html('<div class="notice notice-error"><p>' + response.data.message + '</p></div>');
                    }
                    $btn.prop('disabled', false).text('<?php _e('Import Now', 'cointelegraph-news-rss'); ?>');
                },
                error: function() {
                    $status.html('<div class="notice notice-error"><p><?php _e('An error occurred during import.', 'cointelegraph-news-rss'); ?></p></div>');
                    $btn.prop('disabled', false).text('<?php _e('Import Now', 'cointelegraph-news-rss'); ?>');
                }
            });
        });
    });
    </script>
    <?php
}

/**
 * Schedule or unschedule cron based on settings
 */
function ct_news_rss_schedule_cron($enabled, $interval) {
    $hook = 'ct_news_rss_auto_import';
    
    $timestamp = wp_next_scheduled($hook);
    if ($timestamp) {
        wp_unschedule_event($timestamp, $hook);
    }
    
    if ($enabled) {
        if (!wp_next_scheduled($hook)) {
            wp_schedule_event(time(), 'ct_news_rss_custom_interval', $hook);
        }
    }
}


function ct_news_rss_add_cron_interval($schedules) {
    $interval = get_option('ct_news_rss_auto_import_interval', '2hours');
    
    $intervals = array(
        '1hour' => array(
            'interval' => HOUR_IN_SECONDS,
            'display' => __('Every Hour', 'cointelegraph-news-rss')
        ),
        '2hours' => array(
            'interval' => 2 * HOUR_IN_SECONDS,
            'display' => __('Every 2 Hours', 'cointelegraph-news-rss')
        ),
        '4hours' => array(
            'interval' => 4 * HOUR_IN_SECONDS,
            'display' => __('Every 4 Hours', 'cointelegraph-news-rss')
        ),
        '6hours' => array(
            'interval' => 6 * HOUR_IN_SECONDS,
            'display' => __('Every 6 Hours', 'cointelegraph-news-rss')
        ),
        '12hours' => array(
            'interval' => 12 * HOUR_IN_SECONDS,
            'display' => __('Every 12 Hours', 'cointelegraph-news-rss')
        ),
        '24hours' => array(
            'interval' => DAY_IN_SECONDS,
            'display' => __('Every 24 Hours', 'cointelegraph-news-rss')
        )
    );
    
    if (isset($intervals[$interval])) {
        $schedules['ct_news_rss_custom_interval'] = $intervals[$interval];
    } else {
        $schedules['ct_news_rss_custom_interval'] = $intervals['2hours'];
    }
    
    return $schedules;
}

