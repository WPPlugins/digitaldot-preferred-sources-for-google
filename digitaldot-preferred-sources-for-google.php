<?php
/**
 * Plugin Name: digitalDot Preferred Sources for Google
 * Description: Add a Preferred Sources button or link so readers can choose your site in Google Search.
 * Version: 1.0.3
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: digitalDot
 * Author URI: https://digitaldot.es
 * Text Domain: digitaldot-preferred-sources-for-google
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// Constantes del plugin
define('DDGPS_VERSION', '1.0.3');
define('DDGPS_PLUGIN_FILE', __FILE__);
define('DDGPS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DDGPS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DDGPS_OPTION_NAME', 'ddgps_settings');
define('DDGPS_LOG_OPTION_NAME', 'ddgps_diagnostic_log');
define('DDGPS_STATS_OPTION_NAME', 'ddgps_clicks_stats');

/**
 * Obtener opciones predeterminadas sin cargar traducciones prematuramente
 *
 * @return array
 */
function ddgps_get_default_options() {
    return array(
        'enabled'              => 1,
        'placement'            => 'bottom', // 'bottom', 'top', 'floating', 'manual'
        'post_types'           => array('post'),
        'button_type'          => 'official', // 'official', 'custom'
        'button_text'          => '',       // Resuelto dinámicamente al renderizar si está vacío
        'theme'                => 'light',  // 'light', 'dark'
        'lang'                 => '',       // vacío para auto-detección
        'align'                => 'left',   // 'left', 'center', 'right'
        'show_cta'             => 1,
        'cta_text'             => '',       // Resuelto dinámicamente al renderizar si está vacío
        'floating_position'    => 'bottom-right', // 'bottom-right', 'bottom-left'
        'floating_dismissible' => 1,
        'debug_log_enabled'    => 0,        // Registro de diagnóstico desactivado por defecto
        'google_sdk_enabled'   => 0,
        'local_click_tracking' => 0,
        'ga4_tracking'         => 0,        // Eventos a Google Analytics / dataLayer desactivados por defecto
    );
}

/**
 * Registrar evento en el log de diagnóstico
 *
 * @param string $message Mensaje explicativo
 * @param string $level   Nivel: 'success', 'warning', 'notice'
 */
function ddgps_log($message, $level = 'notice') {
    $options = ddgps_get_options();
    if (empty($options['debug_log_enabled'])) {
        return;
    }

    $logs = get_option(DDGPS_LOG_OPTION_NAME, array());
    if (!is_array($logs)) {
        $logs = array();
    }

    $time = current_time('mysql');
    $entry = array(
        'time'    => $time,
        'level'   => strtoupper($level),
        'message' => $message,
    );

    // Evitar registrar duplicados idénticos en menos de 4 segundos
    $last_entry = end($logs);
    if ($last_entry && $last_entry['message'] === $message && (abs(strtotime($time) - strtotime($last_entry['time'])) < 4)) {
        return;
    }

    $logs[] = $entry;

    // Mantener un búfer circular de máximo 50 registros
    if (count($logs) > 50) {
        $logs = array_slice($logs, -50);
    }

    update_option(DDGPS_LOG_OPTION_NAME, $logs, false);
}

/**
 * Obtener logs de diagnóstico
 *
 * @return array
 */
function ddgps_get_logs() {
    $logs = get_option(DDGPS_LOG_OPTION_NAME, array());
    return is_array($logs) ? $logs : array();
}

/**
 * Vaciar logs de diagnóstico
 *
 * @return bool
 */
function ddgps_clear_logs() {
    return delete_option(DDGPS_LOG_OPTION_NAME);
}

/**
 * Obtener estadísticas de clics
 *
 * @return array
 */
function ddgps_get_stats() {
    $stats = get_option(DDGPS_STATS_OPTION_NAME, array());
    if (!is_array($stats)) {
        $stats = array();
    }
    $stats = wp_parse_args($stats, array('total' => 0, 'posts' => array()));
    $stats['total'] = max(0, (int) $stats['total']);
    $stats['posts'] = is_array($stats['posts']) ? array_filter($stats['posts'], 'is_array') : array();
    return $stats;
}

/**
 * Obtener texto de llamada a la acción por defecto (traducible en tiempo de ejecución)
 *
 * @return string
 */
function ddgps_get_default_cta_text() {
    return __('Enjoy our content? Add us as a preferred source on Google:', 'digitaldot-preferred-sources-for-google');
}

/**
 * Obtener texto por defecto del botón personalizado
 *
 * @return string
 */
function ddgps_get_default_button_text() {
    return __('Follow on Google', 'digitaldot-preferred-sources-for-google');
}

/**
 * Obtener dominio limpio del sitio para el enlace fallback a Google Preferences
 *
 * @return string
 */
function ddgps_get_site_domain() {
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    if (!is_string($host)) {
        return '';
    }
    return strtolower($host);
}

/**
 * Obtener URL de Deeplink oficial a Google Preferences
 *
 * @return string
 */
function ddgps_get_deeplink_url() {
    $domain = ddgps_get_site_domain();
    return 'https://www.google.com/preferences/source?q=' . rawurlencode($domain);
}

/**
 * Obtener opciones configuradas combinadas con los valores por defecto
 *
 * @return array
 */
function ddgps_get_options() {
    $options = get_option(DDGPS_OPTION_NAME, array());
    if (!is_array($options)) {
        $options = array();
    }
    $defaults = ddgps_get_default_options();
    return wp_parse_args(array_intersect_key($options, $defaults), $defaults);
}

/**
 * Hook de activación del plugin
 */
function ddgps_activate_plugin() {
    if (false === get_option(DDGPS_OPTION_NAME)) {
        add_option(DDGPS_OPTION_NAME, ddgps_get_default_options());
    }
    ddgps_remove_obsolete_settings();
}
register_activation_hook(__FILE__, 'ddgps_activate_plugin');

/** Remove the discontinued free-form styling setting without changing other saved data. */
function ddgps_remove_obsolete_settings() {
    $options = get_option(DDGPS_OPTION_NAME);
    if (is_array($options) && array_key_exists('custom_css', $options)) {
        unset($options['custom_css']);
        update_option(DDGPS_OPTION_NAME, $options);
    }
}
// Also cover updates of an already active plugin, including each site's admin in multisite.
add_action('admin_init', 'ddgps_remove_obsolete_settings', 5);

// Cargar dependencias de clases
require_once DDGPS_PLUGIN_DIR . 'includes/class-admin.php';
require_once DDGPS_PLUGIN_DIR . 'includes/class-frontend.php';

/**
 * Inicialización en el hook init (evita avisos de carga de traducción prematura en WP 6.7+)
 */
function ddgps_init() {
    if (is_admin()) {
        new DDGPS_Admin();
    }
    new DDGPS_Frontend();
}
add_action('init', 'ddgps_init');


/** Only load the Google service after explicit site opt-in and visitor consent. */
function ddgps_can_load_google_sdk() {
    $options = ddgps_get_options();
    return !is_admin() && !empty($options['enabled']) && !empty($options['google_sdk_enabled'])
        && (bool) apply_filters('ddgps_load_google_script', false);
}

/** Suggested text for the site's privacy policy. */
function ddgps_privacy_policy() {
    if (function_exists('wp_add_privacy_policy_content')) {
        wp_add_privacy_policy_content(
            'digitalDot Preferred Sources for Google',
            wp_kses_post(wpautop(__('This site may offer a link to Google Preferred Sources. Following it opens Google, which processes requests under its own privacy policy. The optional Google SDK is loaded only when enabled and the site consent integration permits it. Optional local click statistics store aggregate counts by public content, not visitor identifiers. Optional analytics events are sent to the existing analytics integration only when consent permits. Closing the floating notice stores a session-only dismissal flag in your browser. See https://policies.google.com/privacy for information about Google.', 'digitaldot-preferred-sources-for-google')))
        );
    }
}
add_action('admin_init', 'ddgps_privacy_policy');

/** Return a publicly viewable, unprotected content ID, or zero. */
function ddgps_public_post_id($id) {
    $post = $id ? get_post($id) : null;
    return $post && 'publish' === $post->post_status && '' === $post->post_password
        && is_post_type_viewable($post->post_type) ? (int) $post->ID : 0;
}

/** Remove stored content details after deletion or a change to non-public status. */
function ddgps_forget_post_stats($post_id) {
    $stats = ddgps_get_stats();
    if (isset($stats['posts'][$post_id])) {
        unset($stats['posts'][$post_id]);
        update_option(DDGPS_STATS_OPTION_NAME, $stats, false);
    }
}
add_action('deleted_post', 'ddgps_forget_post_stats');

function ddgps_check_post_visibility($new_status, $old_status, $post) {
    if ('publish' === $old_status && ('publish' !== $new_status || !empty($post->post_password))) {
        ddgps_forget_post_stats($post->ID);
    }
}
add_action('transition_post_status', 'ddgps_check_post_visibility', 10, 3);
