<?php
/**
 * Lógica de front-end para digitalDot Google Preferred Sources
 *
 * @package DD_Google_Preferred_Sources
 */

if (!defined('ABSPATH')) {
    exit;
}

class DDGPS_Frontend {

    /**
     * Opciones del plugin
     *
     * @var array
     */
    private $options;

    /**
     * Indicador si se está utilizando botón personalizado en la página
     *
     * @var bool
     */
    private $has_custom_button = false;
    private $assets_enqueued = false;

    /**
     * Constructor
     */
    public function __construct() {
        $this->options = ddgps_get_options();
        $this->has_custom_button = ('custom' === $this->options['button_type']);

        // El shortcode se registra siempre para evitar texto literal [ddgps_preferred_source] si el plugin está desactivado
        add_shortcode('ddgps_preferred_source', array($this, 'render_shortcode'));

        // Si el plugin está desactivado, no registrar el resto de hooks
        if (empty($this->options['enabled'])) {
            return;
        }

        add_action('wp_enqueue_scripts', array($this, 'register_and_enqueue_assets'));
        add_filter('the_content', array($this, 'filter_content'), 99);
        add_action('wp_footer', array($this, 'render_floating_widget'));
        add_action('wp_footer', array($this, 'check_and_log_non_singular_requests'), 99);
        add_filter('script_loader_tag', array($this, 'filter_script_loader_tag'), 10, 2);
        if (!empty($this->options['local_click_tracking'])) {
            add_action('wp_ajax_ddgps_track_click', array($this, 'ajax_track_click'));
            add_action('wp_ajax_nopriv_ddgps_track_click', array($this, 'ajax_track_click'));
            add_action('wp_ajax_ddgps_click_nonce', array($this, 'ajax_click_nonce'));
            add_action('wp_ajax_nopriv_ddgps_click_nonce', array($this, 'ajax_click_nonce'));
        }
    }

    /**
     * Registrar en el log de diagnóstico cuando una petición no es singular
     */
    public function check_and_log_non_singular_requests() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        if (!is_singular() && is_main_query()) {
            if (is_front_page() || is_home()) {
                ddgps_log(__('Home request: skipped because automatic placement is configured for singular content (is_singular).', 'digitaldot-preferred-sources-for-google'), 'notice');
            } elseif (is_category() || is_tag() || is_tax() || is_archive()) {
                ddgps_log(__('Archive/category request: skipped because automatic placement is configured for singular content (is_singular).', 'digitaldot-preferred-sources-for-google'), 'notice');
            } elseif (is_search()) {
                ddgps_log(__('Search results request: skipped by design.', 'digitaldot-preferred-sources-for-google'), 'notice');
            }
        }
    }

    /**
     * Registrar estilos y scripts, y encolar automáticamente si no es inserción manual
     */
    public function register_and_enqueue_assets() {
        wp_register_style(
            'ddgps-frontend-style',
            DDGPS_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            DDGPS_VERSION
        );

        // Use the footer boolean for compatibility with WordPress 6.0+.
        wp_register_script(
            'ddgps-publisher-sdk',
            'https://news.google.com/swg/js/v1/publisher.js',
            array(),
            '1', // Google's versioned v1 service API.
            true
        );

        $js_ver = file_exists(DDGPS_PLUGIN_DIR . 'assets/js/frontend.js') ? filemtime(DDGPS_PLUGIN_DIR . 'assets/js/frontend.js') : DDGPS_VERSION;

        wp_register_script(
            'ddgps-frontend-script',
            DDGPS_PLUGIN_URL . 'assets/js/frontend.js',
            array(),
            $js_ver,
            true
        );

        $public_post_id = is_singular() ? ddgps_public_post_id(get_queried_object_id()) : 0;
        $public_url = $public_post_id ? get_permalink($public_post_id) : home_url('/');
        wp_localize_script('ddgps-frontend-script', 'ddgps_frontend', array(
            'theme'       => !empty($this->options['theme']) ? $this->options['theme'] : 'light',
            'lang'        => !empty($this->options['lang']) ? $this->options['lang'] : '',
            'buttonType'  => !empty($this->options['button_type']) ? $this->options['button_type'] : 'official',
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'postId'      => $public_post_id,
            'localTracking' => !empty($this->options['local_click_tracking']) ? 1 : 0,
            'clickNonce' => !empty($this->options['local_click_tracking']) ? wp_create_nonce('ddgps_track_click') : '',
            'sdkAllowed' => ddgps_can_load_google_sdk() ? 1 : 0,
            'ga4Tracking' => !empty($this->options['ga4_tracking']) && apply_filters('ddgps_allow_analytics', false) ? 1 : 0,
            'publicUrl' => strtok((string) $public_url, '?#'),
            'publicTitle' => $public_post_id ? wp_strip_all_tags(get_the_title($public_post_id)) : '',
        ));

        // Alias retrocompatible
        wp_register_script(
            'ddgps-floating-script',
            false,
            array('ddgps-frontend-script'),
            $js_ver,
            true
        );

        // No encolar automáticamente si el modo es manual (solo shortcode)
        if ('manual' !== $this->options['placement'] && $this->is_eligible_for_auto_placement()) {
            $this->enqueue_assets();
        }
    }

    /**
     * Encolar los assets necesarios (respeta consentimiento RGPD mediante filtro)
     */
    public function enqueue_assets() {
        if ($this->assets_enqueued) {
            return;
        }
        $this->assets_enqueued = true;
        wp_enqueue_style('ddgps-frontend-style');

        // Filtro de consentimiento para CMP / RGPD
        if (ddgps_can_load_google_sdk()) {
            // Nota: en llamadas desde shortcode fuera del header, WordPress puede imprimir el script en el footer
            wp_enqueue_script('ddgps-publisher-sdk');
        }

        wp_enqueue_script('ddgps-frontend-script');
    }

    /**
     * Endpoint AJAX para contabilizar clics en el botón
     */
    public function ajax_click_nonce() {
        // A read-only endpoint allows cached pages to refresh an expired public nonce.
        wp_send_json_success(array('nonce' => wp_create_nonce('ddgps_track_click')));
    }

    public function ajax_track_click() {
        check_ajax_referer('ddgps_track_click', 'nonce');
        if (empty($this->options['enabled']) || empty($this->options['local_click_tracking'])) {
            wp_send_json_error(null, 403);
        }
        if (!isset($_SERVER['REQUEST_METHOD']) || !is_string($_SERVER['REQUEST_METHOD']) || 'POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) {
            wp_send_json_error(null, 405);
        }

        // A bounded, site-wide throttle stores no visitor identifiers or IP addresses.
        $minute = (int) floor(time() / MINUTE_IN_SECONDS);
        $rate = get_transient('ddgps_click_rate');
        $click_count = is_array($rate) && isset($rate['minute'], $rate['count']) && $minute === $rate['minute'] ? (int) $rate['count'] : 0;
        if ($click_count >= 120) {
            wp_send_json_success();
        }
        set_transient('ddgps_click_rate', array('minute' => $minute, 'count' => $click_count + 1), MINUTE_IN_SECONDS);

        $post_id = isset($_POST['post_id']) && is_scalar($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        $valid_post = ddgps_public_post_id($post_id) > 0;
        $key = $valid_post ? (string) $post_id : 'general';

        // 3. Actualización de estadísticas
        $stats = ddgps_get_stats();
        $stats['total'] = isset($stats['total']) ? (int) $stats['total'] + 1 : 1;

        if (!isset($stats['posts']) || !is_array($stats['posts'])) {
            $stats['posts'] = array();
        }

        if (!isset($stats['posts'][$key])) {
            /* translators: %d: post ID. */
            $fallback_title = sprintf(__('Post ID #%d', 'digitaldot-preferred-sources-for-google'), $post_id);
            $stats['posts'][$key] = array(
                'title'  => $valid_post ? (get_the_title($post_id) ?: $fallback_title) : __('Home / General', 'digitaldot-preferred-sources-for-google'),
                'url'    => $valid_post ? (get_permalink($post_id) ?: '') : home_url('/'),
                'clicks' => 0,
            );
        }
        $stats['posts'][$key]['clicks'] = (int) ($stats['posts'][$key]['clicks'] ?? 0) + 1;
        unset($stats['posts'][$key]['last']);

        // 4. Limitar a un máximo de 200 entradas descartando las de menor número de clics
        if (count($stats['posts']) > 200) {
            uasort($stats['posts'], function($a, $b) {
                $ca = isset($a['clicks']) ? (int) $a['clicks'] : 0;
                $cb = isset($b['clicks']) ? (int) $b['clicks'] : 0;
                return $cb <=> $ca;
            });
            $stats['posts'] = array_slice($stats['posts'], 0, 200, true);
        }

        update_option(DDGPS_STATS_OPTION_NAME, $stats, false);

        wp_send_json_success();
    }

    /**
     * Filtrar la etiqueta de script para agregar async y preferred-sources-control="manual"
     */
    public function filter_script_loader_tag($tag, $handle) {
        if ('ddgps-publisher-sdk' === $handle) {
            if (false === strpos($tag, 'async')) {
                $tag = str_replace('<script ', '<script async ', $tag);
            }
            if ($this->has_custom_button && false === strpos($tag, 'preferred-sources-control')) {
                $tag = str_replace('<script ', '<script preferred-sources-control="manual" ', $tag);
            }
        }
        return $tag;
    }

    /**
     * Comprobar si la petición actual es elegible para inserción automática
     */
    private function is_eligible_for_auto_placement() {
        if (is_admin() || is_feed() || is_search() || is_404() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }

        if (function_exists('is_cart') && is_cart()) {
            return false;
        }
        if (function_exists('is_checkout') && is_checkout()) {
            return false;
        }
        if (function_exists('is_account_page') && is_account_page()) {
            return false;
        }

        $allowed_post_types = (array) $this->options['post_types'];
        if (empty($allowed_post_types)) {
            return false;
        }

        return is_singular($allowed_post_types) && ddgps_public_post_id(get_queried_object_id()) > 0;
    }

    /**
     * Inyectar el botón en the_content sin bloquear renderizados posteriores
     */
    public function filter_content($content) {
        if (is_admin() || is_feed() || (defined('REST_REQUEST') && REST_REQUEST) || !is_main_query()) {
            return $content;
        }
        if ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout()) || (function_exists('is_account_page') && is_account_page())) {
            return $content;
        }
        if (is_singular() && !ddgps_public_post_id(get_queried_object_id())) {
            return $content;
        }
        $allowed_post_types = (array) $this->options['post_types'];
        if (empty($allowed_post_types) || !is_singular($allowed_post_types)) {
            if (is_singular()) {
                $current_type = get_post_type();
                if (!in_array($current_type, $allowed_post_types, true)) {
                    ddgps_log(
                        sprintf(
                            /* translators: %1$d: post ID, %2$s: title, %3$s: post type, %4$s: allowed types. */
                            __('Skipped post ID %1$d ("%2$s") [type: "%3$s"]: allowed types [%4$s].', 'digitaldot-preferred-sources-for-google'),
                            get_the_ID(),
                            get_the_title(),
                            $current_type,
                            implode(', ', $allowed_post_types)
                        ),
                        'warning'
                    );
                }
            }
            return $content;
        }

        // Exigir que sea la entrada consultada directamente
        $queried_id = get_queried_object_id();
        $current_id = get_the_ID();
        if ($current_id && $queried_id && $current_id !== $queried_id) {
            ddgps_log(
                sprintf(
                    /* translators: %1$d: current post ID, %2$d: queried post ID. */
                    __('Skipped post ID %1$d: does not match the main queried ID (%2$d).', 'digitaldot-preferred-sources-for-google'),
                    $current_id,
                    $queried_id
                ),
                'notice'
            );
            return $content;
        }

        // Evitar inyección durante la generación de extractos automáticos
        if (doing_filter('get_the_excerpt')) {
            return $content;
        }

        // No insertar si la entrada está protegida por contraseña y no autenticada
        if (post_password_required()) {
            ddgps_log(
                sprintf(
                    /* translators: %d: post ID. */
                    __('Skipped post ID %d: password protected.', 'digitaldot-preferred-sources-for-google'), get_the_ID()),
                'notice'
            );
            return $content;
        }

        // Evitar duplicar el botón si el contenido ya lo incluye.
        if (strpos($content, 'ddgps-wrapper') !== false) {
            return $content;
        }

        $placement = $this->options['placement'];
        if ('bottom' !== $placement && 'top' !== $placement) {
            if ('manual' === $placement) {
                ddgps_log(__('Automatic placement skipped: manual mode (shortcode only).', 'digitaldot-preferred-sources-for-google'), 'notice');
            }
            return $content;
        }


        $this->enqueue_assets();
        $button_html = $this->render_button_html();

        ddgps_log(
            sprintf(
                /* translators: %1$s: placement, %2$d: post ID, %3$s: title, %4$s: URL. */
                __('SUCCESS: Button inserted (%1$s) in post ID %2$d ("%3$s") [%4$s].', 'digitaldot-preferred-sources-for-google'),
                $placement,
                get_the_ID(),
                get_the_title(),
                esc_url(get_permalink())
            ),
            'success'
        );

        if ('bottom' === $placement) {
            return $content . $button_html;
        }

        return $button_html . $content;
    }

    /**
     * Renderizar el widget flotante en el pie de página
     */
    public function render_floating_widget() {
        if ('floating' !== $this->options['placement']) {
            return;
        }

        if (!$this->is_eligible_for_auto_placement()) {
            if (is_singular() && ddgps_public_post_id(get_queried_object_id())) {
                $allowed = (array) $this->options['post_types'];
                $curr = get_post_type();
                if (!in_array($curr, $allowed, true)) {
                    ddgps_log(
                        sprintf(
                            /* translators: %1$d: post ID, %2$s: post type, %3$s: allowed types. */
                            __('Floating widget skipped on post ID %1$d [type: "%2$s"]: allowed types [%3$s].', 'digitaldot-preferred-sources-for-google'),
                            get_the_ID(),
                            $curr,
                            implode(', ', $allowed)
                        ),
                        'warning'
                    );
                }
            }
            return;
        }


        ddgps_log(
            sprintf(
                /* translators: %1$d: post ID, %2$s: title. */
                __('SUCCESS: Floating widget inserted in the footer of post ID %1$d ("%2$s").', 'digitaldot-preferred-sources-for-google'),
                get_the_ID(),
                get_the_title()
            ),
            'success'
        );

        $this->enqueue_assets();

        $position = !empty($this->options['floating_position']) ? $this->options['floating_position'] : 'bottom-right';
        $theme = !empty($this->options['theme']) ? $this->options['theme'] : 'light';
        $lang = !empty($this->options['lang']) ? $this->options['lang'] : '';
        $show_cta = !empty($this->options['show_cta']);
        $cta_text = !empty($this->options['cta_text']) ? $this->options['cta_text'] : ddgps_get_default_cta_text();
        $button_type = !empty($this->options['button_type']) ? $this->options['button_type'] : 'official';
        $button_text = !empty($this->options['button_text']) ? $this->options['button_text'] : ddgps_get_default_button_text();
        $dismissible = !empty($this->options['floating_dismissible']);

        $theme_modifier = ('dark' === $theme) ? ' ddgps-floating--dark' : '';
        $allowed_html = $this->get_allowed_button_html();

        $button_markup = ('custom' === $button_type)
            ? $this->get_custom_button_markup($theme, $button_text)
            : $this->get_google_button_markup($theme, $lang);

        ?>
        <div id="ddgps-floating-widget" class="ddgps-floating-widget ddgps-floating-<?php echo esc_attr($position) . esc_attr($theme_modifier); ?>" data-post-id="<?php echo esc_attr(is_singular() ? ddgps_public_post_id(get_queried_object_id()) : 0); ?>" role="complementary" aria-label="<?php esc_attr_e('Preferred source on Google', 'digitaldot-preferred-sources-for-google'); ?>">
            <?php if ($dismissible) : ?>
                <button type="button" class="ddgps-floating-close" id="ddgps-floating-close" aria-label="<?php esc_attr_e('Close notice', 'digitaldot-preferred-sources-for-google'); ?>">&times;</button>
            <?php endif; ?>
            <div class="ddgps-floating-body">
                <?php if ($show_cta && !empty($cta_text)) : ?>
                    <div class="ddgps-floating-cta"><?php echo esc_html($cta_text); ?></div>
                <?php endif; ?>
                <div class="ddgps-button-container">
                    <?php echo wp_kses($button_markup, $allowed_html); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Manejador del shortcode [ddgps_preferred_source]
     */
    public function render_shortcode($atts) {
        // Si el plugin está desactivado, el shortcode no produce salida en bruto
        if (empty($this->options['enabled']) || is_feed() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return '';
        }

        $defaults = array(
            'theme'       => $this->options['theme'],
            'align'       => $this->options['align'],
            'lang'        => $this->options['lang'],
            'cta'         => !empty($this->options['cta_text']) ? $this->options['cta_text'] : ddgps_get_default_cta_text(),
            'show_cta'    => $this->options['show_cta'] ? 'yes' : 'no',
            'button_type' => !empty($this->options['button_type']) ? $this->options['button_type'] : 'official',
            'button_text' => !empty($this->options['button_text']) ? $this->options['button_text'] : ddgps_get_default_button_text(),
        );

        $parsed = shortcode_atts($defaults, $atts, 'ddgps_preferred_source');

        $show_cta_raw = isset($parsed['show_cta']) ? strtolower(trim((string) $parsed['show_cta'])) : 'yes';
        $show_cta = in_array($show_cta_raw, array('1', 'true', 'yes', 'si', 'sí'), true);

        // El modo del botón es global y único por sitio; el shortcode no puede alterarlo
        $btn_type = !empty($this->options['button_type']) ? $this->options['button_type'] : 'official';

        if (!is_admin()) {
            $this->enqueue_assets();
        }

        $args = array(
            'theme'       => in_array($parsed['theme'], array('light', 'dark'), true) ? $parsed['theme'] : 'light',
            'align'       => in_array($parsed['align'], array('left', 'center', 'right'), true) ? $parsed['align'] : 'left',
            'lang'        => in_array($parsed['lang'], array('', 'es', 'en', 'ca', 'gl', 'eu', 'fr', 'de', 'it', 'pt'), true) ? $parsed['lang'] : '',
            'show_cta'    => $show_cta,
            'cta_text'    => sanitize_text_field($parsed['cta']),
            'button_type' => $btn_type,
            'button_text' => sanitize_text_field($parsed['button_text']),
        );

        return $this->render_button_html($args);
    }

    /**
     * Generar el marcado HTML del botón integrado en el contenido
     */
    public function render_button_html($custom_args = array()) {
        $theme = isset($custom_args['theme']) ? $custom_args['theme'] : $this->options['theme'];
        $align = isset($custom_args['align']) ? $custom_args['align'] : $this->options['align'];
        $lang = isset($custom_args['lang']) ? $custom_args['lang'] : $this->options['lang'];
        $show_cta = isset($custom_args['show_cta']) ? $custom_args['show_cta'] : !empty($this->options['show_cta']);
        $cta_text = isset($custom_args['cta_text']) ? $custom_args['cta_text'] : (!empty($this->options['cta_text']) ? $this->options['cta_text'] : ddgps_get_default_cta_text());
        $button_type = isset($custom_args['button_type']) ? $custom_args['button_type'] : (!empty($this->options['button_type']) ? $this->options['button_type'] : 'official');
        $button_text = isset($custom_args['button_text']) ? $custom_args['button_text'] : (!empty($this->options['button_text']) ? $this->options['button_text'] : ddgps_get_default_button_text());

        $allowed_html = $this->get_allowed_button_html();

        $button_markup = ('custom' === $button_type)
            ? $this->get_custom_button_markup($theme, $button_text)
            : $this->get_google_button_markup($theme, $lang);

        ob_start();
        ?>
        <div class="ddgps-wrapper ddgps-align-<?php echo esc_attr($align); ?>" data-post-id="<?php echo esc_attr(is_singular() ? ddgps_public_post_id(get_queried_object_id()) : 0); ?>">
            <?php if ($show_cta && !empty($cta_text)) : ?>
                <p class="ddgps-cta-text"><?php echo esc_html($cta_text); ?></p>
            <?php endif; ?>
            <div class="ddgps-button-container">
                <?php echo wp_kses($button_markup, $allowed_html); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Marcado oficial del botón de Google
     */
    private function get_google_button_markup($theme, $lang) {

        $theme_attr = ('dark' === $theme) ? 'dark' : 'light';
        $lang_attr = !empty($lang) ? ' data-lang="' . esc_attr($lang) . '"' : '';

        $fallback = $this->get_custom_button_markup($theme, ddgps_get_default_button_text(), true);
        if (!ddgps_can_load_google_sdk()) {
            return $fallback;
        }
        return '<div google-add-preferred-source-btn data-theme="' . esc_attr($theme_attr) . '"' . $lang_attr . '></div>' . $fallback;
    }

    /**
     * Custom button with a neutral star icon and a direct link.
     */
    private function get_custom_button_markup($theme, $text, $fallback = false) {

        $theme_class = ('dark' === $theme) ? 'ddgps-btn--dark' : 'ddgps-btn--light';
        $deeplink_url = ddgps_get_deeplink_url();
        $button_label = !empty($text) ? $text : ddgps_get_default_button_text();

        ob_start();
        ?>
        <a href="<?php echo esc_url($deeplink_url); ?>" class="ddgps-custom-btn <?php echo esc_attr($theme_class . ($fallback ? ' ddgps-official-fallback' : '')); ?>" target="_blank" rel="noopener noreferrer">
            <span class="ddgps-btn-icon-wrap">
                <svg class="ddgps-btn-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path fill="currentColor" d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 21 12 17.77 5.82 21 7 14.14l-5-4.87 6.91-1.01L12 2z"/>
                </svg>
            </span>
            <span class="ddgps-btn-text"><?php echo esc_html($button_label); ?></span>
        </a>
        <?php
        return ob_get_clean();
    }

    /**
     * Elementos y atributos HTML permitidos para renderizar el botón
     */
    private function get_allowed_button_html() {
        return array(
            'div' => array(
                'google-add-preferred-source-btn' => true,
                'data-theme'                      => true,
                'data-lang'                       => true,
                'class'                           => true,
            ),
            'a' => array(
                'href'   => true,
                'class'  => true,
                'target' => true,
                'rel'    => true,
                'role'   => true,
            ),
            'span' => array(
                'class' => true,
            ),
            'svg' => array(
                'class'       => true,
                'width'       => true,
                'height'      => true,
                'viewbox'     => true,
                'aria-hidden' => true,
                'focusable'   => true,
            ),
            'path' => array(
                'fill' => true,
                'd'    => true,
            ),
        );
    }
}
