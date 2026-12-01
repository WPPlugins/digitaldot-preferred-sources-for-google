<?php
/**
 * Panel de administración para digitalDot Google Preferred Sources
 *
 * @package DD_Google_Preferred_Sources
 */

if (!defined('ABSPATH')) {
    exit;
}

class DDGPS_Admin {

    /** @var string[] Hooks de las pantallas propias del plugin. */
    private $page_hooks = array();

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'redirect_legacy_settings_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_filter('plugin_action_links_' . plugin_basename(DDGPS_PLUGIN_FILE), array($this, 'add_action_links'));
        add_action('wp_ajax_ddgps_clear_logs', array($this, 'ajax_clear_logs'));
        add_action('wp_ajax_ddgps_toggle_log', array($this, 'ajax_toggle_log'));
        add_action('admin_post_ddgps_reset_stats', array($this, 'reset_stats'));
    }

    /**
     * Enlace directo a los ajustes desde la lista de plugins
     */
    public function add_action_links($links) {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=ddgps-preferred-sources')) . '">' . esc_html__('Settings', 'digitaldot-preferred-sources-for-google') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Registrar un menú propio y sus dos subpáginas de administración.
     */
    public function add_settings_page() {
        $settings_hook = add_menu_page(
            __('Preferred Sources for Google - Settings', 'digitaldot-preferred-sources-for-google'),
            __('Preferred Sources', 'digitaldot-preferred-sources-for-google'),
            'manage_options',
            'ddgps-preferred-sources',
            array($this, 'render_settings_page'),
            'dashicons-admin-site-alt3'
        );

        // El primer submenú reutiliza el slug y el callback del menú principal.
        add_submenu_page(
            'ddgps-preferred-sources',
            __('Preferred Sources for Google - Settings', 'digitaldot-preferred-sources-for-google'),
            __('Settings', 'digitaldot-preferred-sources-for-google'),
            'manage_options',
            'ddgps-preferred-sources'
        );

        $stats_hook = add_submenu_page(
            'ddgps-preferred-sources',
            __('Preferred Sources for Google - Click statistics', 'digitaldot-preferred-sources-for-google'),
            __('Click statistics', 'digitaldot-preferred-sources-for-google'),
            'manage_options',
            'ddgps-preferred-sources-stats',
            array($this, 'render_stats_page')
        );

        $this->page_hooks = array_values(array_filter(array($settings_hook, $stats_hook)));
    }

    /**
     * Mantener operativos los enlaces guardados de la versión anterior.
     */
    public function redirect_legacy_settings_page() {
        global $pagenow;

        if (!current_user_can('manage_options') || !in_array($pagenow, array('options-general.php', 'admin.php'), true)) {
            return;
        }
        // Read-only legacy navigation; no settings or other state are changed.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page selection.
        $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (in_array($page, array('google-preferred-sources', 'google-preferred-sources-stats'), true)) {
            $target = 'google-preferred-sources-stats' === $page ? 'ddgps-preferred-sources-stats' : 'ddgps-preferred-sources';
            wp_safe_redirect(admin_url('admin.php?page=' . $target));
            exit;
        }
    }

    /**
     * Cargar estilos y scripts para el panel de administración
     */
    public function enqueue_admin_assets($hook) {
        if (!in_array($hook, $this->page_hooks, true)) {
            return;
        }

        $css_ver = file_exists(DDGPS_PLUGIN_DIR . 'assets/css/admin.css') ? filemtime(DDGPS_PLUGIN_DIR . 'assets/css/admin.css') : DDGPS_VERSION;
        $js_ver  = file_exists(DDGPS_PLUGIN_DIR . 'assets/js/admin.js') ? filemtime(DDGPS_PLUGIN_DIR . 'assets/js/admin.js') : DDGPS_VERSION;

        wp_enqueue_style(
            'ddgps-admin-style',
            DDGPS_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            $css_ver
        );

        wp_enqueue_script(
            'ddgps-admin-script',
            DDGPS_PLUGIN_URL . 'assets/js/admin.js',
            array(),
            $js_ver,
            true
        );

        wp_localize_script('ddgps-admin-script', 'ddgps_admin', array(
            'copyText'   => esc_html__('Copy', 'digitaldot-preferred-sources-for-google'),
            'copiedText' => esc_html__('Copied!', 'digitaldot-preferred-sources-for-google'),
            'clearText'  => esc_html__('Clear log', 'digitaldot-preferred-sources-for-google'),
            'clearing'   => esc_html__('Clearing...', 'digitaldot-preferred-sources-for-google'),
            'cleared'    => esc_html__('Log cleared!', 'digitaldot-preferred-sources-for-google'),
            'ajaxUrl'    => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('ddgps_admin_nonce'),
            'emptyLog'   => __('[The log is empty. Visit a post on your site to record a diagnostic check.]', 'digitaldot-preferred-sources-for-google'),
        ));
    }

    /**
     * Registrar ajustes con la Settings API de WordPress
     */
    public function register_settings() {
        register_setting(
            'ddgps_settings_group',
            DDGPS_OPTION_NAME,
            array(
                'type'              => 'array',
                'sanitize_callback' => array($this, 'sanitize_settings'),
                'default'           => ddgps_get_default_options(),
            )
        );

        // Sección General
        add_settings_section(
            'ddgps_section_general',
            __('General settings', 'digitaldot-preferred-sources-for-google'),
            null,
            'ddgps-preferred-sources'
        );

        add_settings_field(
            'ddgps_enabled',
            __('Button status', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_enabled'),
            'ddgps-preferred-sources',
            'ddgps_section_general'
        );

        add_settings_field(
            'ddgps_placement',
            __('Automatic placement', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_placement'),
            'ddgps-preferred-sources',
            'ddgps_section_general'
        );

        add_settings_field(
            'ddgps_post_types',
            __('Content types for automatic placement', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_post_types'),
            'ddgps-preferred-sources',
            'ddgps_section_general'
        );

        add_settings_field(
            'ddgps_ga4_tracking',
            __('Google Analytics metrics', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_ga4_tracking'),
            'ddgps-preferred-sources',
            'ddgps_section_general'
        );

        add_settings_field(
            'ddgps_google_sdk_enabled',
            __('Google SDK consent', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_google_sdk'),
            'ddgps-preferred-sources',
            'ddgps_section_general'
        );
        add_settings_field(
            'ddgps_local_click_tracking',
            __('Local click statistics', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_local_click_tracking'),
            'ddgps-preferred-sources',
            'ddgps_section_general'
        );

        // Sección Apariencia
        add_settings_section(
            'ddgps_section_appearance',
            __('Appearance and styles', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_section_appearance'),
            'ddgps-preferred-sources'
        );

        add_settings_field(
            'ddgps_button_type',
            __('Button type', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_button_type'),
            'ddgps-preferred-sources',
            'ddgps_section_appearance'
        );

        add_settings_field(
            'ddgps_button_text',
            __('Custom button text', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_button_text'),
            'ddgps-preferred-sources',
            'ddgps_section_appearance'
        );

        add_settings_field(
            'ddgps_theme',
            __('Button theme', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_theme'),
            'ddgps-preferred-sources',
            'ddgps_section_appearance'
        );

        add_settings_field(
            'ddgps_align',
            __('Alignment', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_align'),
            'ddgps-preferred-sources',
            'ddgps_section_appearance'
        );

        add_settings_field(
            'ddgps_lang',
            __('Official button language', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_lang'),
            'ddgps-preferred-sources',
            'ddgps_section_appearance'
        );

        add_settings_field(
            'ddgps_cta',
            __('Call to action (CTA)', 'digitaldot-preferred-sources-for-google'),
            array($this, 'render_field_cta'),
            'ddgps-preferred-sources',
            'ddgps_section_appearance'
        );
    }

    /**
     * Sanitizar valores enviados desde el formulario
     */
    public function sanitize_settings($input) {
        if (!is_array($input)) {
            $input = array();
        }

        $sanitized = array();

        $sanitized['enabled'] = in_array($input['enabled'] ?? 0, array(1, '1', true), true) ? 1 : 0;

        $valid_placements = array('bottom', 'top', 'floating', 'manual');
        $sanitized['placement'] = (isset($input['placement']) && in_array($input['placement'], $valid_placements, true)) 
            ? $input['placement'] 
            : 'bottom';

        $sanitized['post_types'] = array();
        if (!empty($input['post_types']) && is_array($input['post_types'])) {
            $allowed_types = get_post_types(array('public' => true));
            foreach ($input['post_types'] as $type) {
                if (in_array($type, $allowed_types, true)) {
                    $sanitized['post_types'][] = sanitize_key($type);
                }
            }
        }

        $valid_themes = array('light', 'dark');
        $sanitized['theme'] = (isset($input['theme']) && in_array($input['theme'], $valid_themes, true)) 
            ? $input['theme'] 
            : 'light';

        $valid_aligns = array('left', 'center', 'right');
        $sanitized['align'] = (isset($input['align']) && in_array($input['align'], $valid_aligns, true)) 
            ? $input['align'] 
            : 'left';

        $valid_langs = array('', 'es', 'en', 'ca', 'gl', 'eu', 'fr', 'de', 'it', 'pt');
        $sanitized['lang'] = (isset($input['lang']) && in_array($input['lang'], $valid_langs, true)) 
            ? $input['lang'] 
            : '';

        $sanitized['show_cta'] = in_array($input['show_cta'] ?? 0, array(1, '1', true), true) ? 1 : 0;
        $sanitized['cta_text'] = isset($input['cta_text']) && is_string($input['cta_text']) ? sanitize_text_field($input['cta_text']) : '';
        $valid_button_types = array('official', 'custom');
        $sanitized['button_type'] = (isset($input['button_type']) && in_array($input['button_type'], $valid_button_types, true)) 
            ? $input['button_type'] 
            : 'official';

        $sanitized['button_text'] = isset($input['button_text']) && is_string($input['button_text']) ? sanitize_text_field($input['button_text']) : '';

        $valid_floating_positions = array('bottom-right', 'bottom-left');
        $sanitized['floating_position'] = (isset($input['floating_position']) && in_array($input['floating_position'], $valid_floating_positions, true)) 
            ? $input['floating_position'] 
            : 'bottom-right';

        $sanitized['floating_dismissible'] = in_array($input['floating_dismissible'] ?? 0, array(1, '1', true), true) ? 1 : 0;
        
        if (isset($input['debug_log_enabled'])) {
            $sanitized['debug_log_enabled'] = in_array($input['debug_log_enabled'] ?? 0, array(1, '1', true), true) ? 1 : 0;
        } else {
            $current_opts = ddgps_get_options();
            $sanitized['debug_log_enabled'] = !empty($current_opts['debug_log_enabled']) ? 1 : 0;
        }

        $sanitized['ga4_tracking'] = in_array($input['ga4_tracking'] ?? 0, array(1, '1', true), true) ? 1 : 0;
        $sanitized['google_sdk_enabled'] = in_array($input['google_sdk_enabled'] ?? 0, array(1, '1', true), true) ? 1 : 0;
        $sanitized['local_click_tracking'] = in_array($input['local_click_tracking'] ?? 0, array(1, '1', true), true) ? 1 : 0;

        return $sanitized;
    }

    /**
     * Endpoint AJAX para vaciar el registro de diagnóstico
     */
    public function ajax_clear_logs() {
        check_ajax_referer('ddgps_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'digitaldot-preferred-sources-for-google')));
        }

        ddgps_clear_logs();
        wp_send_json_success(array('message' => __('Log cleared successfully.', 'digitaldot-preferred-sources-for-google')));
    }

    /**
     * Endpoint AJAX para activar o desactivar el registro de diagnóstico
     */
    public function ajax_toggle_log() {
        check_ajax_referer('ddgps_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'digitaldot-preferred-sources-for-google')));
        }

        $options = ddgps_get_options();
        $new_state = empty($options['debug_log_enabled']) ? 1 : 0;
        $options['debug_log_enabled'] = $new_state;

        update_option(DDGPS_OPTION_NAME, $options);

        wp_send_json_success(array(
            'enabled' => $new_state,
            'label'   => $new_state ? __('Disable log', 'digitaldot-preferred-sources-for-google') : __('Enable log', 'digitaldot-preferred-sources-for-google'),
            'badge'   => $new_state ? __('● Enabled', 'digitaldot-preferred-sources-for-google') : __('○ Disabled', 'digitaldot-preferred-sources-for-google'),
        ));
    }

    // Renderizado de campos

    public function render_field_google_sdk() {
        $options = ddgps_get_options();
        ?>
        <label><input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[google_sdk_enabled]" value="1" <?php checked(1, $options['google_sdk_enabled']); ?> />
            <?php esc_html_e('Enable the optional Google SDK', 'digitaldot-preferred-sources-for-google'); ?></label>
        <p class="description"><?php esc_html_e('Google receives requests from visitors when its SDK loads. Your consent integration must also return true for ddgps_load_google_script. Otherwise, a local link to Google is shown without loading the SDK.', 'digitaldot-preferred-sources-for-google'); ?></p>
        <p><a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Google privacy policy', 'digitaldot-preferred-sources-for-google'); ?></a></p>
        <?php
    }

    public function render_field_local_click_tracking() {
        $options = ddgps_get_options();
        ?>
        <label><input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[local_click_tracking]" value="1" <?php checked(1, $options['local_click_tracking']); ?> />
            <?php esc_html_e('Record aggregate local click counts', 'digitaldot-preferred-sources-for-google'); ?></label>
        <p class="description"><?php esc_html_e('Off by default. Counts are stored in WordPress without storing visitor identifiers or IP addresses. Previously recorded totals are retained until reset or uninstall.', 'digitaldot-preferred-sources-for-google'); ?></p>
        <?php
    }

    public function reset_stats() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'digitaldot-preferred-sources-for-google'));
        }
        check_admin_referer('ddgps_reset_stats');
        if (!isset($_SERVER['REQUEST_METHOD']) || !is_string($_SERVER['REQUEST_METHOD']) || 'POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) {
            wp_die(esc_html__('Insufficient permissions.', 'digitaldot-preferred-sources-for-google'));
        }
        delete_option(DDGPS_STATS_OPTION_NAME);
        delete_transient('ddgps_click_rate');
        wp_safe_redirect(admin_url('admin.php?page=ddgps-preferred-sources-stats'));
        exit;
    }

    public function render_section_appearance() {
        echo '<p class="description">' . esc_html__('For further styling, use the Additional CSS feature in your WordPress theme or Site Editor, if available.', 'digitaldot-preferred-sources-for-google') . '</p>';
    }

    public function render_field_ga4_tracking() {
        $options = ddgps_get_options();
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[ga4_tracking]" value="1" <?php checked(1, $options['ga4_tracking']); ?> />
            <strong><?php esc_html_e('Send click events to Google Analytics / Tag Manager (dataLayer)', 'digitaldot-preferred-sources-for-google'); ?></strong>
        </label>
        <p class="description"><?php esc_html_e('When enabled and dataLayer or gtag is available, sends the preferred_source_click event with the public content ID, title and URL without query parameters or fragment. The ddgps_allow_analytics filter must confirm visitor consent; no events are sent by default.', 'digitaldot-preferred-sources-for-google'); ?></p>
        <?php
    }

    public function render_field_enabled() {
        $options = ddgps_get_options();
        ?>
        <label class="ddgps-switch-label">
            <span class="ddgps-switch">
                <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[enabled]" value="1" <?php checked(1, $options['enabled']); ?> />
                <span class="ddgps-slider"></span>
            </span>
            <span class="ddgps-switch-text">
                <strong><?php esc_html_e('Enable the Preferred Sources button on this site', 'digitaldot-preferred-sources-for-google'); ?></strong>
            </span>
        </label>
        <?php
    }

    public function render_field_placement() {
        $options = ddgps_get_options();
        $placement = $options['placement'];
        $is_floating = ('floating' === $placement);
        ?>
        <fieldset class="ddgps-placement-options">
            <div class="ddgps-placement-item">
                <label>
                    <input type="radio" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[placement]" value="bottom" <?php checked('bottom', $placement); ?> class="ddgps-placement-radio" />
                    <strong><?php esc_html_e('At the end of the content (recommended)', 'digitaldot-preferred-sources-for-google'); ?></strong>
                </label>
                <span class="description ddgps-subtext"><?php esc_html_e('Displays at the end of the post content.', 'digitaldot-preferred-sources-for-google'); ?></span>
            </div>

            <div class="ddgps-placement-item">
                <label>
                    <input type="radio" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[placement]" value="top" <?php checked('top', $placement); ?> class="ddgps-placement-radio" />
                    <strong><?php esc_html_e('At the beginning of the content', 'digitaldot-preferred-sources-for-google'); ?></strong>
                </label>
                <span class="description ddgps-subtext"><?php esc_html_e('Displays at the top of the article, before the first paragraph.', 'digitaldot-preferred-sources-for-google'); ?></span>
            </div>

            <div class="ddgps-placement-item">
                <label>
                    <input type="radio" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[placement]" value="floating" <?php checked('floating', $placement); ?> class="ddgps-placement-radio" />
                    <strong><?php esc_html_e('Fixed floating button (sticky)', 'digitaldot-preferred-sources-for-google'); ?></strong>
                </label>
                <span class="description ddgps-subtext"><?php esc_html_e('A fixed floating notice in the bottom corner while the reader browses.', 'digitaldot-preferred-sources-for-google'); ?></span>

                <!-- Sub-opciones del botón flotante -->
                <div id="ddgps-floating-suboptions" class="ddgps-suboptions-box <?php echo $is_floating ? '' : 'ddgps-hidden-element'; ?>">
                    <div class="ddgps-suboption-field">
                        <label for="ddgps_floating_position"><strong><?php esc_html_e('Screen position:', 'digitaldot-preferred-sources-for-google'); ?></strong></label>
                        <select id="ddgps_floating_position" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[floating_position]">
                            <option value="bottom-right" <?php selected('bottom-right', $options['floating_position']); ?>><?php esc_html_e('Bottom right', 'digitaldot-preferred-sources-for-google'); ?></option>
                            <option value="bottom-left" <?php selected('bottom-left', $options['floating_position']); ?>><?php esc_html_e('Bottom left', 'digitaldot-preferred-sources-for-google'); ?></option>
                        </select>
                    </div>

                    <div class="ddgps-suboption-field ddgps-field-spacing-top">
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[floating_dismissible]" value="1" <?php checked(1, $options['floating_dismissible']); ?> />
                            <?php esc_html_e('Include a close button (×) for the browsing session', 'digitaldot-preferred-sources-for-google'); ?>
                        </label>
                    </div>
                </div>
            </div>

            <div class="ddgps-placement-item">
                <label>
                    <input type="radio" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[placement]" value="manual" <?php checked('manual', $placement); ?> class="ddgps-placement-radio" />
                    <strong><?php esc_html_e('Manual / shortcode only', 'digitaldot-preferred-sources-for-google'); ?></strong>
                </label>
                <span class="description ddgps-subtext"><?php esc_html_e('No automatic placement. Use [ddgps_preferred_source] wherever you choose.', 'digitaldot-preferred-sources-for-google'); ?></span>
            </div>
        </fieldset>
        <?php
    }

    public function render_field_post_types() {
        $options = ddgps_get_options();
        $selected_types = (array) $options['post_types'];

        $post_types = get_post_types(array('public' => true), 'objects');
        unset($post_types['attachment']);

        ?>
        <div class="ddgps-post-types-container">
            <?php if (isset($post_types['post'])) : 
                $is_post_checked = in_array('post', $selected_types, true);
                unset($post_types['post']);
            ?>
                <div class="ddgps-post-type-card">
                    <label class="ddgps-checkbox-label">
                        <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[post_types][]" value="post" <?php checked($is_post_checked); ?> />
                        <span class="ddgps-checkbox-title"><?php esc_html_e('Blog posts', 'digitaldot-preferred-sources-for-google'); ?></span>
                        <span class="ddgps-pill-recommended"><?php esc_html_e('Recommended', 'digitaldot-preferred-sources-for-google'); ?></span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Blog articles and posts. Selection is up to each reader and Google; search placement is not guaranteed.', 'digitaldot-preferred-sources-for-google'); ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if (isset($post_types['page'])) : 
                $is_page_checked = in_array('page', $selected_types, true);
                unset($post_types['page']);
            ?>
                <div class="ddgps-post-type-card">
                    <label class="ddgps-checkbox-label">
                        <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[post_types][]" value="page" <?php checked($is_page_checked); ?> />
                        <span class="ddgps-checkbox-title"><?php esc_html_e('Static pages', 'digitaldot-preferred-sources-for-google'); ?></span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Static pages such as Home, Contact, About or Services. Disabled by default to avoid interfering with the site design.', 'digitaldot-preferred-sources-for-google'); ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php foreach ($post_types as $slug => $obj) : 
                $is_checked = in_array($slug, $selected_types, true);
            ?>
                <div class="ddgps-post-type-card">
                    <label class="ddgps-checkbox-label">
                        <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[post_types][]" value="<?php echo esc_attr($slug); ?>" <?php checked($is_checked); ?> />
                        <span class="ddgps-checkbox-title"><?php echo esc_html($obj->labels->name); ?> <code>(<?php echo esc_html($slug); ?>)</code></span>
                    </label>
                </div>
            <?php endforeach; ?>

            <p class="description ddgps-field-spacing-top">
                <?php esc_html_e('This selection only applies to automatic placement. The [ddgps_preferred_source] shortcode can be placed in a page or block manually.', 'digitaldot-preferred-sources-for-google'); ?>
            </p>
        </div>
        <?php
    }

    public function render_field_button_type() {
        $options = ddgps_get_options();
        $button_type = !empty($options['button_type']) ? $options['button_type'] : 'official';
        ?>
        <fieldset class="ddgps-button-type-options">
            <div class="ddgps-placement-item">
                <label>
                    <input type="radio" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[button_type]" value="official" <?php checked('official', $button_type); ?> class="ddgps-button-type-radio" />
                    <strong><?php esc_html_e('Official Google button (standard)', 'digitaldot-preferred-sources-for-google'); ?></strong>
                </label>
                <span class="description ddgps-subtext"><?php esc_html_e('Rendered by Google with its native design when the SDK is permitted; otherwise a local link is displayed.', 'digitaldot-preferred-sources-for-google'); ?></span>
            </div>

            <div class="ddgps-placement-item ddgps-field-spacing-top">
                <label>
                    <input type="radio" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[button_type]" value="custom" <?php checked('custom', $button_type); ?> class="ddgps-button-type-radio" />
                    <strong><?php esc_html_e('Custom button (custom text and CSS)', 'digitaldot-preferred-sources-for-google'); ?></strong>
                </label>
                <span class="description ddgps-subtext"><?php esc_html_e('Set your own text and CSS. Opens the native flow if the SDK is permitted, or the direct link to Google.', 'digitaldot-preferred-sources-for-google'); ?></span>
            </div>
        </fieldset>
        <?php
    }

    public function render_field_button_text() {
        $options = ddgps_get_options();
        $button_text = !empty($options['button_text']) ? $options['button_text'] : '';
        $is_custom = ('custom' === $options['button_type']);
        ?>
        <div id="ddgps-custom-btn-text-row" class="<?php echo $is_custom ? '' : 'ddgps-hidden-element'; ?>">
            <input type="text" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[button_text]" value="<?php echo esc_attr($button_text); ?>" class="regular-text" placeholder="<?php echo esc_attr(ddgps_get_default_button_text()); ?>" />
            <p class="description"><?php esc_html_e('Text displayed inside the button. Leave empty to use the suggested default.', 'digitaldot-preferred-sources-for-google'); ?></p>
        </div>
        <?php
    }

    public function render_field_theme() {
        $options = ddgps_get_options();
        ?>
        <select name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[theme]">
            <option value="light" <?php selected('light', $options['theme']); ?>><?php esc_html_e('Light - White background and subtle borders', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="dark" <?php selected('dark', $options['theme']); ?>><?php esc_html_e('Dark - For dark backgrounds', 'digitaldot-preferred-sources-for-google'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Choose the visual theme of the button.', 'digitaldot-preferred-sources-for-google'); ?></p>
        <?php
    }

    public function render_field_align() {
        $options = ddgps_get_options();
        ?>
        <select name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[align]">
            <option value="left" <?php selected('left', $options['align']); ?>><?php esc_html_e('Left', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="center" <?php selected('center', $options['align']); ?>><?php esc_html_e('Center', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="right" <?php selected('right', $options['align']); ?>><?php esc_html_e('Right', 'digitaldot-preferred-sources-for-google'); ?></option>
        </select>
        <?php
    }

    public function render_field_lang() {
        $options = ddgps_get_options();
        ?>
        <select name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[lang]" class="ddgps-select-lang">
            <option value="" <?php selected('', $options['lang']); ?>><?php esc_html_e('Automatic (reader browser language)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="es" <?php selected('es', $options['lang']); ?>><?php esc_html_e('Spanish (es)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="en" <?php selected('en', $options['lang']); ?>><?php esc_html_e('English (en)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="ca" <?php selected('ca', $options['lang']); ?>><?php esc_html_e('Catalan (ca)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="gl" <?php selected('gl', $options['lang']); ?>><?php esc_html_e('Galician (gl)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="eu" <?php selected('eu', $options['lang']); ?>><?php esc_html_e('Basque (eu)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="fr" <?php selected('fr', $options['lang']); ?>><?php esc_html_e('French (fr)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="de" <?php selected('de', $options['lang']); ?>><?php esc_html_e('German (de)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="it" <?php selected('it', $options['lang']); ?>><?php esc_html_e('Italian (it)', 'digitaldot-preferred-sources-for-google'); ?></option>
            <option value="pt" <?php selected('pt', $options['lang']); ?>><?php esc_html_e('Portuguese (pt)', 'digitaldot-preferred-sources-for-google'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Language of the text shown inside the official button.', 'digitaldot-preferred-sources-for-google'); ?></p>
        <?php
    }

    public function render_field_cta() {
        $options = ddgps_get_options();
        $cta_value = !empty($options['cta_text']) ? $options['cta_text'] : '';
        ?>
        <div class="ddgps-field-spacing-bottom">
            <label>
                <input type="checkbox" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[show_cta]" value="1" <?php checked(1, $options['show_cta']); ?> />
                <strong><?php esc_html_e('Show introductory text inviting readers to follow the site', 'digitaldot-preferred-sources-for-google'); ?></strong>
            </label>
        </div>
        <input type="text" name="<?php echo esc_attr(DDGPS_OPTION_NAME); ?>[cta_text]" value="<?php echo esc_attr($cta_value); ?>" class="large-text" placeholder="<?php echo esc_attr(ddgps_get_default_cta_text()); ?>" />
        <p class="description"><?php esc_html_e('Displayed next to the button. Leave empty to use the suggested default.', 'digitaldot-preferred-sources-for-google'); ?></p>
        <?php
    }

    /**
     * Renderizar la página de ajustes completa
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $raw_host = wp_parse_url(home_url(), PHP_URL_HOST);
        if (!is_string($raw_host)) {
            $raw_host = '';
        }

        $raw_path = wp_parse_url(home_url(), PHP_URL_PATH);
        $has_subdirectory = is_string($raw_path) && '' !== trim($raw_path, '/');

        $check_url = 'https://www.google.com/preferences/source?q=' . rawurlencode($raw_host);
        ?>
        <div class="wrap ddgps-admin-wrap">
            <?php $this->render_page_title(__('Settings', 'digitaldot-preferred-sources-for-google')); ?>
            <?php settings_errors(); ?>

            <div class="ddgps-admin-columns">
                <!-- Columna Principal -->
                <div class="ddgps-admin-main">
                    <!-- Tarjeta de Verificación de Dominio -->
                    <div class="ddgps-admin-card ddgps-domain-card">
                        <div class="ddgps-domain-card-header">
                            <h3><?php esc_html_e('Domain detected from the site URL', 'digitaldot-preferred-sources-for-google'); ?></h3>
                            <span class="ddgps-badge">
                                <?php esc_html_e('Google requirement', 'digitaldot-preferred-sources-for-google'); ?>
                            </span>
                        </div>
                        <p>
                            <?php
                            printf(
                                /* translators: %s: nombre de dominio */
                                esc_html__('Google requires eligibility at the domain or subdomain level. Your detected domain is: %s', 'digitaldot-preferred-sources-for-google'),
                                '<strong class="ddgps-highlight-domain">' . esc_html($raw_host) . '</strong>'
                            );
                            ?>
                        </p>
                        <p class="description">
                            <?php esc_html_e('Check the exact domain variant (with or without www.) used in Google Search Console.', 'digitaldot-preferred-sources-for-google'); ?>
                        </p>

                        <?php if ($has_subdirectory) : ?>
                            <div class="notice notice-warning inline ddgps-notice-subfolder">
                                <p>
                                    <strong><?php esc_html_e('Subdirectory detected:', 'digitaldot-preferred-sources-for-google'); ?></strong>
                                    <?php
                                    printf(
                                        /* translators: %s: ruta del subdirectorio */
                                        esc_html__('Your site uses a subdirectory (%s). Google does not register individual subdirectories as separate Preferred Sources; the registered entity is the domain or subdomain.', 'digitaldot-preferred-sources-for-google'),
                                        '<code>' . esc_html($raw_path) . '</code>'
                                    );
                                    ?>
                                </p>
                            </div>
                        <?php endif; ?>

                        <div class="ddgps-domain-actions">
                            <a href="<?php echo esc_url($check_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary ddgps-btn-external">
                                <span><?php esc_html_e('Check my domain in Google Preferences', 'digitaldot-preferred-sources-for-google'); ?></span>
                            </a>
                            <span class="description">
                                <?php esc_html_e('Opens the official Google tool to check whether your domain is available.', 'digitaldot-preferred-sources-for-google'); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Aviso de Compatibilidad con Plugins de Caché y Optimización -->
                    <div class="ddgps-admin-card ddgps-cache-notice-card ddgps-admin-inline-1">
                        <h4 class="ddgps-admin-inline-2">
                            <span class="dashicons dashicons-warning ddgps-admin-inline-3"></span>
                            <?php esc_html_e('Important: Cache and optimization plugin compatibility (WP Rocket, LiteSpeed, etc.)', 'digitaldot-preferred-sources-for-google'); ?>
                        </h4>
                        <p class="ddgps-admin-inline-4">
                            <?php esc_html_e('For the native Google dialog to work on your page without redirecting visitors, the Google script must load without interference from caching tools:', 'digitaldot-preferred-sources-for-google'); ?>
                        </p>
                        <ul class="ddgps-admin-inline-5">
                            <li>
                                <strong><?php esc_html_e('Exclude the SDK in your cache plugin:', 'digitaldot-preferred-sources-for-google'); ?></strong> <?php esc_html_e('Exclude the SDK from minification and delayed JavaScript execution. Add this exclusion:', 'digitaldot-preferred-sources-for-google'); ?>
                                <code class="ddgps-admin-inline-6">https://news.google.com/swg/js/v1/publisher.js</code>
                                <?php esc_html_e('or the keyword', 'digitaldot-preferred-sources-for-google'); ?> <code class="ddgps-admin-inline-6">publisher.js</code>.
                            </li>
                            <li class="ddgps-admin-inline-7">
                                <strong><?php esc_html_e('What if the cache delays or blocks the script?', 'digitaldot-preferred-sources-for-google'); ?></strong>
                                <ul class="ddgps-admin-inline-8">
                                    <li><strong><?php esc_html_e('Official mode:', 'digitaldot-preferred-sources-for-google'); ?></strong> <?php esc_html_e('If the SDK cannot render the button, the direct link remains available.', 'digitaldot-preferred-sources-for-google'); ?></li>
                                    <li><strong><?php esc_html_e('Custom mode:', 'digitaldot-preferred-sources-for-google'); ?></strong> <?php esc_html_e('The custom button opens the direct Google link if the SDK is unavailable.', 'digitaldot-preferred-sources-for-google'); ?></li>
                                </ul>
                            </li>
                            <li class="ddgps-admin-inline-7">
                                <strong><?php esc_html_e('Cookie consent managers (CMPs / Complianz):', 'digitaldot-preferred-sources-for-google'); ?></strong> <?php esc_html_e('Do not load the Google SDK before obtaining visitor consent. The direct link remains available.', 'digitaldot-preferred-sources-for-google'); ?>
                            </li>
                        </ul>
                    </div>

                    <!-- Formulario de Ajustes -->
                    <form action="options.php" method="post" class="ddgps-admin-card ddgps-form-card">
                        <?php
                        settings_fields('ddgps_settings_group');
                        do_settings_sections('ddgps-preferred-sources');
                        submit_button(__('Save settings', 'digitaldot-preferred-sources-for-google'));
                        ?>
                    </form>

                    <!-- Tarjeta de Registro de Diagnóstico -->
                    <div class="ddgps-admin-card ddgps-diagnostic-card">
                        <?php 
                        $options = ddgps_get_options();
                        $is_log_enabled = !empty($options['debug_log_enabled']); 
                        ?>
                        <div class="ddgps-diagnostic-header">
                            <div class="ddgps-diagnostic-title-area">
                                <div class="ddgps-title-with-status">
                                    <h3><?php esc_html_e('Live diagnostic log', 'digitaldot-preferred-sources-for-google'); ?></h3>
                                    <span id="ddgps-log-status-badge" class="ddgps-status-badge <?php echo $is_log_enabled ? 'ddgps-status--active' : 'ddgps-status--inactive'; ?>">
                                        <?php echo $is_log_enabled ? esc_html__('● Enabled', 'digitaldot-preferred-sources-for-google') : esc_html__('○ Disabled', 'digitaldot-preferred-sources-for-google'); ?>
                                    </span>
                                </div>
                                <p class="description">
                                    <?php esc_html_e('Shows what happens on a visit and why the button is displayed or skipped.', 'digitaldot-preferred-sources-for-google'); ?>
                                </p>
                            </div>
                            <div class="ddgps-diagnostic-actions">
                                <button type="button" class="button <?php echo $is_log_enabled ? 'button-secondary' : 'button-primary'; ?>" id="ddgps-toggle-log-btn" data-enabled="<?php echo $is_log_enabled ? '1' : '0'; ?>">
                                    <?php echo $is_log_enabled ? esc_html__('Disable log', 'digitaldot-preferred-sources-for-google') : esc_html__('Enable log', 'digitaldot-preferred-sources-for-google'); ?>
                                </button>
                                <button type="button" class="button button-secondary" id="ddgps-clear-logs-btn">
                                    <?php esc_html_e('Clear log', 'digitaldot-preferred-sources-for-google'); ?>
                                </button>
                            </div>
                        </div>

                        <div class="ddgps-diagnostic-body">
                            <?php
                            $logs = ddgps_get_logs();
                            if (empty($logs)) {
                                $formatted_log = __('[The log is empty. Visit a post on your site to record a diagnostic check.]', 'digitaldot-preferred-sources-for-google');
                            } else {
                                $lines = array();
                                foreach ($logs as $log_entry) {
                                    $lines[] = sprintf(
                                        '[%s] [%s] %s',
                                        $log_entry['time'],
                                        $log_entry['level'],
                                        $log_entry['message']
                                    );
                                }
                                $formatted_log = implode("\n", array_reverse($lines));
                            }
                            ?>
                            <textarea id="ddgps-diagnostic-log-view" class="large-text code ddgps-log-textarea ddgps-admin-inline-9" rows="10" readonly spellcheck="false"><?php echo esc_textarea($formatted_log); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Columna Lateral (Sidebar) -->
                <div class="ddgps-admin-sidebar">
                    <!-- Tarjeta de Shortcode -->
                    <div class="ddgps-admin-card ddgps-sidebar-card">
                        <h3><?php esc_html_e('Using the shortcode', 'digitaldot-preferred-sources-for-google'); ?></h3>
                        <p><?php esc_html_e('Place the button in a post, page, widget or page builder using:', 'digitaldot-preferred-sources-for-google'); ?></p>
                        
                        <div class="ddgps-code-box">
                            <code id="ddgps-shortcode-text">[ddgps_preferred_source]</code>
                            <button type="button" class="button button-small" id="ddgps-copy-shortcode"><?php esc_html_e('Copy', 'digitaldot-preferred-sources-for-google'); ?></button>
                        </div>

                        <h4 class="ddgps-sidebar-subtitle"><?php esc_html_e('Optional parameters:', 'digitaldot-preferred-sources-for-google'); ?></h4>
                        <ul class="ddgps-params-list">
                            <li><code>theme="dark"</code> <?php esc_html_e('or', 'digitaldot-preferred-sources-for-google'); ?> <code>theme="light"</code></li>
                            <li><code>align="center"</code> <?php esc_html_e('or', 'digitaldot-preferred-sources-for-google'); ?> <code>left</code>, <code>right</code></li>
                            <li><code>lang="es"</code></li>
                            <li><code>cta="Your custom text"</code></li>
                            <li><code>show_cta="no"</code></li>
                            <li><code>button_text="..."</code> (<?php esc_html_e('Custom mode', 'digitaldot-preferred-sources-for-google'); ?>)</li>
                        </ul>
                        <p class="description ddgps-admin-inline-10">
                            <?php esc_html_e('Note: The button mode (official or custom) is configured globally in Appearance for the entire site.', 'digitaldot-preferred-sources-for-google'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Encabezado común para las pantallas del plugin.
     */
    private function render_page_title($section) {
        ?>
        <h1 class="ddgps-main-title">
            <span class="ddgps-brand-prefix">digitalDot</span>
            <span class="ddgps-title-separator">—</span>
            <span class="ddgps-title-text"><?php esc_html_e('Google Preferred Sources', 'digitaldot-preferred-sources-for-google'); ?>: <?php echo esc_html($section); ?></span>
        </h1>
        <?php
    }

    /**
     * Renderizar las estadísticas existentes en su propia pantalla.
     */
    public function render_stats_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $stats = ddgps_get_stats();
        $total_clicks = isset($stats['total']) ? (int) $stats['total'] : 0;
        $posts_sorted = isset($stats['posts']) && is_array($stats['posts'])
            ? array_filter($stats['posts'], 'is_array')
            : array();

        uasort($posts_sorted, function($a, $b) {
            $ca = isset($a['clicks']) ? (int) $a['clicks'] : 0;
            $cb = isset($b['clicks']) ? (int) $b['clicks'] : 0;
            return $cb <=> $ca;
        });
        ?>
        <div class="wrap ddgps-admin-wrap">
            <?php $this->render_page_title(__('Click statistics', 'digitaldot-preferred-sources-for-google')); ?>

            <div class="ddgps-admin-card ddgps-stats-summary">
                <h2><?php esc_html_e('Total recorded clicks', 'digitaldot-preferred-sources-for-google'); ?></h2>
                <p class="ddgps-stats-count"><?php echo esc_html(number_format_i18n($total_clicks)); ?></p>
                <p class="description"><?php esc_html_e('Accumulated clicks on the Preferred Sources button. These are not confirmed additions as a preferred source on Google.', 'digitaldot-preferred-sources-for-google'); ?></p>
            </div>

            <div class="ddgps-admin-card ddgps-stats-card">
                <p class="description"><?php echo !empty(ddgps_get_options()['local_click_tracking']) ? esc_html__('Local click statistics are enabled.', 'digitaldot-preferred-sources-for-google') : esc_html__('Local click statistics are disabled. Existing counts remain visible.', 'digitaldot-preferred-sources-for-google'); ?></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="ddgps_reset_stats" />
                    <?php wp_nonce_field('ddgps_reset_stats'); ?>
                    <p class="description"><?php esc_html_e('This permanently deletes all local click counts.', 'digitaldot-preferred-sources-for-google'); ?></p>
                    <button type="submit" name="ddgps_reset_confirm" value="1" class="button button-secondary"><?php esc_html_e('Reset click statistics', 'digitaldot-preferred-sources-for-google'); ?></button>
                </form>
                <h2><?php esc_html_e('Clicks by content', 'digitaldot-preferred-sources-for-google'); ?></h2>
                <?php if (empty($posts_sorted)) : ?>
                    <p class="description ddgps-no-stats">
                        <?php esc_html_e('No post clicks have been recorded yet.', 'digitaldot-preferred-sources-for-google'); ?>
                    </p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('Content sorted by click count, highest first. All retained records (up to 200 items) are displayed; the lifetime total may include clicks on other content.', 'digitaldot-preferred-sources-for-google'); ?></p>
                    <div class="ddgps-stats-list-wrap">
                        <table class="widefat striped ddgps-stats-table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e('Article / Post', 'digitaldot-preferred-sources-for-google'); ?></th>
                                    <th scope="col" class="ddgps-stats-clicks"><?php esc_html_e('Clicks', 'digitaldot-preferred-sources-for-google'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($posts_sorted as $pid => $pdata) :
                                    /* translators: %d: post ID. */
                                    $fallback_title = sprintf(__('Post #%d', 'digitaldot-preferred-sources-for-google'), (int) $pid);
                                    $title = !empty($pdata['title']) ? $pdata['title'] : ('general' === $pid ? __('Home / General', 'digitaldot-preferred-sources-for-google') : $fallback_title);
                                    $url = !empty($pdata['url']) ? $pdata['url'] : '';
                                    $clicks = isset($pdata['clicks']) ? (int) $pdata['clicks'] : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($url)) : ?>
                                                <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">
                                                    <?php echo esc_html($title); ?>
                                                </a>
                                            <?php else : ?>
                                                <span><?php echo esc_html($title); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="ddgps-stats-clicks"><?php echo esc_html(number_format_i18n($clicks)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
