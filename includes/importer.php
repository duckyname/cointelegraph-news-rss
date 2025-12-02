<?php
/**
 * RSS Import functionality for Cointelegraph News
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handle AJAX import request
 */
function ct_news_rss_handle_import() {
    // Verify nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ct_news_rss_import')) {
        wp_send_json_error(array('message' => __('Security check failed.', 'cointelegraph-news-rss')));
    }
    
    // Check user capabilities
    if (!current_user_can('publish_posts')) {
        wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'cointelegraph-news-rss')));
    }
    
    // Get number of news to import
    $count = isset($_POST['count']) ? intval($_POST['count']) : 10;
    $count = max(1, min(50, $count)); // Limit between 1 and 50
    
    // Fetch and import RSS feed
    $result = ct_news_rss_import_feed($count);
    
    if ($result['success']) {
        wp_send_json_success(array(
            'message' => sprintf(
                __('Successfully imported %d news items. %d items were skipped (duplicates).', 'cointelegraph-news-rss'),
                $result['imported'],
                $result['skipped']
            )
        ));
    } else {
        wp_send_json_error(array('message' => $result['message']));
    }
}

/**
 * Import RSS feed
 */
function ct_news_rss_import_feed($count = 10) {
    $feed_url = CT_NEWS_RSS_FEED_URL;
    
    // Fetch RSS feed
    $response = wp_remote_get($feed_url, array(
        'timeout' => 30,
        'sslverify' => true
    ));
    
    if (is_wp_error($response)) {
        return array(
            'success' => false,
            'message' => __('Failed to fetch RSS feed: ', 'cointelegraph-news-rss') . $response->get_error_message()
        );
    }
    
    $body = wp_remote_retrieve_body($response);
    if (empty($body)) {
        return array(
            'success' => false,
            'message' => __('RSS feed is empty.', 'cointelegraph-news-rss')
        );
    }
    
    // Parse XML
    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($body);
    
    if ($xml === false) {
        return array(
            'success' => false,
            'message' => __('Failed to parse RSS feed.', 'cointelegraph-news-rss')
        );
    }
    
    // Get items
    $items = $xml->channel->item;
    if (empty($items)) {
        return array(
            'success' => false,
            'message' => __('No items found in RSS feed.', 'cointelegraph-news-rss')
        );
    }
    
    $imported = 0;
    $skipped = 0;
    $processed = 0;
    
    foreach ($items as $item) {
        if ($processed >= $count) {
            break;
        }
        
        $processed++;
        
        // Extract data from RSS item
        $title = trim((string) $item->title);
        $link = trim((string) $item->link);
        $guid = trim((string) $item->guid);
        $description = (string) $item->description;
        $pub_date = trim((string) $item->pubDate);
        
        // Get image URL from media:content or enclosure
        $image_url = '';
        $namespaces = $xml->getNamespaces(true);
        
        if (isset($namespaces['media'])) {
            $media = $item->children($namespaces['media']);
            if (isset($media->content)) {
                $image_url = (string) $media->content->attributes()->url;
            }
        }
        
        if (empty($image_url) && isset($item->enclosure)) {
            $enclosure = $item->enclosure;
            if (isset($enclosure['type']) && strpos($enclosure['type'], 'image') !== false) {
                $image_url = (string) $enclosure['url'];
            }
        }
        
        // Extract image from description if not found
        if (empty($image_url) && !empty($description)) {
            preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', $description, $matches);
            if (!empty($matches[1])) {
                $image_url = $matches[1];
            }
        }
        
        // Clean description HTML - remove image tags and extract text content
        $description = preg_replace('/<img[^>]*>/', '', $description);
        // Remove style attributes and other inline styles
        $description = preg_replace('/style\s*=\s*["\'][^"\']*["\']/', '', $description);
        // Extract text content, preserving basic formatting
        $description = strip_tags($description, '<p><br><a><strong><em><b><i>');
        // Clean up extra whitespace
        $description = preg_replace('/\s+/', ' ', $description);
        $description = trim($description);
        
        // Check if post already exists (by GUID or link)
        $existing_post = ct_news_rss_find_existing_post($guid, $link);
        
        if ($existing_post) {
            $skipped++;
            continue;
        }
        
        // Get saved settings for author and category
        $author_id = get_option('ct_news_rss_author', get_current_user_id());
        $category_id = get_option('ct_news_rss_category', '');
        
        // Extract tags from title
        $tags = ct_news_rss_extract_tags_from_title($title);
        
        // Create post
        $post_data = array(
            'post_title' => $title,
            'post_content' => $description . '<p><a href="' . esc_url($link) . '" target="_blank">Click Here to Read full article</a></p>',
            'post_status' => 'publish',
            'post_type' => 'post',
            'post_author' => $author_id,
            'post_date' => ct_news_rss_parse_date($pub_date)
        );
        
        $post_id = wp_insert_post($post_data);
        
        if (is_wp_error($post_id)) {
            continue;
        }
        
        // Set category if selected
        if (!empty($category_id)) {
            wp_set_post_categories($post_id, array($category_id));
        }
        
        // Set tags extracted from title
        if (!empty($tags)) {
            wp_set_post_tags($post_id, $tags, false); // false = append to existing tags
        }
        
        // Save GUID as post meta for duplicate checking
        update_post_meta($post_id, '_ct_news_rss_guid', $guid);
        update_post_meta($post_id, '_ct_news_rss_link', $link);
        
        // Set featured image
        if (!empty($image_url)) {
            ct_news_rss_set_featured_image($post_id, $image_url, $title);
        }
        
        $imported++;
    }
    
    return array(
        'success' => true,
        'imported' => $imported,
        'skipped' => $skipped
    );
}

/**
 * Find existing post by GUID or link
 */
function ct_news_rss_find_existing_post($guid, $link) {
    global $wpdb;
    
    // Search by GUID
    $post_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ct_news_rss_guid' AND meta_value = %s LIMIT 1",
        $guid
    ));
    
    if ($post_id) {
        return $post_id;
    }
    
    // Search by link
    $post_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ct_news_rss_link' AND meta_value = %s LIMIT 1",
        $link
    ));
    
    return $post_id;
}

/**
 * Parse RSS date to WordPress format
 */
function ct_news_rss_parse_date($date_string) {
    $timestamp = strtotime($date_string);
    if ($timestamp === false) {
        return current_time('mysql');
    }
    return date('Y-m-d H:i:s', $timestamp);
}

/**
 * Download and set featured image
 */
function ct_news_rss_set_featured_image($post_id, $image_url, $title) {
    require_once(ABSPATH . 'wp-admin/includes/image.php');
    require_once(ABSPATH . 'wp-admin/includes/file.php');
    require_once(ABSPATH . 'wp-admin/includes/media.php');
    
    // Download image
    $tmp = download_url($image_url);
    
    if (is_wp_error($tmp)) {
        return false;
    }
    
    // Prepare file array
    $file_array = array(
        'name' => basename($image_url),
        'tmp_name' => $tmp
    );
    
    // Check if file is valid image
    $file_info = wp_check_filetype(basename($image_url));
    if (empty($file_info['type'])) {
        // Try to get extension from URL
        $ext = pathinfo(parse_url($image_url, PHP_URL_PATH), PATHINFO_EXTENSION);
        if ($ext) {
            $file_array['name'] = 'image.' . $ext;
        }
    }
    
    // Upload file
    $attachment_id = media_handle_sideload($file_array, $post_id, $title);
    
    // Clean up temp file
    @unlink($tmp);
    
    if (is_wp_error($attachment_id)) {
        return false;
    }
    
    // Set as featured image
    set_post_thumbnail($post_id, $attachment_id);
    
    return true;
}

/**
 * Extract tags from article title
 */
function ct_news_rss_extract_tags_from_title($title) {
    if (empty($title)) {
        return '';
    }
    
    // Common stop words to filter out
    $stop_words = array(
        'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'from', 'by',
        'is', 'are', 'was', 'were', 'be', 'been', 'have', 'has', 'had', 'do', 'does', 'did',
        'will', 'would', 'should', 'could', 'may', 'might', 'must', 'can',
        'this', 'that', 'these', 'those', 'it', 'its', 'he', 'she', 'they', 'them', 'his', 'her', 'their',
        'as', 'if', 'when', 'where', 'why', 'how', 'what', 'who', 'which',
        'says', 'said', 'sells', 'sold', 'suffers', 'denies', 'bet', 'claims', 'executes',
        'here', 'there', 'here\'s', 'there\'s', 'here\'s', 'what\'s', 'that\'s',
        'author', 'and', 'but', 'from', 'to', 'on', 'at', 'in', 'of', 'for', 'with', 'by'
    );
    
    // Clean title - remove quotes, special characters, etc.
    $title = str_replace(array("'", '"', '’', '“', '”', '—', '–'), ' ', $title);
    $title = preg_replace('/[^\w\s]/u', ' ', $title);
    
    // Split into words
    $words = preg_split('/\s+/', strtolower($title));
    
    // Filter words
    $tags = array();
    foreach ($words as $word) {
        $word = trim($word);
        
        // Skip if empty, too short, or is a stop word
        if (empty($word) || strlen($word) < 3 || in_array($word, $stop_words)) {
            continue;
        }
        
        // Skip numbers
        if (is_numeric($word)) {
            continue;
        }
        
        // Add word as tag (capitalize first letter)
        $tags[] = ucfirst($word);
    }
    
    // Remove duplicates and limit to 7 tags
    $tags = array_unique($tags);
    $tags = array_slice($tags, 0, 7);
    
    // Convert to comma-separated string
    return implode(', ', $tags);
}

/**
 * Auto import function called by wp-cron
 */
function ct_news_rss_auto_import_cron() {
    // Check if auto import is enabled
    $auto_import_enabled = get_option('ct_news_rss_auto_import', 0);
    
    if (!$auto_import_enabled) {
        return;
    }
    
    // Get number of news to import
    $count = get_option('ct_news_rss_count', 10);
    
    // Run import (silently, no AJAX response)
    ct_news_rss_import_feed($count);
}

