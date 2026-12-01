<?php
/**
 * Remove this plugin's settings and aggregate data on uninstall.
 *
 * @package DD_Google_Preferred_Sources
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function ddgps_uninstall_site_data() {
    delete_option('ddgps_settings');
    delete_option('ddgps_diagnostic_log');
    delete_option('ddgps_clicks_stats');
    delete_transient('ddgps_click_rate');
}

if (is_multisite()) {
    $ddgps_offset = 0;
    do {
        $ddgps_sites = get_sites(array('fields' => 'ids', 'number' => 100, 'offset' => $ddgps_offset, 'orderby' => 'blog_id', 'order' => 'ASC'));
        foreach ($ddgps_sites as $ddgps_site_id) {
            switch_to_blog($ddgps_site_id);
            ddgps_uninstall_site_data();
            restore_current_blog();
        }
        $ddgps_offset += count($ddgps_sites);
    } while (100 === count($ddgps_sites));
} else {
    ddgps_uninstall_site_data();
}
