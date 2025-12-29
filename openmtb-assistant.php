<?php
/*
Plugin Name: OpenMTB Assistant v2
Description: AI-powered agentic assistant for WordPress — content, maps, markers, NextGEN, SEO, and more.
Version: 5.0.1-rc8
Author: Cardi B (MTB)
*/

if (!defined('ABSPATH')) {
    exit;
}

define('OMTB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('OMTB_PLUGIN_URL', plugin_dir_url(__FILE__));

// Silence Performance Lab server-timing header noise in logs.
add_filter('perflab_server_timing_enabled', '__return_false');

// Category registry (activity colors/gradients/icons)
$cat_registry = OMTB_PLUGIN_DIR . 'includes/category-registry.php';
if (file_exists($cat_registry)) {
    require_once $cat_registry;
}
$rest_routes = OMTB_PLUGIN_DIR . 'includes/rest-routes.php';
if (file_exists($rest_routes)) {
    require_once $rest_routes;
}
$mtbphoto = OMTB_PLUGIN_DIR . 'includes/mtbphoto.php';
if (file_exists($mtbphoto)) {
    require_once $mtbphoto;
}
$preview_helpers = OMTB_PLUGIN_DIR . 'includes/preview-helpers.php';
if (file_exists($preview_helpers)) {
    require_once $preview_helpers;
}
$shortcode_v2 = OMTB_PLUGIN_DIR . 'includes/shortcode-map-v2.php';
if (file_exists($shortcode_v2)) {
    require_once $shortcode_v2;
}

// Admin-only includes (settings page)
if (is_admin()) {
    // Only pre-load settings (registers hooks); other admin pages are loaded lazily in submenu callbacks
    $settings_file = OMTB_PLUGIN_DIR . 'admin/settings-page.php';
    if (file_exists($settings_file)) {
        require_once $settings_file;
    }
}

// Breakdance custom element registration (Gallery)
add_action('breakdance_loaded', function () {
    $element_dir = OMTB_PLUGIN_DIR . 'breakdance-elements/OMTB_Gallery/element.php';
    if (file_exists($element_dir)) {
        require_once $element_dir;
    }
});

/**
 * AJAX runner for quick actions (chat buttons).
 */
add_action('wp_ajax_omtb_run_action', function () {
    check_ajax_referer('omtb_nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized']);
    }
    $action = sanitize_text_field($_POST['action_id'] ?? '');
    $post_ids = isset($_POST['post_ids']) ? array_map('intval', (array) $_POST['post_ids']) : [];

    if ($action === 'replace_emdash') {
        $result = omtb_run_content_action_full([
            'action'     => 'replace_emdash',
            'post_types' => ['post','page'],
            'batch_size' => 50,
            'dry_run'    => false,
            'post_ids'   => $post_ids,
            'run_id'     => 'qa_dash_' . time(),
        ]);
    } elseif ($action === 'remove_gallery') {
        $result = omtb_run_content_action_full([
            'action'     => 'remove_gallery',
            'post_types' => ['post','page'],
            'batch_size' => 50,
            'dry_run'    => false,
            'post_ids'   => $post_ids,
            'run_id'     => 'qa_gallery_' . time(),
        ]);
    } elseif ($action === 'find_replace') {
        $find = isset($_POST['find']) ? (string) $_POST['find'] : '';
        $replace = isset($_POST['replace']) ? (string) $_POST['replace'] : '';
        if ($find === '') {
            wp_send_json_error(['error' => 'Find text is required.']);
        }
        $result = omtb_run_content_action_full([
            'action'     => 'find_replace',
            'post_types' => ['post','page'],
            'batch_size' => 50,
            'dry_run'    => false,
            'post_ids'   => $post_ids,
            'find'       => $find,
            'replace'    => $replace,
            'run_id'     => 'qa_find_' . time(),
        ]);
    } elseif ($action === 'remove_startend_all_routes') {
        global $wpdb;
        $routes_table = omtb_routes_table_name();
        $routes = $wpdb->get_results("SELECT id, attachment_id FROM {$routes_table} LIMIT 1000");
        $changed = 0;
        if ($routes) {
            foreach ($routes as $r) {
                $wpdb->update($routes_table, [
                    'start_lat' => null,
                    'start_lng' => null,
                    'end_lat'   => null,
                    'end_lng'   => null,
                ], ['id' => (int) $r->id]);
                if ($r->attachment_id) {
                    delete_post_meta((int) $r->attachment_id, '_omtb_gpx_start');
                    delete_post_meta((int) $r->attachment_id, '_omtb_gpx_end');
                }
                $changed++;
            }
        }
        $result = [
            'message' => sprintf('Cleared start/end on %d routes', $changed),
            'log_path' => '',
        ];
    } elseif ($action === 'rebuild_all_previews') {
        // Queue a background flag; the admin route page already supports inline rebuild per route.
        // Keep this lightweight to avoid massive synchronous work.
        update_option('omtb_rebuild_all_previews', time());
        $result = [
          'message' => 'Rebuild-all flag set; run the bulk rebuild from Routes page.',
          'log_path' => '',
        ];
    } else {
        wp_send_json_error(['error' => 'Unknown action']);
    }

    if (is_wp_error($result)) {
        wp_send_json_error(['error' => $result->get_error_message()]);
    }
    wp_send_json_success([
        'message'  => $result['message'] ?? 'Done.',
        'log_path' => $result['log_path'] ?? '',
        'done'     => true,
    ]);
});

/**
 * 1️⃣ Enqueue Assets
 */
add_action('admin_enqueue_scripts', function ($hook) {
    $css_ver = file_exists(OMTB_PLUGIN_DIR . 'admin/assets/floating-chat.css') ? filemtime(OMTB_PLUGIN_DIR . 'admin/assets/floating-chat.css') : '2.1.1';
    $js_ver  = file_exists(OMTB_PLUGIN_DIR . 'admin/assets/floating-chat.js') ? filemtime(OMTB_PLUGIN_DIR . 'admin/assets/floating-chat.js') : '2.1.1';
    // Ensure draggable/resizable for floating chat
    wp_enqueue_script('jquery-ui-draggable');
    wp_enqueue_script('jquery-ui-resizable');
    wp_enqueue_script('jquery-ui-sortable');

    $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
    $is_openmtb_page = $page && strpos($page, 'openmtb-assistant') === 0;

    // Brand tokens + component layers (Part 21/22)
    $token_base = OMTB_PLUGIN_DIR . 'assets/css/';
    if (file_exists($token_base . 'tokens.css')) {
        wp_enqueue_style('omtb-tokens', OMTB_PLUGIN_URL . 'assets/css/tokens.css', [], filemtime($token_base . 'tokens.css'));
    }
    if (file_exists($token_base . 'components/base.css')) {
        wp_enqueue_style('omtb-components-base', OMTB_PLUGIN_URL . 'assets/css/components/base.css', ['omtb-tokens'], filemtime($token_base . 'components/base.css'));
    }
    if (file_exists($token_base . 'components/buttons.css')) {
        wp_enqueue_style('omtb-components-buttons', OMTB_PLUGIN_URL . 'assets/css/components/buttons.css', ['omtb-components-base'], filemtime($token_base . 'components/buttons.css'));
    }
    if (file_exists($token_base . 'components/pills.css')) {
        wp_enqueue_style('omtb-components-pills', OMTB_PLUGIN_URL . 'assets/css/components/pills.css', ['omtb-components-base'], filemtime($token_base . 'components/pills.css'));
    }
    if (file_exists($token_base . 'components/cards.css')) {
        wp_enqueue_style('omtb-components-cards', OMTB_PLUGIN_URL . 'assets/css/components/cards.css', ['omtb-components-base'], filemtime($token_base . 'components/cards.css'));
    }
    if (file_exists($token_base . 'admin/table.css')) {
        wp_enqueue_style('omtb-admin-table', OMTB_PLUGIN_URL . 'assets/css/admin/table.css', ['omtb-components-base'], filemtime($token_base . 'admin/table.css'));
    }
    if (file_exists($token_base . 'admin/routes.css')) {
        wp_enqueue_style('omtb-admin-routes-css', OMTB_PLUGIN_URL . 'assets/css/admin/routes.css', ['omtb-components-base'], filemtime($token_base . 'admin/routes.css'));
    }
    if (file_exists($token_base . 'admin/routes.css')) {
        wp_enqueue_style('omtb-admin-markers-css', OMTB_PLUGIN_URL . 'assets/css/admin/routes.css', ['omtb-components-base'], filemtime($token_base . 'admin/routes.css'));
    }

    // Admin theme/glass styling
    wp_enqueue_style('omtb-admin-theme', OMTB_PLUGIN_URL . 'admin/assets/admin-theme.css');

    // Floating chat (always load; we will suppress duplicates via CSS/JS)
    wp_enqueue_style('omtb-floating-chat', OMTB_PLUGIN_URL . 'admin/assets/floating-chat.css', [], $css_ver);
    wp_enqueue_script('omtb-floating-chat', OMTB_PLUGIN_URL . 'admin/assets/floating-chat.js', ['jquery'], $js_ver, true);

    wp_localize_script('omtb-floating-chat', 'omtb_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('omtb_nonce'),
        'admin_url' => admin_url(),
    ]);

    // Fallback bootstrap if the main JS fails or is blocked
    $inline = <<<JS
    (function() {
      function ensureChat() {
        if (window.omtbBootstrapped) return;
        if (document.getElementById('omtb-assistant')) return;
        var c=document.createElement('div');
        c.id='omtb-assistant';
        c.style.position='fixed';
        c.style.right='24px';
        c.style.bottom='24px';
        c.style.zIndex='999999';
        c.style.display='flex';
        var toggle=document.createElement('button');
        toggle.id='omtb-toggle';
        toggle.innerText='Chat';
        toggle.style.padding='12px 16px';
        toggle.style.borderRadius='12px';
        toggle.style.border='1px solid #444';
        toggle.style.background='#111113';
        toggle.style.color='#fff';
        toggle.onclick=function(){
          window.location.reload();
        };
        c.appendChild(toggle);
        document.body.appendChild(c);
      }
      if (document.readyState === 'complete' || document.readyState === 'interactive') {
        setTimeout(ensureChat, 800);
      } else {
        document.addEventListener('DOMContentLoaded', function(){ setTimeout(ensureChat, 800); });
      }
    })();
    JS;
    wp_add_inline_script('omtb-floating-chat', $inline);

    $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
    if (!defined('OMTB_CACHE_BUST')) {
        define('OMTB_CACHE_BUST', date('YmdHis'));
    }
    if ($is_openmtb_page) {
        wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
        wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);
        // Map UI tokens
        if (file_exists($token_base . 'map/map-shell.css')) {
            wp_enqueue_style('omtb-map-shell', OMTB_PLUGIN_URL . 'assets/css/map/map-shell.css', ['omtb-components-base'], OMTB_CACHE_BUST);
        }
        if (file_exists($token_base . 'map/map-ui.css')) {
            wp_enqueue_style('omtb-map-ui', OMTB_PLUGIN_URL . 'assets/css/map/map-ui.css', ['omtb-components-base'], OMTB_CACHE_BUST);
        }
        // Map JS modules scaffold
        $js_base = OMTB_PLUGIN_DIR . 'assets/js/';
        $map_scripts = [
            'map-core.js'      => ['leaflet'],
            'map-gpx.js'       => ['omtb-map-core.js'],
            'map-clusters.js'  => ['omtb-map-core.js'],
            'map-markers.js'   => ['omtb-map-core.js'],
            'map-elevation.js' => ['omtb-map-core.js'],
            'map-ui.js'        => ['omtb-map-core.js'],
            'map-app.js'       => ['omtb-map-core.js', 'omtb-map-gpx.js', 'omtb-map-markers.js', 'omtb-map-clusters.js'],
        ];
        foreach ($map_scripts as $file => $deps) {
            $path = $js_base . $file;
            if (!file_exists($path)) {
                continue;
            }
            $handle = 'omtb-' . $file;
            wp_enqueue_script($handle, OMTB_PLUGIN_URL . 'assets/js/' . $file, $deps, OMTB_CACHE_BUST, true);
        }
    }
    if ($page === 'openmtb-assistant') {
        wp_enqueue_script('leaflet-heat', 'https://unpkg.com/leaflet.heat/dist/leaflet-heat.js', ['leaflet'], '0.2.0', true);
        wp_enqueue_script('omtb-heatmap', OMTB_PLUGIN_URL . 'admin/assets/dashboard-heatmap.js', ['leaflet'], filemtime(OMTB_PLUGIN_DIR . 'admin/assets/dashboard-heatmap.js'), true);
        wp_localize_script('omtb-heatmap', 'omtbHeatmap', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('omtb_heatmap'),
        ]);
    }
    if ($page === 'openmtb-assistant-routes') {
        wp_enqueue_script('omtb-route-history', OMTB_PLUGIN_URL . 'admin/assets/route-history.js', ['jquery'], filemtime(OMTB_PLUGIN_DIR . 'admin/assets/route-history.js'), true);
        wp_localize_script('omtb-route-history', 'omtbRouteHistory', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('omtb_route_history'),
            'dup_nonce' => wp_create_nonce('omtb_route_dedupe_check'),
        ]);
        wp_enqueue_script('omtb-route-upload-dedupe', OMTB_PLUGIN_URL . 'admin/assets/route-upload-dedupe.js', ['jquery'], filemtime(OMTB_PLUGIN_DIR . 'admin/assets/route-upload-dedupe.js'), true);
    }
    if ($page === 'openmtb-assistant-content-actions') {
        wp_enqueue_script('omtb-content-actions', OMTB_PLUGIN_URL . 'admin/assets/content-actions.js', ['jquery'], filemtime(OMTB_PLUGIN_DIR . 'admin/assets/content-actions.js'), true);
        wp_localize_script('omtb-content-actions', 'omtbContentActions', [
            'restUrl' => rest_url('openmtb/v1/content-action/run'),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
    }

    // Gutenberg inline assist menu (adds items to More Menu)
    if ($hook === 'post.php' || $hook === 'post-new.php') {
        wp_enqueue_script('omtb-assist-gutenberg', OMTB_PLUGIN_URL . 'admin/assets/assistant-gutenberg.js', ['wp-plugins','wp-edit-post','wp-element','wp-data','wp-blocks'], filemtime(OMTB_PLUGIN_DIR . 'admin/assets/assistant-gutenberg.js'), true);
        wp_localize_script('omtb-assist-gutenberg', 'omtbAssistGutenberg', [
            'restUrl' => rest_url('openmtb/v1/content-action/run'),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
    }

    // Breakdance builder assist (admin bar actions, no overlay)
    if (isset($_GET['breakdance']) && $_GET['breakdance'] === 'builder' && isset($_GET['id'])) {
        wp_enqueue_script('omtb-assist-breakdance', OMTB_PLUGIN_URL . 'admin/assets/assistant-breakdance.js', ['jquery'], filemtime(OMTB_PLUGIN_DIR . 'admin/assets/assistant-breakdance.js'), true);
        wp_localize_script('omtb-assist-breakdance', 'omtbAssistBD', [
            'restUrl' => rest_url('openmtb/v1/content-action/run'),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
    }

});

// Front-end chat disabled: only enqueue in admin (see admin_enqueue_scripts above)

/**
 * Render a minimal fallback container in the footer so the chat can never fully disappear.
 * The JS will reuse this container instead of injecting a duplicate.
 */
function omtb_render_fallback_chat_shell() {
    static $emitted = false;
    if ($emitted) return;
    $emitted = true;
    if (!is_admin()) {
        // Frontend: do nothing (hide bubble)
        return;
    }
    echo '<div id="omtb-assistant" class="omtb-minimized omtb-fallback-container" style="display:flex;position:fixed;right:24px;bottom:24px;z-index:999999;max-width:420px;background:rgba(0,0,0,0.5);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);border-radius:10px;">';
    echo '  <div id="omtb-window" style="display:none;"></div>';
    echo '  <button id="omtb-toggle" type="button" aria-label="Open assistant" style="padding:12px 16px;border-radius:12px;border:1px solid #2d2d34;background:#111113;color:#fff;cursor:pointer;">Chat</button>';
    echo '</div>';
}
add_action('admin_footer', 'omtb_render_fallback_chat_shell');

/**
 * Force full-bleed dark canvas and legible text for all OpenMTB admin pages.
 * Injected late via admin_head to override any theme/plugin CSS.
 */
add_action('admin_head', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || strpos($screen->id, 'openmtb-assistant') === false) {
        return;
    }
    ?>
    <style id="omtb-dark-force">
      /* Scope only OpenMTB admin pages */
      /* Scope only OpenMTB admin pages (both page-openmtb-assistant* and openmtb-assistant_page_*) */
      body.wp-admin[class*="page-openmtb-assistant"],
      body.wp-admin[class*="openmtb-assistant_page_"] {
        background: #0b1016 !important;
        color: #f8fafc !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] #wpwrap,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpwrap,
      body.wp-admin[class*="page-openmtb-assistant"] #wpcontent,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpcontent,
      body.wp-admin[class*="page-openmtb-assistant"] #wpbody,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpbody,
      body.wp-admin[class*="page-openmtb-assistant"] #wpbody-content,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpbody-content,
      body.wp-admin[class*="page-openmtb-assistant"] #screen-meta,
      body.wp-admin[class*="openmtb-assistant_page_"] #screen-meta,
      body.wp-admin[class*="page-openmtb-assistant"] #wpfooter,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpfooter {
        background: #0b1016 !important;
        color: #f8fafc !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] #wpcontent,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpcontent { padding: 0 !important; min-height: 100vh !important; }
      body.wp-admin[class*="page-openmtb-assistant"] #wpbody-content,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpbody-content { padding: 0 0 32px 0 !important; min-height: 100vh !important; }
      body.wp-admin[class*="page-openmtb-assistant"] #wpbody-content .wrap,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpbody-content .wrap {
        margin: 0 !important;
        max-width: none !important;
        width: 100% !important;
        padding: 16px 12px 28px !important;
        background: transparent !important;
        box-shadow: none !important;
        opacity: 1 !important;
      }

      /* Boxed shell, but full width */
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-scanner-shell,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-scanner-shell {
        background: #0c0c0e !important;
        border: 1px solid #1a1a20 !important;
        border-radius: 12px !important;
        padding: 20px 20px 28px !important;
        display: block !important;
        opacity: 1 !important;
        width: calc(100% - 32px) !important;
        max-width: none !important;
        box-sizing: border-box !important;
        box-shadow: 0 12px 30px rgba(0,0,0,0.25);
        margin-left: auto !important;
        margin-right: auto !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-panel,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-panel {
        background: #111114 !important;
        border: 1px solid #1e1f24 !important;
        display: block !important;
        opacity: 1 !important;
        border-radius: 12px !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field {
        background: #0e0e12 !important;
        border: 1px solid #22232a !important;
        display: block !important;
        opacity: 1 !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-form-grid,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-form-grid { display: grid !important; opacity: 1 !important; }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field label,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field label,
      body.wp-admin[class*="page-openmtb-assistant"] .wrap h1,
      body.wp-admin[class*="openmtb-assistant_page_"] .wrap h1,
      body.wp-admin[class*="page-openmtb-assistant"] .wrap h2,
      body.wp-admin[class*="openmtb-assistant_page_"] .wrap h2,
      body.wp-admin[class*="page-openmtb-assistant"] .wrap h3,
      body.wp-admin[class*="openmtb-assistant_page_"] .wrap h3,
      body.wp-admin[class*="page-openmtb-assistant"] .wrap h4,
      body.wp-admin[class*="openmtb-assistant_page_"] .wrap h4,
      body.wp-admin[class*="page-openmtb-assistant"] .wrap p,
      body.wp-admin[class*="openmtb-assistant_page_"] .wrap p,
      body.wp-admin[class*="page-openmtb-assistant"] .wrap .description,
      body.wp-admin[class*="openmtb-assistant_page_"] .wrap .description {
        color: #f3f4f6 !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field input,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field input,
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field textarea,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field textarea,
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field select,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field select,
      body.wp-admin[class*="page-openmtb-assistant"] input[type="text"],
      body.wp-admin[class*="openmtb-assistant_page_"] input[type="text"],
      body.wp-admin[class*="page-openmtb-assistant"] input[type="number"],
      body.wp-admin[class*="openmtb-assistant_page_"] input[type="number"],
      body.wp-admin[class*="page-openmtb-assistant"] textarea,
      body.wp-admin[class*="openmtb-assistant_page_"] textarea,
      body.wp-admin[class*="page-openmtb-assistant"] select,
      body.wp-admin[class*="openmtb-assistant_page_"] select {
        background: #0f0f12 !important;
        border: 1px solid #2a2b31 !important;
        color: #e7e7ea !important;
        outline: none !important;
        box-shadow: none !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field input::placeholder,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field input::placeholder,
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field textarea::placeholder,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field textarea::placeholder,
      body.wp-admin[class*="page-openmtb-assistant"] input::placeholder,
      body.wp-admin[class*="openmtb-assistant_page_"] input::placeholder,
      body.wp-admin[class*="page-openmtb-assistant"] textarea::placeholder,
      body.wp-admin[class*="openmtb-assistant_page_"] textarea::placeholder { color: #cbd5e1 !important; }
      body.wp-admin[class*="page-openmtb-assistant"] table.widefat,
      body.wp-admin[class*="openmtb-assistant_page_"] table.widefat,
      body.wp-admin[class*="page-openmtb-assistant"] table.form-table,
      body.wp-admin[class*="openmtb-assistant_page_"] table.form-table {
        background: #0e0e11 !important;
        color: #e7e7ea !important;
        border-color: #1b1c22 !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] table.widefat th,
      body.wp-admin[class*="openmtb-assistant_page_"] table.widefat th,
      body.wp-admin[class*="page-openmtb-assistant"] table.form-table th,
      body.wp-admin[class*="openmtb-assistant_page_"] table.form-table th {
        background: #111116 !important;
        color: #e7e7ea !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] table.widefat td,
      body.wp-admin[class*="openmtb-assistant_page_"] table.widefat td,
      body.wp-admin[class*="page-openmtb-assistant"] table.form-table td,
      body.wp-admin[class*="openmtb-assistant_page_"] table.form-table td {
        background: #0e0e11 !important;
        color: #e7e7ea !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .tablenav,
      body.wp-admin[class*="openmtb-assistant_page_"] .tablenav,
      body.wp-admin[class*="page-openmtb-assistant"] .tablenav-pages,
      body.wp-admin[class*="openmtb-assistant_page_"] .tablenav-pages,
      body.wp-admin[class*="page-openmtb-assistant"] .subsubsub,
      body.wp-admin[class*="openmtb-assistant_page_"] .subsubsub {
        background: #0b1016 !important;
        color: #f8fafc !important;
        border-color: rgba(255,255,255,0.12) !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .notice,
      body.wp-admin[class*="openmtb-assistant_page_"] .notice,
      body.wp-admin[class*="page-openmtb-assistant"] .updated,
      body.wp-admin[class*="openmtb-assistant_page_"] .updated,
      body.wp-admin[class*="page-openmtb-assistant"] .error,
      body.wp-admin[class*="openmtb-assistant_page_"] .error {
        background: rgba(255,255,255,0.06) !important;
        border-color: rgba(255,255,255,0.14) !important;
        color: #f8fafc !important;
      }

      /* Buttons/links */
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-scanner .button,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-scanner .button,
      body.wp-admin[class*="page-openmtb-assistant"] .button,
      body.wp-admin[class*="openmtb-assistant_page_"] .button {
        background: #161a21 !important;
        color: #e6e7ea !important;
        border: 1px solid #262c38 !important;
        font-weight: 700 !important;
        box-shadow: none !important;
        outline: none !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-scanner .button-primary,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-scanner .button-primary,
      body.wp-admin[class*="page-openmtb-assistant"] .button-primary,
      body.wp-admin[class*="openmtb-assistant_page_"] .button-primary {
        background: #1f2937 !important;
        color: #f8fafc !important;
        border: 1px solid #f97316 !important;
        font-weight: 800 !important;
        box-shadow: none !important;
        transition: background 0.12s ease, color 0.12s ease, border-color 0.12s ease !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-scanner .button-primary:hover,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-scanner .button-primary:hover,
      body.wp-admin[class*="page-openmtb-assistant"] .button-primary:hover,
      body.wp-admin[class*="openmtb-assistant_page_"] .button-primary:hover {
        background: #f97316 !important;
        color: #0b111b !important;
        border-color: #f97316 !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-scanner .button:focus,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-scanner .button:focus,
      body.wp-admin[class*="page-openmtb-assistant"] .button:focus,
      body.wp-admin[class*="openmtb-assistant_page_"] .button:focus {
        box-shadow: 0 0 0 1px #f97316 inset !important;
        border-color: #f97316 !important;
      }
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field input:focus,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field input:focus,
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field textarea:focus,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field textarea:focus,
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-field select:focus,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-field select:focus {
        border-color: #f97316 !important;
        box-shadow: 0 0 0 1px #f97316 inset !important;
      }
      /* Keep global admin links untouched; only tint links inside our container */
      body.wp-admin[class*="page-openmtb-assistant"] .omtb-scanner a,
      body.wp-admin[class*="openmtb-assistant_page_"] .omtb-scanner a { color: #f97316 !important; }

      /* Footer and clears */
      body.wp-admin[class*="page-openmtb-assistant"] #wpfooter,
      body.wp-admin[class*="openmtb-assistant_page_"] #wpfooter,
      body.wp-admin[class*="page-openmtb-assistant"] #footer-left,
      body.wp-admin[class*="openmtb-assistant_page_"] #footer-left,
      body.wp-admin[class*="page-openmtb-assistant"] #footer-upgrade,
      body.wp-admin[class*="openmtb-assistant_page_"] #footer-upgrade { color: #cbd5e1 !important; background: #0b1016 !important; }
      body.wp-admin[class*="page-openmtb-assistant"] .clear,
      body.wp-admin[class*="openmtb-assistant_page_"] .clear { background: #0b1016 !important; }
    </style>
    <?php
});

// Admin list UX tweaks: posts table (avoid vertical wrapping, allow horizontal scroll)
add_action('admin_head', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->id !== 'edit-post') {
        return;
    }
    ?>
    <style id="omtb-posts-table-ux">
      /* Allow horizontal scroll instead of wrapping headers/IDs */
      .wp-admin.edit-php .wrap .wp-list-table {
        display: block;
        overflow-x: auto;
        white-space: nowrap;
      }
      .wp-admin.edit-php .wrap .wp-list-table th,
      .wp-admin.edit-php .wrap .wp-list-table td {
        white-space: nowrap;
        vertical-align: middle;
      }
      /* Keep title readable but not stacked */
      .wp-admin.edit-php .wrap .wp-list-table .column-title {
        white-space: normal;
      }
      .wp-admin.edit-php .wrap .wp-list-table .column-title .row-title {
        display: inline-block;
        max-width: 320px;
        white-space: normal;
        overflow: hidden;
        text-overflow: ellipsis;
      }
    </style>
    <?php
});

/**
 * Frontend: simple gallery shortcode for posts using _omtb_gallery_ids.
 * Usage: [omtb_gallery id="123" columns="3" lightbox="1"]
 */
function omtb_get_post_gallery_ids(int $post_id): array {
    $ids = get_post_meta($post_id, '_omtb_gallery_ids', true);
    if (!is_array($ids)) return [];
    return array_values(array_filter(array_map('intval', $ids)));
}

function omtb_gallery_shortcode($atts = []) {
    $atts = shortcode_atts([
        'id' => 0,
        'columns' => 3,
        'lightbox' => '1',
        'title' => '',
        'caption' => '',
    ], $atts, 'omtb_gallery');
    $post_id = intval($atts['id']);
    if (!$post_id && is_singular()) {
        $post_id = get_the_ID();
    }
    if (!$post_id) return '';

    $ids = omtb_get_post_gallery_ids($post_id);
    if (empty($ids)) return '';
    $cols = max(1, min(6, intval($atts['columns'])));
    $use_lightbox = $atts['lightbox'] === '1' || $atts['lightbox'] === 'true';

    ob_start();
    ?>
    <div class="omtb-gallery omtb-cols-<?php echo esc_attr($cols); ?>">
      <?php foreach ($ids as $aid):
        $thumb = wp_get_attachment_image_src($aid, 'medium');
        $full  = wp_get_attachment_image_src($aid, 'large');
        if (!$thumb) continue;
        $alt   = get_post_meta($aid, '_wp_attachment_image_alt', true);
        $purch = get_post_meta($aid, '_omtbphoto_purchasable', true) ? '1' : '0';
        $product = (int) get_post_meta($aid, '_omtbphoto_product_id', true);
        $buy_url = $product ? add_query_arg('add-to-cart', $product, get_permalink($product)) : '';
        $caption = get_post_field('post_excerpt', $aid) ?: '';
      ?>
        <figure class="omtb-gallery-item">
          <a href="<?php echo esc_url($full ? $full[0] : $thumb[0]); ?>"
             <?php echo $use_lightbox ? 'data-omtb-lightbox="1"' : ''; ?>
             data-attachment-id="<?php echo esc_attr($aid); ?>"
             data-purchasable="<?php echo esc_attr($purch); ?>"
             data-product-id="<?php echo esc_attr($product); ?>"
             data-buy-url="<?php echo esc_url($buy_url); ?>"
             data-caption="<?php echo esc_attr($caption); ?>"
             >
            <img src="<?php echo esc_url($thumb[0]); ?>" alt="<?php echo esc_attr($alt); ?>" loading="lazy" />
          </a>
        </figure>
      <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('omtb_gallery', 'omtb_gallery_shortcode');

// Minimal frontend styles for the gallery
add_action('wp_enqueue_scripts', function () {
    $js_path = OMTB_PLUGIN_DIR . 'assets/js/mtbphoto-lightbox.js';
    if (file_exists($js_path)) {
        wp_enqueue_script('omtb-photo-lightbox', OMTB_PLUGIN_URL . 'assets/js/mtbphoto-lightbox.js', [], filemtime($js_path), true);
    }
    wp_register_style('omtb-gallery-inline', false);
    wp_enqueue_style('omtb-gallery-inline');
    $css = <<<CSS
.omtb-gallery { display: grid; gap: 12px; margin: 12px 0; }
.omtb-gallery img { width: 100%; height: auto; display: block; border-radius: 6px; }
.omtb-gallery-item a { display: block; }
.omtb-gallery.omtb-cols-1 { grid-template-columns: repeat(1, minmax(0,1fr)); }
.omtb-gallery.omtb-cols-2 { grid-template-columns: repeat(2, minmax(0,1fr)); }
.omtb-gallery.omtb-cols-3 { grid-template-columns: repeat(3, minmax(0,1fr)); }
.omtb-gallery.omtb-cols-4 { grid-template-columns: repeat(4, minmax(0,1fr)); }
.omtb-gallery.omtb-cols-5 { grid-template-columns: repeat(5, minmax(0,1fr)); }
.omtb-gallery.omtb-cols-6 { grid-template-columns: repeat(6, minmax(0,1fr)); }
@media (max-width: 768px) {
  .omtb-gallery.omtb-cols-4, .omtb-gallery.omtb-cols-5, .omtb-gallery.omtb-cols-6 { grid-template-columns: repeat(3, minmax(0,1fr)); }
  .omtb-gallery.omtb-cols-3 { grid-template-columns: repeat(2, minmax(0,1fr)); }
}
@media (max-width: 520px) {
  .omtb-gallery { grid-template-columns: repeat(2, minmax(0,1fr)); }
  .omtb-gallery.omtb-cols-1 { grid-template-columns: repeat(1, minmax(0,1fr)); }
}
.omtbphoto-lightbox { position: fixed; inset: 0; z-index: 9999; display: none; }
.omtbphoto-lightbox.is-open { display: block; }
.omtbphoto-lightbox__backdrop { position: absolute; inset: 0; background: rgba(0,0,0,0.7); backdrop-filter: blur(2px); }
.omtbphoto-lightbox__frame { position: relative; margin: 4vh auto; max-width: 960px; min-height: 320px; background: #0f172a; border-radius: 12px; overflow: hidden; box-shadow: 0 18px 60px rgba(0,0,0,0.35); padding: 16px; }
.omtbphoto-lightbox__imgwrap { text-align: center; }
.omtbphoto-lightbox__imgwrap img { max-width: 100%; max-height: 62vh; border-radius: 10px; object-fit: contain; background: #0b1224; }
.omtbphoto-lightbox__caption { margin-top: 10px; color: #e5e7eb; font-size: 15px; line-height: 1.5; }
.omtbphoto-lightbox__actions { margin-top: 12px; display: flex; gap: 10px; align-items: center; }
.omtbphoto-lightbox__close { position: absolute; top: 10px; right: 12px; background: rgba(255,255,255,0.08); color: #fff; border: none; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; font-size: 18px; }
.omtbphoto-buy { background: #38bdf8; color: #0f172a; border-radius: 8px; padding: 8px 14px; text-decoration: none; font-weight: 600; }
.omtbphoto-buy:hover { background: #0ea5e9; }
CSS;
    wp_add_inline_style('omtb-gallery-inline', $css);
});

/**
 * Post editor meta box: manage gallery IDs and featured image hint.
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'omtb_gallery_box',
        'OpenMTB Gallery',
        function ($post) {
            $ids = omtb_get_post_gallery_ids($post->ID);
            wp_nonce_field('omtb_gallery_box', 'omtb_gallery_box_nonce');
            echo '<p>Manage gallery images for this post. Drag to reorder, click × to remove. These feed the [omtb_gallery] shortcode, map markers, and Breakdance element.</p>';
            echo '<input type="hidden" id="omtb_gallery_ids" name="omtb_gallery_ids" value="' . esc_attr(implode(',', $ids)) . '">';
            echo '<div id="omtb-gallery-sortable" style="display:flex;flex-wrap:wrap;gap:6px;min-height:10px;">';
            foreach ($ids as $aid) {
                $src = wp_get_attachment_image_src($aid, 'thumbnail');
                $thumb = $src ? esc_url($src[0]) : '';
                echo '<div class="omtb-gallery-chip" data-id="'.intval($aid).'" style="border:1px solid #ccc;border-radius:4px;padding:2px;display:flex;align-items:center;gap:4px;cursor:move;">';
                if ($thumb) {
                    echo '<img src="'.$thumb.'" style="width:60px;height:60px;object-fit:cover;border-radius:3px;">';
                }
                echo '<span>#'.intval($aid).'</span>';
                echo '<button type="button" class="button button-small omtb-remove-chip" aria-label="Remove" style="margin-left:4px;">×</button>';
                echo '</div>';
            }
            echo '</div>';
            echo '<p style="margin-top:8px;"><label>Add attachment ID: <input type="number" id="omtb-add-id" style="width:120px;"> <button type="button" class="button" id="omtb-add-id-btn">Add</button></label></p>';
            echo '<p><label><input type="checkbox" name="omtb_gallery_set_featured" value="1"> Set featured image to first item</label></p>';
            ?>
            <script>
            (function($){
              function syncIds() {
                var ids = [];
                $('#omtb-gallery-sortable .omtb-gallery-chip').each(function(){
                  ids.push($(this).data('id'));
                });
                $('#omtb_gallery_ids').val(ids.join(','));
              }
              $('#omtb-gallery-sortable').sortable({
                items: '.omtb-gallery-chip',
                update: syncIds
              });
              $('#omtb-gallery-sortable').on('click', '.omtb-remove-chip', function(){
                $(this).closest('.omtb-gallery-chip').remove();
                syncIds();
              });
              $('#omtb-add-id-btn').on('click', function(){
                var val = parseInt($('#omtb-add-id').val(), 10);
                if (!val) return;
                var chip = $('<div class="omtb-gallery-chip" data-id="'+val+'" style="border:1px solid #ccc;border-radius:4px;padding:2px;display:flex;align-items:center;gap:4px;cursor:move;"><span>#'+val+'</span><button type="button" class="button button-small omtb-remove-chip" aria-label="Remove" style="margin-left:4px;">×</button></div>');
                $('#omtb-gallery-sortable').append(chip);
                syncIds();
                $('#omtb-add-id').val('');
              });
              syncIds();
            })(jQuery);
            </script>
            <?php
        },
        'post',
        'side',
        'default'
    );
});

add_action('save_post', function ($post_id) {
    if (!isset($_POST['omtb_gallery_box_nonce']) || !wp_verify_nonce($_POST['omtb_gallery_box_nonce'], 'omtb_gallery_box')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    if (isset($_POST['omtb_gallery_ids'])) {
        $raw = sanitize_text_field(wp_unslash($_POST['omtb_gallery_ids']));
        $ids = array_values(array_filter(array_map('intval', array_map('trim', explode(',', $raw)))));
        update_post_meta($post_id, '_omtb_gallery_ids', $ids);
        if (!empty($_POST['omtb_gallery_set_featured']) && $ids) {
            update_post_meta($post_id, '_thumbnail_id', $ids[0]);
        }
    }
});

/**
 * 2️⃣ Admin Menu
 */
add_action('admin_menu', function () {
    $capability = 'manage_options';
    $slug = 'openmtb-assistant';
    if (!function_exists('omtb_render_dashboard_page')) {
        $dashboard_path = OMTB_PLUGIN_DIR . 'admin/dashboard-page.php';
        if (file_exists($dashboard_path)) {
            require_once $dashboard_path;
        }
    }

add_menu_page(
        'OpenMTB Assistant',
        'OpenMTB Assistant',
        $capability,
        $slug,
        'omtb_render_dashboard_page',
        'dashicons-buddicons-activity',
        3
    );

    add_submenu_page(
        $slug,
        'Settings',
        'Settings',
        $capability,
        'openmtb-assistant-settings',
        'omtb_render_settings_page'
    );

    add_submenu_page(
        $slug,
        'Knowledge Base',
        'Knowledge Base',
        $capability,
        'openmtb-assistant-kb',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/knowledge-base-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/knowledge-base-page.php';
            } else {
                echo '<h2>Knowledge Base</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Plugin Integrations',
        'Plugin Integrations',
        $capability,
        'openmtb-assistant-integrations',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/plugin-integration-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/plugin-integration-page.php';
            } else {
                echo '<h2>Plugin Integrations</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Shortcode Builder',
        'Shortcode Builder',
        $capability,
        'openmtb-assistant-shortcodes',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/shortcode-builder-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/shortcode-builder-page.php';
            } else {
                echo '<h2>Shortcode Builder</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Route Normalizer',
        'Route Normalizer',
        $capability,
        'openmtb-assistant-normalizer',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/routes-normalizer-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/routes-normalizer-page.php';
            } else {
                echo '<h2>Route Normalizer</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Transcripts',
        'Transcripts',
        $capability,
        'openmtb-assistant-transcripts',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/transcripts-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/transcripts-page.php';
            } else {
                echo '<h2>Transcripts</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Site Scanner',
        'Site Scanner',
        $capability,
        'openmtb-assistant-scanner',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/site-scanner-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/site-scanner-page.php';
            } else {
                echo '<h2>Site Scanner</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Content Actions',
        'Content Actions',
        $capability,
        'openmtb-assistant-content-actions',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/content-actions-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/content-actions-page.php';
                if (function_exists('omtb_render_content_actions_page')) {
                    omtb_render_content_actions_page();
                } else {
                    echo '<h2>Content Actions</h2><p>Renderer missing.</p>';
                }
            } else {
                echo '<h2>Content Actions</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        $slug,
        'Photo Backfill',
        'Photo Backfill',
        $capability,
        'openmtb-assistant-photo-backfill',
        function () {
            if (!current_user_can('manage_options')) {
                wp_die('Unauthorized', 403);
            }
            require_once OMTB_PLUGIN_DIR . 'includes/commands/command-registry.php';
            $registry = OMTB_Command_Registry::instance();
            $backfill = $registry->get('photo_backfill');
            $result = null;
            $error  = null;
            $scan_results = [];
            // Collect sample folders (top two segments) for convenience
            global $wpdb;
            $samples = $wpdb->get_col("
                SELECT DISTINCT SUBSTRING_INDEX(meta_value,'/',2) as path
                FROM {$wpdb->postmeta}
                WHERE meta_key = '_wp_attached_file'
                AND meta_value LIKE '%/%'
                ORDER BY path DESC
                LIMIT 30
            ");

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                check_admin_referer('omtb_photo_backfill');
                $limit = intval($_POST['limit'] ?? 50);
                if (isset($_POST['scan_backfill'])) {
                    if ($backfill) {
                        foreach ($samples as $s) {
                            try {
                                $scan_results[] = $backfill->run([
                                    'folder' => $s,
                                    'limit' => $limit,
                                    'mode' => 'dry-run',
                                ]);
                            } catch (Throwable $e) {
                                $scan_results[] = ['folder' => $s, 'error' => $e->getMessage()];
                            }
                        }
                    } else {
                        $error = 'Backfill command not available.';
                    }
                } else {
                    $folder = sanitize_text_field(wp_unslash($_POST['folder'] ?? ''));
                    $post_id = intval($_POST['post_id'] ?? 0);
                    $mode = sanitize_text_field($_POST['mode'] ?? 'apply');
                    try {
                        if ($backfill) {
                            $result = $backfill->run([
                                'folder' => $folder,
                                'post_id' => $post_id,
                                'limit' => $limit,
                                'mode' => $mode,
                            ]);
                        } else {
                            $error = 'Backfill command not available.';
                        }
                    } catch (Throwable $e) {
                        $error = $e->getMessage();
                    }
                }
            }

            echo '<div class="wrap"><h1>Photo Backfill</h1>';
            echo '<p>Map Lightroom/Meow folders to posts and set featured/gallery. Use dry-run to preview.</p>';
            if ($error) {
                echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
            } elseif ($result) {
                echo '<div class="notice notice-success"><pre>' . esc_html(print_r($result, true)) . '</pre></div>';
            }
            echo '<form method="post" style="max-width:720px;">';
            wp_nonce_field('omtb_photo_backfill');
            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row">Folder substring</th><td><input type="text" name="folder" style="width:100%;" placeholder="e.g., 2025/2503 Baldy Ski" /></td></tr>';
            echo '<tr><th scope="row">Post ID (optional)</th><td><input type="number" name="post_id" /></td></tr>';
            echo '<tr><th scope="row">Limit</th><td><input type="number" name="limit" value="50" min="1" max="200" /></td></tr>';
            echo '<tr><th scope="row">Mode</th><td><label><input type="radio" name="mode" value="apply" checked> Apply</label> &nbsp; <label><input type="radio" name="mode" value="dry-run"> Dry-run</label></td></tr>';
            echo '</tbody></table>';
            submit_button('Run Backfill');
            echo '</form>';

            if ($samples) {
                echo '<h2>Recent folders (click to copy)</h2><ul>';
                foreach ($samples as $s) {
                    $safe = esc_html($s);
                    echo '<li><code style="cursor:pointer;" onclick="navigator.clipboard.writeText(\''.$safe.'\'); alert(\'Copied folder: '.$safe.'\');">'.$safe.'</code></li>';
                }
                echo '</ul>';
            }

            echo '<h2>Scan recent folders (dry-run)</h2>';
            echo '<form method="post" style="margin-bottom:12px;">';
            wp_nonce_field('omtb_photo_backfill');
            echo '<input type="hidden" name="mode" value="dry-run">';
            echo '<label>Limit <input type="number" name="limit" value="50" min="1" max="200"></label> ';
            submit_button('Run dry-run on recent folders', 'secondary', 'scan_backfill', false);
            echo '</form>';

            if ($scan_results) {
                echo '<table class="widefat striped"><thead><tr><th>Folder</th><th>Suggested Post</th><th>Confidence</th><th>Attachments</th><th>Action</th></tr></thead><tbody>';
                foreach ($scan_results as $row) {
                    $folder = esc_html($row['folder'] ?? '');
                    $suggest = intval($row['suggested_post_id'] ?? 0);
                    $conf = isset($row['confidence']) ? round(floatval($row['confidence']) * 100) . '%' : '—';
                    $att = intval($row['attachments_found'] ?? 0);
                    $err = isset($row['error']) ? esc_html($row['error']) : '';
                    echo '<tr>';
                    echo '<td>'.$folder.($err ? '<br><span style="color:red;">'.$err.'</span>' : '').'</td>';
                    echo '<td>'.($suggest ? '<a href="'.esc_url(get_edit_post_link($suggest)).'">Post #'.$suggest.'</a>' : '—').'</td>';
                    echo '<td>'.$conf.'</td>';
                    echo '<td>'.$att.'</td>';
                    echo '<td>';
                    if (!$err && $suggest) {
                        echo '<form method="post" style="display:inline;">';
                        wp_nonce_field('omtb_photo_backfill');
                        echo '<input type="hidden" name="folder" value="'.esc_attr($row['folder']).'">';
                        echo '<input type="hidden" name="post_id" value="'.intval($suggest).'">';
                        echo '<input type="hidden" name="limit" value="50">';
                        echo '<input type="hidden" name="mode" value="apply">';
                        submit_button('Apply', 'primary', 'submit', false);
                        echo '</form>';
                    } else {
                        echo '—';
                    }
                    echo '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div>';
        }
    );

    // Treweler marker repair tool (bulk defaults)
    add_submenu_page(
        $slug,
        'Repair Treweler Markers',
        'Repair Treweler Markers',
        $capability,
        'openmtb-assistant-treweler-repair',
        function () {
            if (!current_user_can('manage_options')) {
                wp_die('Unauthorized', 403);
            }
            $ran = false;
            $result = null;
            if (isset($_POST['omtb_repair_treweler']) && check_admin_referer('omtb_repair_treweler_action')) {
                $ran = true;
                $result = omtb_repair_all_treweler_markers();
            }
            echo '<div class="wrap"><h1>Treweler Marker Repair</h1>';
            echo '<p>Scan all Treweler markers and fill missing defaults to stop renderer errors. Defaults: size 24, border width 3, color #f44336, border #ffffff, use_category_color close, border_use_category_color close.</p>';
            echo '<form method="post">';
            wp_nonce_field('omtb_repair_treweler_action');
            submit_button('Run Repair Now', 'primary', 'omtb_repair_treweler');
            echo '</form>';
            if ($ran && $result) {
                echo '<h2>Results</h2>';
                echo '<p>Markers scanned: <strong>' . intval($result['scanned']) . '</strong><br />';
                echo 'Markers repaired: <strong>' . intval($result['repaired']) . '</strong></p>';
            }
            echo '</div>';
        }
    );

});

// Hidden Route Preview page (dedicated view in new tab)
add_action('admin_menu', function () {
    $capability = 'manage_options';
    add_submenu_page(
        null, // hidden from menus
        'Route Preview',
        'Route Preview',
        $capability,
        'openmtb-assistant-route-preview',
        function () {
            $file = OMTB_PLUGIN_DIR . 'admin/route-preview-page.php';
            if (file_exists($file)) {
                include $file;
            } else {
                echo '<div class="wrap"><h1>Route Preview</h1><p>Page missing.</p></div>';
            }
        }
    );
});

// MTB Map top-level menu (Map, Routes, Markers only)
add_action('admin_menu', function () {
    $capability = 'manage_options';

    add_menu_page(
        'MTB Map',
        'MTB Map',
        $capability,
        'openmtb-assistant-map',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/map-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/map-page.php';
            } else {
                echo '<h2>Map</h2><p>Page missing.</p>';
            }
        },
        'dashicons-location-alt',
        4
    );

    add_submenu_page(
        'openmtb-assistant-map',
        'Routes',
        'Routes',
        $capability,
        'openmtb-assistant-routes',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/routes-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/routes-page.php';
            } else {
                echo '<h2>Routes</h2><p>Page missing.</p>';
            }
        }
    );

    add_submenu_page(
        'openmtb-assistant-map',
        'Markers',
        'Markers',
        $capability,
        'openmtb-assistant-markers',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/markers-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/markers-page.php';
            } else {
                echo '<h2>Markers</h2><p>Page missing.</p>';
            }
        }
    );

});

// MTBPhoto hub (Lightroom + Cloudflare + Woo glue)
add_action('admin_menu', function () {
    $capability = 'manage_options';
    add_menu_page(
        'MTBPhoto',
        'MTBPhoto',
        $capability,
        'openmtb-photo-hub',
        function () {
            if (file_exists(OMTB_PLUGIN_DIR . 'admin/mtbphoto-page.php')) {
                include OMTB_PLUGIN_DIR . 'admin/mtbphoto-page.php';
            } else {
                echo '<div class="wrap"><h1>MTBPhoto</h1><p>Page missing.</p></div>';
            }
        },
        'dashicons-camera',
        5
    );
});

// Breakdance builder helper: add admin-bar quick entry to the assistant when in builder context (?breakdance=builder).
add_action('admin_bar_menu', function ($admin_bar) {
    if (!is_admin()) return;
    if (!isset($_GET['breakdance'])) return;
    if (!current_user_can('manage_options')) return;
    $admin_bar->add_menu([
        'id'    => 'omtb-breakdance-ai',
        'title' => 'MTB AI',
        'href'  => '#omtb-toggle',
        'meta'  => ['title' => 'Open MTB Assistant'],
    ]);
    $admin_bar->add_menu([
        'id'     => 'omtb-breakdance-ai-open',
        'parent' => 'omtb-breakdance-ai',
        'title'  => 'Open assistant',
        'href'   => '#omtb-toggle',
    ]);
    $admin_bar->add_menu([
        'id'     => 'omtb-breakdance-ai-fixdash',
        'parent' => 'omtb-breakdance-ai',
        'title'  => 'Fix em dashes (this page)',
        'href'   => '#',
        'meta'   => ['class' => 'omtb-bd-action', 'data-action' => 'replace_emdash'],
    ]);
    $admin_bar->add_menu([
        'id'     => 'omtb-breakdance-ai-removegallery',
        'parent' => 'omtb-breakdance-ai',
        'title'  => 'Remove [Gallery] (this page)',
        'href'   => '#',
        'meta'   => ['class' => 'omtb-bd-action', 'data-action' => 'remove_gallery'],
    ]);
    $admin_bar->add_menu([
        'id'     => 'omtb-breakdance-ai-map',
        'parent' => 'omtb-breakdance-ai',
        'title'  => '[omtb_map id=\"123\" height=\"100vh\"]',
        'href'   => 'javascript:void(0);',
        'meta'   => ['onclick' => "navigator.clipboard && navigator.clipboard.writeText('[omtb_map id=\"123\" height=\"100vh\"]'); alert('Copied map shortcode. Replace id with your map preset.');"],
    ]);
    $admin_bar->add_menu([
        'id'     => 'omtb-breakdance-ai-css',
        'parent' => 'omtb-breakdance-ai',
        'title'  => 'Add page CSS helper',
        'href'   => 'javascript:void(0);',
        'meta'   => ['onclick' => "navigator.clipboard && navigator.clipboard.writeText('/integration breakdance_css_set post_id=\"{POST_ID}\" css=\"/* your CSS */\" append=true'); alert('Copied assistant command. Replace {POST_ID}.');"],
    ]);
}, 100);

// Optional security headers (auto-fix)
add_action('send_headers', function () {
    $enabled = get_option('omtb_security_headers_enabled', '0') === '1';
    if (!$enabled) return;
    $headers = [
        'content-security-policy' => "frame-ancestors 'self'",
        'x-frame-options' => 'SAMEORIGIN',
        'x-content-type-options' => 'nosniff',
        'referrer-policy' => 'strict-origin-when-cross-origin',
        'permissions-policy' => 'geolocation=(self)',
        'strict-transport-security' => 'max-age=63072000; includeSubDomains; preload',
    ];
    foreach ($headers as $k => $v) {
        if (!headers_sent()) {
            header($k . ': ' . $v);
        }
    }
});

// Daily scan schedule
add_action('init', 'omtb_maybe_schedule_scan');
function omtb_maybe_schedule_scan() {
    $schedule = get_option('omtb_scan_schedule', 'none');
    if ($schedule === 'daily' && !wp_next_scheduled('omtb_daily_scan')) {
        wp_schedule_event(time() + 300, 'daily', 'omtb_daily_scan');
    }
    if ($schedule !== 'daily') {
        wp_clear_scheduled_hook('omtb_daily_scan');
    }
}

add_action('omtb_daily_scan', function () {
    $result = omtb_run_site_scan();
    // Notify if critical or plugin updates
    $crit = $result['severity']['critical'] ?? 0;
    $updates = $result['summary']['plugin_updates'] ?? 0;
    if ($crit > 0 || $updates > 0) {
        $email = get_option('omtb_scan_notify_email', get_option('admin_email'));
        $subject = '[OpenMTB] Daily scan';
        $body = "Run at: {$result['run_at']}\nCritical: {$crit}\nPlugin updates: {$updates}\n";
        wp_mail($email, $subject, $body);
    }
});

/**
 * 3️⃣ Database Setup
 */
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $table_name      = $wpdb->prefix . 'omtb_data';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id BIGINT NOT NULL AUTO_INCREMENT,
        type VARCHAR(50) NOT NULL,
        reference_id VARCHAR(100),
        meta JSON NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
});

// Ensure routes table exists (idempotent)
function omtb_routes_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'omtb_routes';
}

function omtb_route_queue_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'omtb_route_queue';
}

function omtb_route_history_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'omtb_route_history';
}

function omtb_get_route_by_id(int $id) {
    global $wpdb;
    $table = omtb_routes_table_name();
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
}

function omtb_get_route_options($limit = 100) {
    global $wpdb;
    $table = omtb_routes_table_name();
    return $wpdb->get_results($wpdb->prepare("SELECT id, name, status FROM {$table} ORDER BY id DESC LIMIT %d", $limit));
}

function omtb_render_route_preview_svg($preview_json, $width = 220, $height = 120) {
    if (!$preview_json) {
        return '<div class="omtb-route-preview-empty">Preview unavailable</div>';
    }
    $points = json_decode($preview_json, true);
    if (!$points || count($points) < 2) {
        return '<div class="omtb-route-preview-empty">Preview unavailable</div>';
    }
    $lats = array_column($points, 0);
    $lngs = array_column($points, 1);
    $minLat = min($lats); $maxLat = max($lats);
    $minLng = min($lngs); $maxLng = max($lngs);
    $pad = 8;
    $path = [];
    foreach ($points as $pt) {
        $x = $maxLng == $minLng ? $width / 2 : ($pt[1] - $minLng) / ($maxLng - $minLng) * ($width - 2 * $pad) + $pad;
        $y = $maxLat == $minLat ? $height / 2 : ($maxLat - $pt[0]) / ($maxLat - $minLat) * ($height - 2 * $pad) + $pad;
        $path[] = round($x, 1) . ',' . round($y, 1);
    }
    $d = 'M ' . implode(' L ', $path);
    return '<svg class="omtb-route-mini" width="'.intval($width).'" height="'.intval($height).'" viewBox="0 0 '.intval($width).' '.intval($height).'" aria-hidden="true"><rect width="100%" height="100%" rx="12" fill="#0d1118" stroke="none"></rect><path d="'.esc_attr($d).'" fill="none" stroke="#f97316" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

function omtb_build_route_stats_html($route) {
    if (!$route) return '';
    $distance = $route->distance_km ? number_format_i18n($route->distance_km, 2) . ' km' : '—';
    $gain = $route->elevation_gain_m ? '+' . number_format_i18n($route->elevation_gain_m, 0) . ' m' : '—';
    $loss = $route->elevation_loss_m ? '−' . number_format_i18n($route->elevation_loss_m, 0) . ' m' : '—';
    return '<div class="omtb-route-stats-row"><span><strong>Distance:</strong> '.$distance.'</span><span><strong>Elevation:</strong> '.$gain.' / '.$loss.'</span></div>';
}

function omtb_reverse_geocode_lookup($lat, $lng) {
    if (!$lat || !$lng) return [];
    $key = 'omtb_geo_' . md5(round((float)$lat, 3) . '_' . round((float)$lng, 3));
    $cached = get_transient($key);
    if ($cached) return $cached;
    $url = add_query_arg([
        'format' => 'jsonv2',
        'lat' => $lat,
        'lon' => $lng,
        'zoom' => 10,
        'addressdetails' => 1,
    ], 'https://nominatim.openstreetmap.org/reverse');
    $resp = wp_remote_get($url, [
        'timeout' => 8,
        'user-agent' => 'OpenMTB-Assistant/1.0',
    ]);
    $result = [];
    if (!is_wp_error($resp)) {
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if (isset($data['address'])) {
            $addr = $data['address'];
            $result = [
                'state' => $addr['state'] ?? ($addr['state_district'] ?? ''),
                'city' => $addr['city'] ?? ($addr['town'] ?? ($addr['village'] ?? '')),
                'local' => $addr['neighbourhood'] ?? ($addr['suburb'] ?? ''),
            ];
        }
    }
    set_transient($key, $result, DAY_IN_SECONDS * 7);
    return $result;
}

function omtb_detect_route_trails($path, $limit = 5) {
    if (!$path || count($path) < 2) return [];
    $markers = get_posts([
        'post_type' => 'omtb_marker',
        'post_status' => 'publish',
        'posts_per_page' => 200,
        'meta_key' => '_omtb_marker_type',
        'meta_value' => 'trail',
    ]);
    if (!$markers) return [];
    $trailHits = [];
    foreach ($markers as $marker) {
        $lat = (float) get_post_meta($marker->ID, '_omtb_marker_lat', true);
        $lng = (float) get_post_meta($marker->ID, '_omtb_marker_lng', true);
        if (!$lat && !$lng) continue;
        $minDistance = PHP_FLOAT_MAX;
        foreach ($path as $point) {
            if (!isset($point[0], $point[1])) continue;
            $dist = omtb_haversine($lat, $lng, $point[0], $point[1]);
            if ($dist < $minDistance) {
                $minDistance = $dist;
            }
            if ($minDistance <= 0.2) break; // ~200m
        }
        if ($minDistance <= 0.4) { // ~400m threshold
            $trailHits[] = ['title' => get_the_title($marker), 'distance' => $minDistance];
        }
    }
    usort($trailHits, function ($a, $b) {
        return $a['distance'] <=> $b['distance'];
    });
    return array_slice(array_map(function ($hit) {
        return $hit['title'];
    }, $trailHits), 0, $limit);
}

function omtb_detect_trail_segments($path, $limit = 5) {
    if (!$path || count($path) < 2) return [];
    $segments = [];
    for ($i = 1; $i < count($path); $i++) {
        $segments[] = [
            'start' => $path[$i - 1],
            'end' => $path[$i],
            'length' => omtb_haversine($path[$i - 1][0], $path[$i - 1][1], $path[$i][0], $path[$i][1]),
        ];
    }
    usort($segments, function ($a, $b) {
        return $b['length'] <=> $a['length'];
    });
    $names = [];
    foreach (array_slice($segments, 0, $limit) as $seg) {
        $names[] = 'Segment ' . round($seg['length'], 1) . 'km';
    }
    return $names;
}

function omtb_calculate_trail_confidence($route, $trail_tags) {
    $confidence = 0;
    if (!empty($trail_tags)) {
        $confidence += min(70, count($trail_tags) * 20);
    }
    if (!empty($route['distance_km']) && $route['distance_km'] > 0) {
        $confidence += min(20, $route['distance_km'] * 1.5);
    }
    if (!empty($route['points_count']) && $route['points_count'] > 50) {
        $confidence += 10;
    }
    return min(100, $confidence);
}

function omtb_estimate_difficulty($route) {
    $distance = isset($route['distance_km']) ? (float) $route['distance_km'] : 0;
    $gain = isset($route['elevation_gain_m']) ? (float) $route['elevation_gain_m'] : 0;
    $trailTags = isset($route['trail_tags']) ? (array) $route['trail_tags'] : [];
    $score = 0;
    $score += $distance * 2;
    $score += ($gain / 100);
    if (count($trailTags) >= 2) $score += 10;
    if ($distance > 60) return 'Ultra';
    if ($score >= 60) return 'Expert';
    if ($score >= 40) return 'Advanced';
    if ($score >= 20) return 'Intermediate';
    if ($score > 0) return 'Beginner';
    return 'Unknown';
}

function omtb_compute_quality_score(array $route): float {
    $score = 0;
    if (!empty($route['distance_km'])) {
        $score += min(40, $route['distance_km'] * 2);
    }
    if (!empty($route['elevation_gain_m'])) {
        $score += min(30, $route['elevation_gain_m'] / 100);
    }
    if (!empty($route['trail_tags'])) {
        $tags = is_array($route['trail_tags']) ? $route['trail_tags'] : json_decode($route['trail_tags'], true);
        if ($tags) {
            $score += min(20, count($tags) * 8);
        }
    }
    if (!empty($route['trail_confidence'])) {
        $score += min(10, (float)$route['trail_confidence'] / 10);
    }
    return min(100, round($score, 2));
}

function omtb_generate_route_tags(array $metrics): array {
    $tags = [];
    $distance = isset($metrics['distance_km']) ? (float) $metrics['distance_km'] : 0;
    $gain = isset($metrics['elevation_gain_m']) ? (float) $metrics['elevation_gain_m'] : 0;
    $loss = isset($metrics['elevation_loss_m']) ? (float) $metrics['elevation_loss_m'] : 0;
    if ($distance >= 40) $tags[] = 'Long Ride';
    if ($distance <= 10) $tags[] = 'Short Loop';
    if ($gain >= 1200) $tags[] = 'Epic Climb';
    if ($loss >= 800) $tags[] = 'Big Descent';
    if (!empty($metrics['duration_s']) && $metrics['duration_s'] >= 4 * 3600) $tags[] = 'Endurance';
    if ($distance >= 20 && $gain < 300) $tags[] = 'Flow Trail';
    if (!$tags) $tags[] = 'Mixed Route';
    return $tags;
}

function omtb_estimate_surface_type(array $metrics, array $routeTags = [], array $trailTags = []): string {
    $distance = isset($metrics['distance_km']) ? (float) $metrics['distance_km'] : 0;
    $gain = isset($metrics['elevation_gain_m']) ? (float) $metrics['elevation_gain_m'] : 0;
    $avg_speed = isset($metrics['avg_speed_kmh']) ? (float) $metrics['avg_speed_kmh'] : 0;
    $haystack = array_map('strtolower', array_merge($routeTags, $trailTags));
    $contains = function ($needles) use ($haystack) {
        foreach ($needles as $needle) {
            foreach ($haystack as $tag) {
                if (strpos($tag, $needle) !== false) {
                    return true;
                }
            }
        }
        return false;
    };
    if ($contains(['road', 'pave', 'asphalt'])) {
        return 'paved';
    }
    if ($contains(['gravel'])) {
        return 'gravel';
    }
    if ($contains(['trail', 'singletrack', 'dirt', 'enduro', 'xc'])) {
        return 'dirt';
    }
    if ($avg_speed >= 27 && $gain < 400) {
        return 'paved';
    }
    if ($avg_speed >= 20 && $gain < 600 && $distance > 20) {
        return 'gravel';
    }
    if ($gain >= 800 || $distance <= 25) {
        return 'dirt';
    }
    return 'mixed';
}

/**
 * Compute difficulty label based on distance/gain/loss.
 */
function omtb_compute_difficulty(float $distance_km, float $gain_m, float $loss_m = 0): string {
    // Simple heuristics: distance + gain
    if ($distance_km <= 8 && $gain_m <= 250) return 'easy';
    if ($distance_km <= 18 && $gain_m <= 700) return 'moderate';
    if ($distance_km >= 40 || $gain_m >= 1500) return 'epic';
    return 'hard';
}

function omtb_is_watch_sync(array $metrics): bool {
    $distance = isset($metrics['distance_km']) ? (float) $metrics['distance_km'] : 0;
    $points = isset($metrics['points_count']) ? (int) $metrics['points_count'] : 0;
    $duration = isset($metrics['duration_s']) ? (int) $metrics['duration_s'] : 0;
    if ($points <= 20) return true;
    if ($distance <= 0.5 && $points < 60) return true;
    if ($distance <= 2 && $duration <= 600 && $points < 80) return true;
    return false;
}

function omtb_suggest_route_categories(array $context): array {
    $distance   = isset($context['distance_km']) ? (float) $context['distance_km'] : 0.0;
    $gain       = isset($context['elevation_gain_m']) ? (float) $context['elevation_gain_m'] : 0.0;
    $avg_speed  = isset($context['avg_speed_kmh']) ? (float) $context['avg_speed_kmh'] : 0.0;
    $duration   = isset($context['duration_s']) ? (int) $context['duration_s'] : 0;
    $surface    = strtolower($context['surface_type'] ?? '');
    $difficulty = strtolower($context['difficulty'] ?? '');
    $routeTags  = array_map('strtolower', (array) ($context['route_tags'] ?? []));
    $trailTags  = array_map('strtolower', (array) ($context['trail_tags'] ?? []));
    $haystack   = implode(' ', array_merge($routeTags, $trailTags));
    $pace_speed = $avg_speed;
    if ($pace_speed <= 0 && $duration > 0 && $distance > 0) {
        $pace_speed = $distance / max(0.1, ($duration / 3600));
    }
    $categories = [];

    if ($surface === 'paved' && $pace_speed >= 22) {
        $categories[] = 'Road Bike';
    }
    if (($surface === 'gravel' || strpos($haystack, 'gravel') !== false) && $pace_speed >= 16) {
        $categories[] = 'Gravel Ride';
    }
    if ($distance >= 120 || ($surface === 'paved' && $distance >= 90)) {
        $categories[] = 'Road Trip';
    }
    if ((strpos($haystack, '4x4') !== false || strpos($haystack, 'overland') !== false || strpos($haystack, 'jeep') !== false) ||
        ($surface !== 'paved' && $pace_speed >= 28 && $distance >= 15 && $gain <= 600)) {
        $categories[] = '4x4';
    }
    $gain_per_km = $distance > 0 ? ($gain / max(1, $distance)) : 0;
    $enduro_signal = ($gain >= 1200) || ($gain_per_km >= 45) || strpos($haystack, 'downhill') !== false || strpos($haystack, 'enduro') !== false;
    if ($surface !== 'paved' && $enduro_signal && $distance <= 60) {
        $categories[] = 'Enduro';
    }
    $xc_signal = ($surface !== 'paved') && $distance >= 8 && $distance <= 70 && $gain_per_km <= 40;
    if ($xc_signal && !$enduro_signal) {
        $categories[] = 'XC';
    }
    if ($pace_speed > 0 && $pace_speed <= 6) {
        $categories[] = 'Hike';
    }
    if (strpos($haystack, 'hike') !== false || strpos($haystack, 'trek') !== false) {
        $categories[] = 'Hike';
    }
    if (strpos($haystack, 'road bike') !== false) {
        $categories[] = 'Road Bike';
    }
    if (strpos($haystack, 'enduro') !== false) {
        $categories[] = 'Enduro';
    }
    if (strpos($haystack, 'xc') !== false || strpos($haystack, 'cross country') !== false) {
        $categories[] = 'XC';
    }
    if (strpos($haystack, 'bikepack') !== false || strpos($haystack, 'pack') !== false) {
        $categories[] = 'Bikepacking';
    }
    if ($distance >= 140 && $surface !== 'paved' && !in_array('Bikepacking', $categories, true)) {
        $categories[] = 'Bikepacking';
    }
    $categories = array_values(array_unique(array_filter($categories)));
    // If hike is detected, keep it exclusive to avoid dual tagging (e.g., hike + XC)
    $hike_signal = in_array('Hike', $categories, true);
    if ($hike_signal) {
        $categories = ['Hike'];
    }
    return $categories;
}

function omtb_is_generated_route_name(?string $name): bool {
    $name = trim((string) $name);
    if ($name === '' || strtolower($name) === 'untitled route') {
        return true;
    }
    if (preg_match('/^route #?\d+$/i', $name)) {
        return true;
    }
    if (preg_match('/^\d{4,}(?:[_-].*)?$/', $name)) {
        return true;
    }
    if (preg_match('/\.(gpx|fit|tcx|geojson)$/i', $name)) {
        return true;
    }
    if (preg_match('/^\d{6}_Ride/i', $name)) {
        return true;
    }
    return false;
}

function omtb_build_route_name(array $context): string {
    $primary = trim((string) ($context['post_title'] ?? ''));
    if (!$primary) {
        $primary = trim((string) ($context['region_local'] ?? ''));
    }
    if (!$primary) {
        $primary = trim((string) ($context['region_city'] ?? ''));
    }
    if (!$primary) {
        $primary = trim((string) ($context['region_state'] ?? ''));
    }
    $distance = isset($context['distance_km']) ? (float) $context['distance_km'] : 0;
    $extras = [];
    if ($distance > 0) {
        $distance_mi = $distance * 0.621371;
        $extras[] = function_exists('number_format_i18n') ? number_format_i18n($distance_mi, 1) . ' mi' : round($distance_mi, 1) . ' mi';
    }
    if (!empty($context['surface_type']) && strtolower($context['surface_type']) !== 'unknown') {
        $extras[] = ucwords(strtolower($context['surface_type']));
    }
    $pieces = [];
    if ($primary) {
        $pieces[] = $primary;
    }
    $pieces = array_merge($pieces, $extras);
    if (!$pieces) {
        return 'Route';
    }
    return trim(implode(' · ', $pieces));
}

function omtb_generate_weather_snapshot(array $metrics, array $geo): array {
    $gain = isset($metrics['elevation_gain_m']) ? (float) $metrics['elevation_gain_m'] : 0;
    $distance = isset($metrics['distance_km']) ? (float) $metrics['distance_km'] : 0;
    $state = strtolower($geo['state'] ?? '');
    $season = strtolower(wp_date('F'));
    $baseTemp = 18;
    if (in_array($state, ['washington','oregon','colorado','montana','alaska'], true)) {
        $baseTemp -= 5;
    } elseif (in_array($state, ['arizona','nevada','california'], true)) {
        $baseTemp += 4;
    }
    $baseTemp -= min(10, $gain / 200);
    if ($season === 'january' || $season === 'december' || $season === 'february') {
        $baseTemp -= 6;
    } elseif ($season === 'july' || $season === 'august') {
        $baseTemp += 5;
    }
    $temp_c = round($baseTemp, 1);
    $wind = round(max(5, min(40, ($gain / 80) + 10)), 1);
    $conditions = 'Clear & dry';
    if ($season === 'april' || $season === 'november') {
        $conditions = 'Drizzly & cool';
    } elseif ($season === 'july' || $season === 'august') {
        $conditions = 'Hot afternoons, dusty corners';
    } elseif ($gain > 1000) {
        $conditions = 'High alpine gusts';
    }
    $summary = 'Expect ' . ($temp_c > 20 ? 'warm' : ($temp_c < 5 ? 'chilly' : 'mild')) . " conditions over {$distance} km";
    return [
        'summary' => $summary,
        'conditions' => $conditions,
        'temp_c' => $temp_c,
        'wind_kph' => $wind,
        'timestamp' => current_time('mysql'),
    ];
}

function omtb_find_nearby_post_for_route($route) {
    if (!$route || empty($route->start_lat) || empty($route->start_lng)) {
        return null;
    }
    global $wpdb;
    $rows = $wpdb->get_results("
        SELECT p.ID,
            MAX(CASE WHEN pm.meta_key = '_omtb_map_lat' THEN pm.meta_value END) AS lat,
            MAX(CASE WHEN pm.meta_key = '_omtb_map_lng' THEN pm.meta_value END) AS lng
        FROM {$wpdb->posts} p
        JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
        WHERE p.post_status = 'publish'
          AND pm.meta_key IN ('_omtb_map_lat','_omtb_map_lng')
        GROUP BY p.ID
        HAVING lat IS NOT NULL AND lat != '' AND lng IS NOT NULL AND lng != ''
        LIMIT 400
    ");
    if (!$rows) return null;
    $best = null;
    $bestDistance = PHP_FLOAT_MAX;
    $route_terms = wp_get_object_terms($route->attachment_id, 'omtb_route_cat', ['fields' => 'names']);
    $route_terms_l = array_map('strtolower', (array) $route_terms);
    foreach ($rows as $row) {
        $lat = (float) $row->lat;
        $lng = (float) $row->lng;
        $dist = omtb_haversine((float)$route->start_lat, (float)$route->start_lng, $lat, $lng);
        if ($route_terms_l) {
            $post_terms = wp_get_post_terms($row->ID, 'category', ['fields' => 'names']);
            $post_terms_l = array_map('strtolower', (array) $post_terms);
            if ($post_terms_l && array_intersect($route_terms_l, $post_terms_l)) {
                $dist *= 0.7;
            }
        }
        if ($dist < $bestDistance) {
            $bestDistance = $dist;
            $best = (int) $row->ID;
        }
    }
    if ($best !== null && $bestDistance <= 30) {
        return $best;
    }
    return null;
}

function omtb_refresh_route_metrics() {
    global $wpdb;
    $routes_table = omtb_routes_table_name();
    $limit = 20;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$routes_table} WHERE status != %s ORDER BY updated_at ASC LIMIT %d", 'trashed', $limit));
    $messages = [];
    foreach ($rows as $row) {
        $attachment_id = (int) $row->attachment_id;
        $file = get_attached_file($attachment_id);
        if (!$file || !file_exists($file)) {
            $messages[] = "Route {$row->id}: file missing";
            continue;
        }
        $content = file_get_contents($file);
        if (!$content) {
            $messages[] = "Route {$row->id}: file empty";
            continue;
        }
        $metrics = omtb_parse_route_by_ext($attachment_id, strtolower(pathinfo($file, PATHINFO_EXTENSION)), $content);
        if (!$metrics || empty($metrics['distance_km'])) {
            $messages[] = "Route {$row->id}: parser failed";
            continue;
        }
        $diff = abs($metrics['distance_km'] - (float)$row->distance_km);
        if ($diff > 2 || !$row->distance_km) {
            $hash = get_post_meta($attachment_id, '_omtb_gpx_hash', true) ?: sha1($content);
            omtb_upsert_route_record($attachment_id, $hash, $metrics);
            $messages[] = "Route {$row->id}: updated metrics";
        }
    }
    if (!$messages) {
        $messages[] = 'Nothing to normalize';
    }
    set_transient('omtb_metrics_normalizer', implode(' | ', $messages), HOUR_IN_SECONDS);
    return $messages;
}
function omtb_detect_first_omtb_shortcode($content) {
    if (empty($content) || !has_shortcode($content, 'omtb_map')) {
        return null;
    }
    $pattern = get_shortcode_regex(['omtb_map']);
    if (!preg_match('/' . $pattern . '/s', $content, $matches)) {
        return null;
    }
    $atts = [];
    if (!empty($matches[3])) {
        $atts = shortcode_parse_atts($matches[3]);
    }
    return [
        'shortcode' => $matches[0],
        'atts' => $atts,
    ];
}

function omtb_enqueue_route_task($attachment_id, $source = 'upload') {
    global $wpdb;
    $table = omtb_route_queue_table_name();
    $wpdb->insert($table, [
        'attachment_id' => $attachment_id,
        'status' => 'pending',
        'message' => '',
        'attempts' => 0,
        'source' => sanitize_text_field($source),
    ], ['%d','%s','%s','%d','%s']);
    $queue_id = (int) $wpdb->insert_id;
    if ($queue_id) {
        omtb_process_queue_item($queue_id);
    }
    return $queue_id;
}

function omtb_route_upload_dir($uploads) {
    $subdir = '/openmtb-routes';
    if (!empty($uploads['subdir'])) {
        $subdir .= $uploads['subdir'];
    }
    $uploads['path'] = $uploads['basedir'] . $subdir;
    $uploads['url'] = $uploads['baseurl'] . $subdir;
    $uploads['subdir'] = $subdir;
    wp_mkdir_p($uploads['path']);
    return $uploads;
}

function omtb_process_queue_item($queue_id) {
    global $wpdb;
    $table = omtb_route_queue_table_name();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $queue_id));
    if (!$row) return false;
    $wpdb->update($table, [
        'status' => 'processing',
        'attempts' => (int) $row->attempts + 1,
        'updated_at' => current_time('mysql'),
    ], ['id' => $queue_id], ['%s','%d','%s'], ['%d']);

    $attachment_id = (int) $row->attachment_id;
    $file = get_attached_file($attachment_id);
    if (!$file || !file_exists($file)) {
        $wpdb->update($table, ['status' => 'failed', 'message' => 'Missing file'], ['id' => $queue_id], ['%s','%s'], ['%d']);
        return false;
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $content = file_get_contents($file);
    if (!$content) {
        $wpdb->update($table, ['status' => 'failed', 'message' => 'Empty file'], ['id' => $queue_id], ['%s','%s'], ['%d']);
        return false;
    }
    try {
        $metrics = omtb_parse_route_by_ext($attachment_id, $ext, $content);
        if (!$metrics) {
            throw new Exception('Parser returned empty metrics');
        }
        $hash = get_post_meta($attachment_id, '_omtb_gpx_hash', true);
        if (!$hash) {
            $hash = sha1($content);
            update_post_meta($attachment_id, '_omtb_gpx_hash', $hash);
        }
        omtb_upsert_route_record($attachment_id, $hash, $metrics);
        $wpdb->update($table, ['status' => 'done', 'message' => 'Processed '.current_time('mysql')], ['id' => $queue_id], ['%s','%s'], ['%d']);
        return true;
    } catch (Exception $e) {
        $wpdb->update($table, ['status' => 'failed', 'message' => $e->getMessage()], ['id' => $queue_id], ['%s','%s'], ['%d']);
        return false;
    }
}

function omtb_route_history_log($route_id, $attachment_id, $from, $to, $message = '') {
    global $wpdb;
    $table = omtb_route_history_table_name();
    $wpdb->insert($table, [
        'route_id' => $route_id,
        'attachment_id' => $attachment_id,
        'status_before' => $from,
        'status_after' => $to,
        'message' => $message,
    ], ['%d','%d','%s','%s','%s']);
}


function omtb_ensure_routes_table() {
    global $wpdb;
    $table_name      = omtb_routes_table_name();
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        attachment_id BIGINT UNSIGNED NOT NULL,
        hash CHAR(40) NOT NULL,
        name VARCHAR(255) DEFAULT '',
        distance_km DECIMAL(10,3) DEFAULT 0,
        elevation_gain_m DECIMAL(10,2) DEFAULT 0,
        elevation_loss_m DECIMAL(10,2) DEFAULT 0,
        duration_s BIGINT DEFAULT 0,
        avg_speed_kmh DECIMAL(10,3) DEFAULT 0,
        start_lat DECIMAL(12,8) DEFAULT NULL,
        start_lng DECIMAL(12,8) DEFAULT NULL,
        end_lat DECIMAL(12,8) DEFAULT NULL,
        end_lng DECIMAL(12,8) DEFAULT NULL,
        bbox TEXT,
        preview MEDIUMTEXT,
        points_count INT DEFAULT 0,
        post_id BIGINT UNSIGNED DEFAULT NULL,
        status VARCHAR(50) DEFAULT 'active',
        region_state VARCHAR(190) DEFAULT NULL,
        region_city VARCHAR(190) DEFAULT NULL,
        region_local VARCHAR(190) DEFAULT NULL,
        trail_tags TEXT,
        difficulty VARCHAR(50) DEFAULT NULL,
        trail_confidence DECIMAL(5,2) DEFAULT NULL,
        route_tags TEXT,
        quality_score DECIMAL(5,2) DEFAULT NULL,
        surface_type VARCHAR(50) DEFAULT NULL,
        weather_summary VARCHAR(255) DEFAULT NULL,
        weather_conditions VARCHAR(255) DEFAULT NULL,
        weather_temp_c DECIMAL(5,2) DEFAULT NULL,
        weather_wind_kph DECIMAL(6,2) DEFAULT NULL,
        weather_updated DATETIME DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY hash_unique (hash),
        KEY attachment_idx (attachment_id),
        KEY post_idx (post_id)
    ) $charset_collate;";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

function omtb_ensure_route_queue_table() {
    global $wpdb;
    $table = omtb_route_queue_table_name();
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        attachment_id BIGINT UNSIGNED NOT NULL,
        status VARCHAR(20) DEFAULT 'pending',
        message TEXT,
        attempts INT DEFAULT 0,
        source VARCHAR(50) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY(id),
        KEY status_idx (status),
        KEY attachment_idx (attachment_id)
    ) $charset;";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

add_action('plugins_loaded', 'omtb_ensure_routes_table');
add_action('plugins_loaded', 'omtb_ensure_route_queue_table');
add_action('plugins_loaded', function(){
    global $wpdb;
    $table = omtb_route_history_table_name();
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        route_id BIGINT UNSIGNED NOT NULL,
        attachment_id BIGINT UNSIGNED NOT NULL,
        status_before VARCHAR(50) DEFAULT NULL,
        status_after VARCHAR(50) DEFAULT NULL,
        message TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY route_idx (route_id)
    ) $charset;";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
});

function omtb_table_exists(string $table_name): bool {
    global $wpdb;
    if (!$table_name) {
        return false;
    }
    return (bool) $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
}

function omtb_schema_diagnostics(): array {
    global $wpdb;
    $tables = [
        [
            'key'     => 'routes',
            'label'   => 'Routes',
            'table'   => omtb_routes_table_name(),
            'columns' => ['hash', 'preview', 'points_count', 'status', 'quality_score', 'surface_type', 'weather_summary'],
        ],
        [
            'key'     => 'queue',
            'label'   => 'Route Queue',
            'table'   => omtb_route_queue_table_name(),
            'columns' => ['status', 'message', 'source', 'created_at'],
        ],
        [
            'key'     => 'history',
            'label'   => 'Route History',
            'table'   => omtb_route_history_table_name(),
            'columns' => ['route_id', 'status_before', 'status_after', 'message'],
        ],
        [
            'key'     => 'data',
            'label'   => 'Data Log',
            'table'   => $wpdb->prefix . 'omtb_data',
            'columns' => ['type', 'meta', 'created_at'],
        ],
    ];
    $results = [];
    foreach ($tables as $info) {
        $exists = omtb_table_exists($info['table']);
        $missing = [];
        $row_count = null;
        if ($exists) {
            $columns = $wpdb->get_col("SHOW COLUMNS FROM {$info['table']}");
            foreach ($info['columns'] as $column) {
                if (!in_array($column, $columns, true)) {
                    $missing[] = $column;
                }
            }
            $row_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$info['table']}");
        }
        $results[] = [
            'key'             => $info['key'],
            'label'           => $info['label'],
            'table'           => $info['table'],
            'exists'          => $exists,
            'missing_columns' => $missing,
            'rows'            => $row_count,
        ];
    }
    return ['tables' => $results];
}

function omtb_queue_diagnostics(): array {
    global $wpdb;
    $table = omtb_route_queue_table_name();
    $exists = omtb_table_exists($table);
    $counts = [];
    $oldest_pending = null;
    $recent_failed = null;
    $recent_done = null;
    if ($exists) {
        $rows = $wpdb->get_results("SELECT status, COUNT(*) as total FROM {$table} GROUP BY status");
        foreach ($rows as $row) {
            $counts[$row->status] = (int) $row->total;
        }
        $oldest_pending = $wpdb->get_row("SELECT id, status, message, created_at FROM {$table} WHERE status IN ('pending','processing') ORDER BY created_at ASC LIMIT 1");
        $recent_failed = $wpdb->get_row("SELECT id, message, updated_at FROM {$table} WHERE status = 'failed' ORDER BY updated_at DESC LIMIT 1");
        $recent_done = $wpdb->get_row("SELECT id, message, updated_at FROM {$table} WHERE status = 'done' ORDER BY updated_at DESC LIMIT 1");
    }
    $status = 'ok';
    $notes = [];
    if (!$exists) {
        $status = 'critical';
        $notes[] = 'Queue table missing';
    } else {
        if (!empty($counts['failed'])) {
            $status = 'warning';
            $notes[] = $counts['failed'] . ' failed jobs';
        }
        if ($oldest_pending && !empty($oldest_pending->created_at)) {
            $age = time() - strtotime($oldest_pending->created_at);
            if ($age > HOUR_IN_SECONDS) {
                $status = 'warning';
                $notes[] = 'Oldest pending job older than 1 hour';
            }
        }
    }
    return [
        'table'         => $table,
        'exists'        => $exists,
        'counts'        => $counts,
        'oldest_pending'=> $oldest_pending,
        'recent_failed' => $recent_failed,
        'recent_done'   => $recent_done,
        'status'        => $status,
        'notes'         => $notes,
    ];
}

function omtb_api_usage_diagnostics(): array {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $exists = omtb_table_exists($table);
    $configured = [
        'openai' => (bool) get_option('omtb_api_key'),
        'grok'   => (bool) get_option('openmtb_grok_api_key'),
        'gemini' => (bool) get_option('openmtb_gemini_api_key'),
    ];
    $usage = ['openai' => 0, 'grok' => 0, 'gemini' => 0, 'unknown' => 0];
    $last_calls = [];
    if ($exists) {
        $threshold = date('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT meta, created_at FROM {$table} WHERE type = %s AND created_at >= %s ORDER BY created_at DESC LIMIT 500",
            'chat_turn',
            $threshold
        ));
        foreach ($rows as $row) {
            $meta = json_decode($row->meta ?? '', true) ?: [];
            $provider = $meta['provider'] ?? 'unknown';
            if (!isset($usage[$provider])) {
                $usage[$provider] = 0;
            }
            $usage[$provider]++;
            if (empty($last_calls[$provider]) || $row->created_at > $last_calls[$provider]) {
                $last_calls[$provider] = $row->created_at;
            }
        }
    }
    $status = 'ok';
    $notes = [];
    if (!$configured['openai']) {
        $status = 'warning';
        $notes[] = 'OpenAI key missing';
    }
    if (!$exists) {
        $status = 'warning';
        $notes[] = 'omtb_data table missing';
    }
    return [
        'table'          => $table,
        'exists'         => $exists,
        'configured'     => $configured,
        'usage_last_24h' => $usage,
        'last_calls'     => $last_calls,
        'status'         => $status,
        'notes'          => $notes,
    ];
}

function omtb_get_support_diagnostics(): array {
    return [
        'schema' => omtb_schema_diagnostics(),
        'queue'  => omtb_queue_diagnostics(),
        'api'    => omtb_api_usage_diagnostics(),
    ];
}

/**
 * 4️⃣ Load Includes Safely
 */
add_action('plugins_loaded', function () {
    $files = [
        'includes/helpers.php',                 // helpers (logging, auth, path)
        'includes/treweler-listener.php',       // your Treweler integration
        'includes/ai-context.php',              // extra AI context for chat
        'includes/commands/command-registry.php', // command registry
        'includes/command-runtime.php',
        'includes/api-bridge.php',     // REST bridge + command runtime
        'includes/kb-actions.php',     // KB admin actions (sync/remove/updates)
        'includes/integrations.php',   // Integration endpoints (ACF, Woo, Media, etc.)
        'includes/suggestions.php',
        'admin/dashboard-page.php',
        'admin/breakdance-repair-page.php',
    ];

    foreach ($files as $file) {
        $path = OMTB_PLUGIN_DIR . $file;
        if (file_exists($path)) {
            require_once $path;
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[OpenMTB] Missing include: ' . $path);
            }
        }
    }
});

/**
 * 5️⃣ AJAX Handler for AI Chat (admin floating/chat page)
 */
add_action('wp_ajax_omtb_get_response', function () {
    check_ajax_referer('omtb_nonce');

    $user_message = sanitize_text_field($_POST['message'] ?? '');
    if (empty($user_message)) {
        wp_send_json_error(['error' => 'No message sent.']);
    }

    $provider = sanitize_text_field($_POST['provider'] ?? 'openai');
    $model = sanitize_text_field($_POST['model'] ?? 'gpt-4o-mini');
    if (empty($model)) $model = 'gpt-4o-mini';

    $api_key = '';
    if ($provider === 'openai') {
        $api_key = get_option('openmtb_api_key');
    } elseif ($provider === 'grok') {
        $api_key = get_option('openmtb_grok_api_key');
    } elseif ($provider === 'gemini') {
        $api_key = get_option('openmtb_gemini_api_key');
    }
    if (!$api_key) {
        wp_send_json_error(['error' => 'Missing API key for ' . $provider . '. Set it under Settings → OpenMTB Assistant.']);
    }

    $mode = sanitize_text_field($_POST['mode'] ?? 'chat');

    /**
     * Inline command dispatcher: if the user typed a concrete maintenance task,
     * run the registered command immediately instead of waiting for the LLM.
     */
    $inline_result = omtb_maybe_run_inline_command($user_message);
    if ($inline_result) {
        wp_send_json_success($inline_result);
    }

    // Fetch previous chat history from transient
    $chat_history   = get_transient('omtb_chat_history') ?: [];
    $chat_history[] = ['role' => 'user', 'content' => $user_message];

    // Generate AI prompt context
    $context = function_exists('omtb_generate_context')
        ? omtb_generate_context($user_message)
        : [];

    // Mode guidance
    if ($mode === 'create') {
        $context[] = ['role' => 'system', 'content' => 'User intent: Create. Act by drafting or creating as requested without only chatting. Prefer running available OpenMTB commands when a concrete change is requested.'];
    } elseif ($mode === 'modify') {
        $context[] = ['role' => 'system', 'content' => 'User intent: Modify existing content/settings. Perform edit/update actions rather than just chatting. Prefer running available OpenMTB commands when a concrete change is requested.'];
    }

    $response = null;
    if ($provider === 'grok') {
        $response = wp_remote_post('https://api.x.ai/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 25,
            'body'    => wp_json_encode([
                'model'    => $model,
                'messages' => array_merge($chat_history, $context),
            ]),
        ]);
    } elseif ($provider === 'gemini') {
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . rawurlencode($api_key);
        // Flatten chat history into Gemini content format
        $contents = [];
        foreach (array_merge($context, $chat_history) as $msg) {
            $contents[] = [
                'parts' => [
                    ['text' => ($msg['role'] ?? 'user') . ': ' . ($msg['content'] ?? '')]
                ]
            ];
        }
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 25,
            'body'    => wp_json_encode([
                'contents' => $contents,
            ]),
        ]);
    } else { // openai default
        $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 25, // avoid 5s default timeout cURL 28 errors
            'body'    => wp_json_encode([
                'model'    => $model,
                'messages' => array_merge($chat_history, $context),
            ]),
        ]);
    }

    if (is_wp_error($response)) {
        wp_send_json_error(['error' => $response->get_error_message()]);
    }

    $body  = json_decode(wp_remote_retrieve_body($response), true);
    $reply = $body['choices'][0]['message']['content'] ?? 'No response.';
    $usage = omtb_extract_usage($provider, $body);

    $chat_history[] = ['role' => 'assistant', 'content' => $reply];
    set_transient('omtb_chat_history', $chat_history, 60 * 60);

    $draft_note = null;
    $draft_note = null;
    $require_confirm = get_option('omtb_require_confirm', '1') === '1';
    $pending_id = null;

    // If user is confirming and we have a pending action, execute it
    if (omtb_has_pending_action() && omtb_is_confirmation($user_message)) {
        $pending = omtb_get_pending_action();
        $draft_note = omtb_execute_post_action($pending['payload'] ?? $pending);
        omtb_clear_pending_action();
    } elseif (omtb_should_create_post_from_message($user_message)) {
        $payload = omtb_build_post_payload($user_message, $reply);

        if ($require_confirm) {
            $pending_id = omtb_store_pending_action($payload);
            $draft_note = sprintf(
                "📝 Ready to %s “%s” (type: %s). Categories: %s. Excerpt set. Reply “yes” to apply.",
                $payload['intent'] === 'update' ? 'update' : 'create a draft for',
                $payload['title'],
                $payload['post_type'],
                $payload['categories_list'] ?: 'none'
            );
        } else {
            $draft_note = omtb_execute_post_action($payload);
        }
    }

    // Detect actionable intents for buttons (replace em dash, remove gallery, find/replace)
    $actions = [];
    $ran_inline = omtb_maybe_run_inline_command_for_actions($user_message);
    if ($ran_inline) {
        $actions = $ran_inline;
    }

    wp_send_json_success([
        'reply' => $reply,
        'note'  => $draft_note,
        'usage' => $usage,
        'require_confirm' => $require_confirm ? 1 : 0,
        'pending_id' => $pending_id,
        'actions' => $actions,
    ]);

    // Log chat turn into KB store for traceability
    if (!function_exists('omtb_log_chat_turn')) {
        function omtb_log_chat_turn($user_msg, $assistant_reply, $provider, $model, $mode, $usage = null) {
            global $wpdb;
            $table = $wpdb->prefix . 'omtb_data';
            $session = isset($_COOKIE['omtb_session']) ? sanitize_text_field($_COOKIE['omtb_session']) : wp_generate_uuid4();
            $meta = [
                'user_message' => $user_msg,
                'assistant'    => $assistant_reply,
                'provider'     => $provider,
                'model'        => $model,
                'mode'         => $mode,
                'timestamp'    => current_time('mysql'),
                'user'         => get_current_user_id(),
                'usage'        => $usage,
                'session'      => $session,
            ];
            if (!isset($_COOKIE['omtb_session'])) {
                setcookie('omtb_session', $session, time() + 3600 * 24 * 7, COOKIEPATH, COOKIE_DOMAIN);
            }
            $wpdb->insert(
                $table,
                [
                    'type'         => 'chat_turn',
                    'reference_id' => wp_generate_uuid4(),
                    'meta'         => wp_json_encode($meta),
                    'created_at'   => current_time('mysql'),
                    'updated_at'   => current_time('mysql'),
                ],
                ['%s','%s','%s','%s','%s']
            );
        }
    }
    omtb_log_chat_turn($user_message, $reply, $provider, $model, $mode, $usage);
});

/**
 * Inline command router for obvious maintenance actions initiated via chat text.
 *
 * Currently supports:
 *  - replace_title_dash: replace em/en dashes in post titles with hyphen
 *  - breakdance_convert: apply template to posts (IDs in message or today)
 *  - photo_backfill: map a folder to a post and attach gallery/featured
 *  - export_routes: dump routes CSV/JSON
 *  - difficulty_classify: classify routes
 */
function omtb_maybe_run_inline_command(string $message) {
    $msg_lc = strtolower($message);

    // Replace em dash/en dash in titles
    $has_symbol = (strpos($message, '—') !== false || strpos($message, '–') !== false);
    if (strpos($msg_lc, 'replace') !== false && (strpos($msg_lc, 'dash') !== false || $has_symbol) && strpos($msg_lc, 'title') !== false) {
        $payload = ['preview' => false];
        if (preg_match_all('/\d+/', $msg_lc, $m) && !empty($m[0])) {
            $payload['post_ids'] = array_map('intval', $m[0]);
        }
        $result = omtb_run_registered_command('replace_title_dash', $payload);
        return [
            'reply' => $result['message'],
            'note'  => null,
            'ran_command' => 'replace_title_dash',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    // Content action: replace em/en dashes with hyphen (titles + content)
    $dash_intent = (strpos($msg_lc, 'emdash') !== false) || (strpos($msg_lc, 'em dash') !== false) || (strpos($msg_lc, '—') !== false) || (strpos($msg_lc, '–') !== false) || (strpos($msg_lc, 'replace dash') !== false) || (strpos($msg_lc, 'replace hyphen') !== false);
    if ($dash_intent) {
        $post_ids = [];
        if (preg_match_all('/\d+/', $msg_lc, $m) && !empty($m[0])) {
            $post_ids = array_map('intval', $m[0]);
        }
        $result = omtb_run_content_action_full([
            'action'     => 'replace_emdash',
            'post_types' => ['post','page'],
            'batch_size' => 50,
            'dry_run'    => false,
            'post_ids'   => $post_ids,
            'run_id'     => 'chat_dash_' . time(),
        ]);
        if (is_wp_error($result)) {
            return [
                'reply' => '⚠️ Failed: ' . $result->get_error_message(),
                'note'  => null,
                'ran_command' => 'replace_emdash',
                'usage' => null,
                'require_confirm' => 0,
            ];
        }
        $msg = $result['message'] ?? '✅ Dashes replaced.';
        if (!empty($result['log_path'])) {
            $msg .= ' Log: ' . $result['log_path'];
        }
        return [
            'reply' => $msg,
            'note'  => null,
            'ran_command' => 'replace_emdash',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    // Content action: remove [Gallery] shortcode
    if ((strpos($msg_lc, 'gallery') !== false || strpos($msg_lc, '[gallery]') !== false) && strpos($msg_lc, 'remove') !== false) {
        $post_ids = [];
        if (preg_match_all('/\d+/', $msg_lc, $m) && !empty($m[0])) {
            $post_ids = array_map('intval', $m[0]);
        }
        $result = omtb_run_content_action_full([
            'action'     => 'remove_gallery',
            'post_types' => ['post','page'],
            'batch_size' => 50,
            'dry_run'    => false,
            'post_ids'   => $post_ids,
            'run_id'     => 'chat_gallery_' . time(),
        ]);
        if (is_wp_error($result)) {
            return [
                'reply' => '⚠️ Failed: ' . $result->get_error_message(),
                'note'  => null,
                'ran_command' => 'remove_gallery',
                'usage' => null,
                'require_confirm' => 0,
            ];
        }
        $msg = $result['message'] ?? '✅ Removed [Gallery] shortcodes.';
        if (!empty($result['log_path'])) {
            $msg .= ' Log: ' . $result['log_path'];
        }
        return [
            'reply' => $msg,
            'note'  => null,
            'ran_command' => 'remove_gallery',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    // Breakdance convert inline trigger
    if (strpos($msg_lc, 'convert') !== false && strpos($msg_lc, 'breakdance') !== false) {
        $payload = [];
        if (preg_match_all('/\d+/', $msg_lc, $m) && !empty($m[0])) {
            $payload['post_ids'] = array_map('intval', $m[0]);
        } else {
            $payload['today'] = true;
        }
        $result = omtb_run_registered_command('breakdance_convert', $payload);
        return [
            'reply' => $result['message'],
            'note'  => null,
            'ran_command' => 'breakdance_convert',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    // Photo backfill inline trigger
    if ((strpos($msg_lc, 'photo') !== false || strpos($msg_lc, 'gallery') !== false) && (strpos($msg_lc, 'backfill') !== false || strpos($msg_lc, 'folder') !== false)) {
        $payload = ['mode' => 'apply'];
        // Try to capture quoted folder text
        if (preg_match('/["“](.+?)["”]/', $message, $m)) {
            $payload['folder'] = trim($m[1]);
        }
        // Fallback: last two words after "folder"
        if (empty($payload['folder']) && preg_match('/folder[^\\w]+(.+)$/i', $message, $m)) {
            $payload['folder'] = trim($m[1]);
        }
        if (preg_match_all('/\\d+/', $msg_lc, $m) && !empty($m[0])) {
            $payload['post_id'] = intval(end($m[0]));
        }
        $result = omtb_run_registered_command('photo_backfill', $payload);
        return [
            'reply' => $result['message'],
            'note'  => null,
            'ran_command' => 'photo_backfill',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    // Export routes inline trigger
    if (strpos($msg_lc, 'export') !== false && strpos($msg_lc, 'route') !== false) {
        $payload = ['format' => (strpos($msg_lc, 'json') !== false ? 'json' : 'csv')];
        $result = omtb_run_registered_command('export_routes', $payload);
        return [
            'reply' => $result['message'] ?? '✅ Export complete.',
            'note'  => null,
            'ran_command' => 'export_routes',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    // Difficulty classify inline trigger
    if (strpos($msg_lc, 'classify') !== false && strpos($msg_lc, 'difficulty') !== false) {
        $payload = [];
        if (preg_match_all('/\\d+/', $msg_lc, $m) && !empty($m[0])) {
            $payload['route_id'] = intval(end($m[0]));
        }
        $result = omtb_run_registered_command('difficulty_classify', $payload);
        return [
            'reply' => $result['message'] ?? '✅ Difficulty classify complete.',
            'note'  => null,
            'ran_command' => 'difficulty_classify',
            'usage' => null,
            'require_confirm' => 0,
        ];
    }

    return null;
}

/**
 * Return action buttons for common maintenance intents (chat buttons).
 */
function omtb_maybe_run_inline_command_for_actions(string $message): array {
    $msg_lc = strtolower($message);
    $out = [];

    $dash_intent = (strpos($msg_lc, 'emdash') !== false) || (strpos($msg_lc, 'em dash') !== false) || (strpos($msg_lc, '—') !== false) || (strpos($msg_lc, '–') !== false) || (strpos($msg_lc, 'replace dash') !== false) || (strpos($msg_lc, 'replace hyphen') !== false);
    $gallery_intent = ((strpos($msg_lc, 'gallery') !== false || strpos($msg_lc, '[gallery]') !== false) && strpos($msg_lc, 'remove') !== false);
    $find_intent = (strpos($msg_lc, 'find') !== false && strpos($msg_lc, 'replace') !== false);

    if ($dash_intent) {
        $out[] = ['id'=>'replace_emdash','label'=>'Fix em dashes','payload'=>null,'require_approve'=>0];
    }
    if ($gallery_intent) {
        $out[] = ['id'=>'remove_gallery','label'=>'Remove [Gallery]','payload'=>null,'require_approve'=>0];
    }
    if ($find_intent) {
        $out[] = ['id'=>'find_replace','label'=>'Find/Replace','payload'=>null,'require_approve'=>0];
    }
    return $out;
}

/**
 * Helper to run a registered OpenMTB command from PHP (no REST hop).
 */
function omtb_run_registered_command(string $name, array $payload = []): array {
    if (!class_exists('OMTB_Command_Registry')) {
        $registry_path = OMTB_PLUGIN_DIR . 'includes/commands/command-registry.php';
        if (file_exists($registry_path)) {
            require_once $registry_path;
        }
    }
    if (!class_exists('OMTB_Command_Registry')) {
        return ['message' => '⚠️ Command registry missing; cannot run ' . $name];
    }
    $registry = OMTB_Command_Registry::instance();
    $command = $registry->get($name);
    if (!$command) {
        return ['message' => '⚠️ Unknown command: ' . $name];
    }

    try {
        $result = $command->run($payload);
        if (is_array($result)) {
            if (isset($result['message'])) {
                return ['message' => $result['message']];
            }
            if (isset($result['count'])) {
                return ['message' => "✅ {$name} complete ({$result['count']} updated)."];
            }
            return ['message' => '✅ Command ' . $name . ' ran.'];
        }
        if (is_string($result)) {
            return ['message' => $result];
        }
        return ['message' => '✅ Command ' . $name . ' ran.'];
    } catch (Throwable $e) {
        return ['message' => '⚠️ Command error: ' . $e->getMessage()];
    }
}

/**
 * Site scanner AJAX
 */
add_action('wp_ajax_omtb_scan_site', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $result = omtb_run_site_scan();
    if (is_wp_error($result)) {
        wp_send_json_error(['error' => $result->get_error_message(), 'data' => $result->get_error_data()]);
    }
    wp_send_json_success($result);
});

add_action('wp_ajax_omtb_scan_history', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $runs = omtb_get_scan_history();
    wp_send_json_success(['runs' => $runs]);
});

/**
 * Approve or cancel a pending chat action without relying on "yes" text.
 */
add_action('wp_ajax_omtb_chat_pending', function () {
    check_ajax_referer('omtb_nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $decision = sanitize_text_field($_POST['decision'] ?? '');
    $pending_id = sanitize_text_field($_POST['pending_id'] ?? '');
    $pending = omtb_get_pending_action();
    if (!$pending || empty($pending['id']) || $pending['id'] !== $pending_id) {
        wp_send_json_error(['error' => 'No matching pending action.']);
    }

    if ($decision === 'approve') {
        $note = omtb_execute_post_action($pending['payload'] ?? $pending);
        omtb_clear_pending_action();
        wp_send_json_success(['note' => $note ?: '✅ Applied.']);
    } else {
        omtb_clear_pending_action();
        wp_send_json_success(['note' => 'Cancelled.']);
    }
});

/**
 * Progress store for long-running commands.
 */
function omtb_progress_key() {
    return 'omtb_progress_' . get_current_user_id();
}

function omtb_progress_start($label = 'Working…') {
    set_transient(omtb_progress_key(), [
        'label' => $label,
        'step' => 0,
        'total' => 0,
        'done' => false,
        'error' => null,
        'updated' => time(),
    ], 15 * MINUTE_IN_SECONDS);
}

function omtb_progress_tick($step, $total, $label = null) {
    $state = get_transient(omtb_progress_key()) ?: [];
    $state['step'] = (int)$step;
    $state['total'] = (int)$total;
    if ($label !== null) {
        $state['label'] = $label;
    }
    $state['updated'] = time();
    set_transient(omtb_progress_key(), $state, 15 * MINUTE_IN_SECONDS);
}

function omtb_progress_error($message) {
    $state = get_transient(omtb_progress_key()) ?: [];
    $state['error'] = $message;
    $state['done'] = true;
    $state['updated'] = time();
    set_transient(omtb_progress_key(), $state, 15 * MINUTE_IN_SECONDS);
}

function omtb_progress_done($label = 'Done') {
    $state = get_transient(omtb_progress_key()) ?: [];
    $state['done'] = true;
    $state['label'] = $label;
    $state['updated'] = time();
    set_transient(omtb_progress_key(), $state, 15 * MINUTE_IN_SECONDS);
}

function omtb_progress_get() {
    return get_transient(omtb_progress_key()) ?: null;
}

add_action('wp_ajax_omtb_progress', function () {
    check_ajax_referer('omtb_nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $state = omtb_progress_get();
    if (!$state) {
        wp_send_json_success(['done' => true, 'label' => 'Idle', 'step' => 0, 'total' => 0]);
    } else {
        wp_send_json_success($state);
    }
});

add_action('wp_ajax_omtb_scan_latest', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $latest = omtb_get_last_scan();
    if (!$latest) {
        wp_send_json_error(['error' => 'No scans yet'], 404);
    }
    wp_send_json_success($latest);
});

add_action('wp_ajax_omtb_scan_ignore', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $hash = sanitize_text_field($_POST['hash'] ?? '');
    $type = sanitize_text_field($_POST['type'] ?? '');
    $action = sanitize_text_field($_POST['action_type'] ?? 'ignore');
    if (!$hash || !$type) {
        wp_send_json_error(['error' => 'missing params'], 400);
    }
    $ok = omtb_set_scan_state($hash, $type, $action);
    wp_send_json_success(['ok' => $ok]);
});

add_action('wp_ajax_omtb_scan_fix', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $task = sanitize_text_field($_POST['task'] ?? '');
    $res = omtb_run_fix($task);
    if (is_wp_error($res)) {
        wp_send_json_error(['error' => $res->get_error_message()], 400);
    }
    wp_send_json_success(['ok' => true, 'result' => $res]);
});

add_action('wp_ajax_omtb_scan_settings_get', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $schedule = get_option('omtb_scan_schedule', 'none');
    $email = get_option('omtb_scan_notify_email', get_option('admin_email'));
    wp_send_json_success(['schedule' => $schedule, 'email' => $email]);
});

add_action('wp_ajax_omtb_scan_settings_set', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $schedule = sanitize_text_field($_POST['schedule'] ?? 'none');
    $email = sanitize_email($_POST['email'] ?? '');
    update_option('omtb_scan_schedule', $schedule);
    update_option('omtb_scan_notify_email', $email);
    omtb_maybe_schedule_scan();
    wp_send_json_success(['ok' => true, 'schedule' => $schedule, 'email' => $email]);
});

add_action('wp_ajax_omtb_scan_log_tail', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $logs = omtb_tail_logs();
    wp_send_json_success(['logs' => $logs]);
});

/**
 * Self-check: run php -l against plugin PHP files.
 */
add_action('wp_ajax_omtb_self_check', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'Unauthorized'], 403);
    }
    $bin = defined('PHP_BINARY') ? PHP_BINARY : 'php';
    $disabled = array_map('trim', explode(',', ini_get('disable_functions') ?: ''));
    if (!is_executable($bin) && !function_exists('exec')) {
        wp_send_json_error(['error' => 'PHP exec disabled on server'], 400);
    }
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(OMTB_PLUGIN_DIR));
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $files[] = $file->getPathname();
        }
    }
    $errors = [];
    foreach ($files as $path) {
        $cmd = escapeshellcmd($bin) . ' -l ' . escapeshellarg($path);
        $out = [];
        $code = 0;
        @exec($cmd, $out, $code);
        if ($code !== 0) {
            $errors[] = ['file' => str_replace(OMTB_PLUGIN_DIR, '', $path), 'output' => implode("\n", $out)];
        }
    }
    if ($errors) {
        wp_send_json_success(['status' => 'fail', 'errors' => $errors]);
    } else {
        wp_send_json_success(['status' => 'ok', 'checked' => count($files)]);
    }
});

// Handle Treweler form save
add_action('admin_post_omtb_treweler_save', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_treweler_save');
    $post_id = intval($_POST['post_id'] ?? 0);
    if ($post_id) {
        update_post_meta($post_id, '_omtb_treweler_title', sanitize_text_field($_POST['trew_title'] ?? ''));
        update_post_meta($post_id, '_omtb_treweler_link', esc_url_raw($_POST['trew_link'] ?? ''));
        update_post_meta($post_id, '_omtb_treweler_lat', sanitize_text_field($_POST['trew_lat'] ?? ''));
        update_post_meta($post_id, '_omtb_treweler_lng', sanitize_text_field($_POST['trew_lng'] ?? ''));
        update_post_meta($post_id, '_omtb_treweler_desc', wp_kses_post($_POST['trew_desc'] ?? ''));
        update_post_meta($post_id, '_omtb_treweler_featured', intval($_POST['trew_featured'] ?? 0));
        $gallery = array_filter(array_map('intval', explode(',', $_POST['trew_gallery'] ?? '')));
        update_post_meta($post_id, '_omtb_treweler_gallery', $gallery);
        if (isset($_POST['trew_excerpt'])) {
            wp_update_post([
                'ID' => $post_id,
                'post_excerpt' => sanitize_textarea_field($_POST['trew_excerpt'])
            ]);
        }
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-treweler', 'updated' => 1], admin_url('admin.php')));
    exit;
});

// Handle GPX upload/management
add_action('admin_post_omtb_gpx_upload', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    @ini_set('max_file_uploads', '100');
    @ini_set('upload_max_filesize', '512M');
    @ini_set('post_max_size', '512M');
    check_admin_referer('omtb_gpx_upload');
    if (!function_exists('media_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    add_filter('upload_dir', 'omtb_route_upload_dir');
    $note = '';
    $uploaded = 0;
    $skipped = 0;
    $errors = [];
    $files = $_FILES['gpx_file'] ?? null;
    // Accept both single and multiple uploads
    if ($files && is_array($files['name'])) {
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            if (empty($files['name'][$i])) continue;
            $tmpPath = $files['tmp_name'][$i];
            $tmpContents = @file_get_contents($tmpPath);
            if (!$tmpContents) { $errors[] = $files['name'][$i].': empty'; continue; }
            $hash = sha1($tmpContents);
            $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
            $exists = get_posts([
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'meta_key' => '_omtb_gpx_hash',
                'meta_value' => $hash,
                'posts_per_page' => 1,
                'fields' => 'ids',
            ]);
            if ($exists) { $skipped++; continue; }
            $file_array = [
                'name'     => $files['name'][$i],
                'type'     => $files['type'][$i],
                'tmp_name' => $tmpPath,
                'error'    => $files['error'][$i],
                'size'     => $files['size'][$i],
            ];
            $_FILES = ['gpx_file' => $file_array];
            $attach_id = media_handle_upload('gpx_file', 0);
            if (is_wp_error($attach_id)) {
                $errors[] = $files['name'][$i].': '.$attach_id->get_error_message();
                continue;
            }
            update_post_meta($attach_id, '_omtb_gpx_hash', $hash);
            $name_pref = sanitize_text_field($_POST['gpx_name'] ?? '');
            $friendly = $name_pref ? ($name_pref . ' ' . basename($files['name'][$i])) : basename($files['name'][$i]);
            update_post_meta($attach_id, '_omtb_gpx_name', $friendly);
            update_post_meta($attach_id, '_omtb_gpx_post', intval($_POST['gpx_post'] ?? 0));
            update_post_meta($attach_id, '_omtb_gpx_start', sanitize_text_field($_POST['gpx_start'] ?? ''));
            update_post_meta($attach_id, '_omtb_gpx_end', sanitize_text_field($_POST['gpx_end'] ?? ''));
            $queue_id = omtb_enqueue_route_task($attach_id, 'upload');
            if ($queue_id) {
                $uploaded++;
            } else {
                $errors[] = $files['name'][$i].': queue insert failed';
                error_log('[OpenMTB] Queue insert failed for attachment '.$attach_id.' ('.$files['name'][$i].')');
            }
        }
    } elseif ($files && !empty($files['name'])) {
        $tmpContents = file_get_contents($files['tmp_name']);
        $hash = sha1($tmpContents);
        $ext = strtolower(pathinfo($files['name'], PATHINFO_EXTENSION));
        $exists = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'meta_key' => '_omtb_gpx_hash',
            'meta_value' => $hash,
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);
        if ($exists) {
            $skipped++;
        } else {
            $attach_id = media_handle_upload('gpx_file', 0);
            if (!is_wp_error($attach_id)) {
                update_post_meta($attach_id, '_omtb_gpx_hash', $hash);
                $name_pref = sanitize_text_field($_POST['gpx_name'] ?? '');
                $friendly = $name_pref ? ($name_pref . ' ' . basename($files['name'])) : basename($files['name']);
                update_post_meta($attach_id, '_omtb_gpx_name', $friendly);
                update_post_meta($attach_id, '_omtb_gpx_post', intval($_POST['gpx_post'] ?? 0));
                update_post_meta($attach_id, '_omtb_gpx_start', sanitize_text_field($_POST['gpx_start'] ?? ''));
                update_post_meta($attach_id, '_omtb_gpx_end', sanitize_text_field($_POST['gpx_end'] ?? ''));
                $queue_id = omtb_enqueue_route_task($attach_id, 'upload');
                if ($queue_id) {
                    $uploaded++;
                } else {
                    $errors[] = $files['name'].': queue insert failed';
                    error_log('[OpenMTB] Queue insert failed for attachment '.$attach_id.' ('.$files['name'].')');
                }
            } else {
                $errors[] = $attach_id->get_error_message();
            }
        }
    }
    remove_filter('upload_dir', 'omtb_route_upload_dir');
    $note_parts = [];
    if ($uploaded) $note_parts[] = "Uploaded $uploaded";
    if ($skipped) $note_parts[] = "Skipped duplicates $skipped";
    if ($errors) $note_parts[] = "Errors: ".implode('; ', $errors);
    $note = implode(' | ', $note_parts);
    // AJAX/fetch: return JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        wp_send_json_success([
            'uploaded' => $uploaded,
            'skipped' => $skipped,
            'errors' => $errors,
            'note' => $note,
        ]);
    }
    $dest = 'openmtb-assistant-routes';
    wp_redirect(add_query_arg(['page' => $dest, 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

// Allow common route file types to upload without WP MIME rejections.
add_filter('upload_mimes', function ($mimes) {
    $mimes['gpx'] = 'application/gpx+xml';
    $mimes['tcx'] = 'application/vnd.garmin.tcx+xml';
    $mimes['fit'] = 'application/octet-stream';
    $mimes['geojson'] = 'application/geo+json';
    return $mimes;
});

// GPX backfill: recompute stats/path for existing uploads
add_action('admin_post_omtb_gpx_backfill', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_gpx_backfill');
    $gpxes = get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'meta_key' => '_omtb_gpx_hash',
        'posts_per_page' => 300,
        'fields' => 'ids',
    ]);
    $updated = 0;
    foreach ($gpxes as $id) {
        $path = get_attached_file($id);
        if (!$path || !file_exists($path)) {
            continue;
        }
        omtb_enqueue_route_task($id, 'backfill');
        $updated++;
    }
    $dest = 'openmtb-assistant-routes';
    wp_redirect(add_query_arg(['page' => $dest, 'note' => 'Backfill complete: '.$updated], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_update', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_update_'.$id);
    $cats = isset($_POST['route_cat']) ? array_map('intval', (array) $_POST['route_cat']) : [];
    wp_set_object_terms($id, $cats, 'omtb_route_cat', false);
    $target = admin_url('admin.php?page=openmtb-assistant-routes');
    wp_redirect($target);
    exit;
});

add_action('admin_post_omtb_route_dedupe', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_dedupe_'.$id);
    global $wpdb;
    $table = omtb_routes_table_name();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
    $note = '';
    if ($row && $row->hash) {
        $keeper = $wpdb->get_var($wpdb->prepare("SELECT MIN(id) FROM {$table} WHERE hash = %s", $row->hash));
        if ($keeper && intval($keeper) !== $id) {
            $wpdb->update($table, ['status' => 'duplicate'], ['id' => $id], ['%s'], ['%d']);
            $note = 'Marked as duplicate of route '.$keeper;
        } else {
            $note = 'No older route with the same hash; this is canonical.';
        }
    } else {
        $note = 'Route not found.';
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_duplicate', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_duplicate_'.$id);
    global $wpdb;
    $table = omtb_routes_table_name();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
    if ($row) {
        unset($row['id']);
        $row['name'] = trim(($row['name'] ?: 'Route') . ' (Copy)');
        $row['status'] = 'active';
        $wpdb->insert($table, $row);
        $note = 'Duplicated route '. $id . ' as '.$wpdb->insert_id;
    } else {
        $note = 'Route not found.';
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_markers', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $id = intval($_POST['route_id'] ?? 0);
    $task = sanitize_text_field($_POST['marker_task'] ?? '');
    check_admin_referer('omtb_route_markers_'.$id);
    if (!$id || !in_array($task, ['regen','clear'], true)) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Marker action failed'], admin_url('admin.php')));
        exit;
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $route = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
    if (!$route) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Route not found'], admin_url('admin.php')));
        exit;
    }
    if ($task === 'clear') {
        omtb_delete_route_markers($id);
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Start/End markers removed'], admin_url('admin.php')));
        exit;
    }
    omtb_sync_route_markers((int) $route->id, [
        'start_lat' => $route->start_lat,
        'start_lng' => $route->start_lng,
        'end_lat' => $route->end_lat,
        'end_lng' => $route->end_lng,
    ], $route->name ?: 'Route');
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Start/End markers refreshed'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_add_poi', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $route_id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_poi_'.$route_id);
    $title = sanitize_text_field($_POST['poi_title'] ?? '');
    $latlng = sanitize_text_field($_POST['poi_latlng'] ?? '');
    $icon = sanitize_text_field($_POST['poi_icon'] ?? 'marker');
    if (!$route_id || !$latlng) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'POI missing data'], admin_url('admin.php')));
        exit;
    }
    $coords = omtb_cast_latlng($latlng);
    if (!$coords) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Invalid POI lat,lng'], admin_url('admin.php')));
        exit;
    }
    $marker_id = wp_insert_post([
        'post_title' => $title ?: 'POI',
        'post_type' => 'omtb_marker',
        'post_status' => 'publish',
    ]);
    if (is_wp_error($marker_id) || !$marker_id) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'POI save failed'], admin_url('admin.php')));
        exit;
    }
    update_post_meta($marker_id, '_omtb_marker_lat', $coords['lat']);
    update_post_meta($marker_id, '_omtb_marker_lng', $coords['lng']);
    update_post_meta($marker_id, '_omtb_marker_type', 'poi');
    update_post_meta($marker_id, '_omtb_marker_role', 'poi');
    update_post_meta($marker_id, '_omtb_marker_route', $route_id);
    update_post_meta($marker_id, '_omtb_marker_icon', $icon);
    omtb_route_history_log($route_id, $marker_id, null, null, 'Added POI: '.($title ?: 'POI'));
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'POI added'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_set_status', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $id = intval($_POST['route_id'] ?? 0);
    $status = sanitize_text_field($_POST['route_status'] ?? '');
    check_admin_referer('omtb_route_status_'.$id);
    if (!in_array($status, ['active','inactive','trashed'], true)) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Invalid status'], admin_url('admin.php')));
        exit;
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $current = $wpdb->get_row($wpdb->prepare("SELECT status, attachment_id FROM {$table} WHERE id = %d", $id));
    $wpdb->update($table, ['status' => $status], ['id' => $id], ['%s'], ['%d']);
    if ($current) {
        omtb_route_history_log($id, (int)$current->attachment_id, $current->status, $status, 'Manual status update');
    }
    if ($status === 'trashed') {
        omtb_delete_route_markers($id);
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'Updated status'], admin_url('admin.php')));
    exit;
});

add_action('wp_ajax_omtb_shortcode_preview', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_shortcode_preview', 'nonce');
    $shortcode = isset($_POST['shortcode']) ? wp_kses_post(wp_unslash($_POST['shortcode'])) : '';
    if (!$shortcode) {
        wp_send_json_error(['message' => 'Missing shortcode']);
    }
    $html = do_shortcode($shortcode);
    wp_send_json_success(['html' => $html]);
});

add_action('wp_ajax_omtb_route_heatmap', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_heatmap', 'nonce');
    global $wpdb;
    $table = omtb_routes_table_name();
    $status = sanitize_text_field($_POST['status'] ?? '');
    $difficulty = sanitize_text_field($_POST['difficulty'] ?? '');
    $state = sanitize_text_field($_POST['state'] ?? '');
    $allowed_status = ['active','inactive','duplicate','trashed'];
    if (!in_array($status, $allowed_status, true)) {
        $status = '';
    }
    $conditions = ["start_lat IS NOT NULL", "start_lng IS NOT NULL"];
    $params = [];
    if ($status) {
        $conditions[] = "status = %s";
        $params[] = $status;
    }
    if ($difficulty) {
        $conditions[] = "difficulty = %s";
        $params[] = $difficulty;
    }
    if ($state) {
        $conditions[] = "region_state = %s";
        $params[] = $state;
    }
    $sql = "SELECT id, name, start_lat, start_lng, region_state, region_city, status, difficulty, quality_score FROM {$table} WHERE " . implode(' AND ', $conditions) . " ORDER BY updated_at DESC LIMIT 1500";
    $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);
    $items = [];
    $state_counts = [];
    $city_counts = [];
    $status_counts = [];
    $difficulty_counts = [];
    foreach ($rows as $row) {
        $state_key = $row->region_state ?: 'Unknown';
        $city_key = $row->region_city ?: '';
        $state_counts[$state_key] = ($state_counts[$state_key] ?? 0) + 1;
        if ($city_key) {
            $city_counts[$city_key] = ($city_counts[$city_key] ?? 0) + 1;
        }
        if ($row->status) {
            $status_counts[$row->status] = ($status_counts[$row->status] ?? 0) + 1;
        }
        if ($row->difficulty) {
            $difficulty_counts[$row->difficulty] = ($difficulty_counts[$row->difficulty] ?? 0) + 1;
        }
        $weight = 0.6;
        if (!empty($row->quality_score)) {
            $weight = max(0.3, min(1, (float) $row->quality_score / 100 + 0.2));
        }
        $items[] = [
            'id' => (int) $row->id,
            'name' => $row->name,
            'lat' => (float) $row->start_lat,
            'lng' => (float) $row->start_lng,
            'state' => $row->region_state,
            'city' => $row->region_city,
            'status' => $row->status,
            'difficulty' => $row->difficulty,
            'weight' => $weight,
        ];
    }
    arsort($state_counts);
    arsort($city_counts);
    wp_send_json_success([
        'items' => $items,
        'summary' => [
            'states' => $state_counts,
            'cities' => array_slice($city_counts, 0, 50, true),
            'status' => $status_counts,
            'difficulty' => $difficulty_counts,
        ],
    ]);
});

/**
 * Content actions REST: safe, batched bulk edits with logging.
 */
add_action('rest_api_init', function () {
    register_rest_route('openmtb/v1', '/content-action/run', [
        'methods'  => 'POST',
        'callback' => function (WP_REST_Request $req) {
            if (!current_user_can('manage_options')) {
                return new WP_Error('forbidden', 'Unauthorized', ['status' => 403]);
            }

            $action     = sanitize_text_field($req->get_param('action') ?: '');
            $post_types = array_filter(array_map('sanitize_key', (array) ($req->get_param('post_types') ?: ['post','page'])));
            $batch_size = max(1, min(200, intval($req->get_param('batch_size') ?: 25)));
            $page       = max(1, intval($req->get_param('page') ?: 1));
            $dry_run    = filter_var($req->get_param('dry_run'), FILTER_VALIDATE_BOOLEAN);
            $find       = (string) ($req->get_param('find') ?? '');
            $replace    = (string) ($req->get_param('replace') ?? '');
            $run_id     = sanitize_key($req->get_param('run_id') ?: ('run_' . time()));

            $result = omtb_run_content_action_batch([
                'action'     => $action,
                'post_types' => $post_types ?: ['post','page'],
                'batch_size' => $batch_size,
                'page'       => $page,
                'dry_run'    => $dry_run,
                'find'       => $find,
                'replace'    => $replace,
                'run_id'     => $run_id,
            ]);

            if (is_wp_error($result)) {
                return $result;
            }
            return $result;
        },
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
    ]);
});

/**
 * Execute a batch for the content action.
 */
function omtb_run_content_action_batch(array $args) {
    $action     = $args['action'] ?? '';
    $post_types = $args['post_types'] ?? ['post','page'];
    $batch_size = max(1, min(200, intval($args['batch_size'] ?? 25)));
    $page       = max(1, intval($args['page'] ?? 1));
    $dry_run    = !empty($args['dry_run']);
    $find       = isset($args['find']) ? (string) $args['find'] : '';
    $replace    = isset($args['replace']) ? (string) $args['replace'] : '';
    $run_id     = $args['run_id'] ?? ('run_' . time());

    if (!in_array($action, ['remove_gallery','replace_emdash','find_replace'], true)) {
        return new WP_Error('bad_request', 'Unknown action', ['status' => 400]);
    }
    if ($action === 'find_replace' && $find === '') {
        return new WP_Error('bad_request', 'Find text is required for find_replace', ['status' => 400]);
    }

    $post_ids_param = $args['post_ids'] ?? [];
    $post_ids = [];
    if (is_array($post_ids_param)) {
        $post_ids = array_values(array_filter(array_map('intval', $post_ids_param)));
    } elseif (is_string($post_ids_param)) {
        $post_ids = array_values(array_filter(array_map('intval', array_filter(array_map('trim', explode(',', $post_ids_param))))));
    }

    $query_args = [
        'post_type'      => $post_types,
        'post_status'    => ['publish','draft','pending','future','private'],
        'posts_per_page' => $batch_size,
        'paged'          => $page,
        'fields'         => 'all',
        'orderby'        => 'ID',
        'order'          => 'ASC',
    ];
    if (!empty($post_ids)) {
        $query_args['post__in'] = $post_ids;
        $query_args['orderby'] = 'post__in';
    }

    $q = new WP_Query($query_args);
    $total       = !empty($post_ids) ? count($post_ids) : intval($q->found_posts);
    $processed   = 0;
    $updated     = 0;
    $errors      = 0;
    $last_entry  = null;
    $changes     = [];

    if ($q->have_posts()) {
        foreach ($q->posts as $post) {
        $processed++;
        if (!empty($post_ids) && !in_array($post->ID, $post_ids, true)) {
            continue;
        }
            $needs_update = false;
            $new_content  = $post->post_content;
            $new_title    = $post->post_title;
            $change_note  = [];

            if ($action === 'remove_gallery') {
                $stripped = preg_replace('/\\[Gallery[^\\]]*\\]/i', '', $new_content);
                if ($stripped !== null && $stripped !== $new_content) {
                    $new_content = $stripped;
                    $needs_update = true;
                    $change_note[] = 'Removed [Gallery]';
                }
            } elseif ($action === 'replace_emdash') {
                // Normalize both unicode and HTML entity dashes to a single hyphen.
                $replacements = ['—','–','&mdash;','&ndash;','&#8212;','&#8211;'];
                $decoded_title   = html_entity_decode($new_title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $decoded_content = html_entity_decode($new_content, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                $replaced_title   = str_replace($replacements, '-', $decoded_title);
                $replaced_content = str_replace($replacements, '-', $decoded_content);
                if ($replaced_title !== $new_title) {
                    $new_title = $replaced_title;
                    $needs_update = true;
                    $change_note[] = 'Title dashes→-';
                }
                if ($replaced_content !== $new_content) {
                    $new_content = $replaced_content;
                    $needs_update = true;
                    $change_note[] = 'Content dashes→-';
                }
            } elseif ($action === 'find_replace') {
                $replaced_title   = str_replace($find, $replace, $new_title);
                $replaced_content = str_replace($find, $replace, $new_content);
                if ($replaced_title !== $new_title) {
                    $new_title = $replaced_title;
                    $needs_update = true;
                    $change_note[] = 'Title find/replace';
                }
                if ($replaced_content !== $new_content) {
                    $new_content = $replaced_content;
                    $needs_update = true;
                    $change_note[] = 'Content find/replace';
                }
            }

            if ($needs_update && !$dry_run) {
                $update = [
                    'ID'           => $post->ID,
                    'post_title'   => $new_title,
                    'post_content' => $new_content,
                ];
                $res = wp_update_post($update, true);
                if (is_wp_error($res)) {
                    $errors++;
                    $change_note[] = 'Error: ' . $res->get_error_message();
                } else {
                    $updated++;
                }
            } elseif ($needs_update && $dry_run) {
                $updated++;
            }

            if ($needs_update) {
                $last_entry = [
                    'post_id' => $post->ID,
                    'title'   => $post->post_title,
                    'note'    => implode('; ', $change_note),
                ];
                $changes[] = $last_entry;
            }
        }
    }

    $done = ($processed === 0) || (($page * $batch_size) >= $total);
    $log_path = omtb_append_content_action_log($run_id, [
        'action'     => $action,
        'dry_run'    => $dry_run,
        'post_types' => $post_types,
        'batch_size' => $batch_size,
        'page'       => $page,
        'processed'  => $processed,
        'updated'    => $updated,
        'errors'     => $errors,
        'changes'    => $changes,
        'total'      => $total,
        'done'       => $done,
    ]);

    return [
        'done'      => $done,
        'next_page' => $done ? null : $page + 1,
        'total'     => $total,
        'processed' => $processed,
        'updated'   => $updated,
        'errors'    => $errors,
        'dry_run'   => $dry_run,
        'log_path'  => $log_path,
        'log_entry' => $last_entry,
        'message'   => $done ? 'Completed' : ('Batch ' . $page . ' of ' . ( $total > 0 ? ceil($total / $batch_size) : '?')),
    ];
}

/**
 * Run a full content action across all pages until done.
 */
function omtb_run_content_action_full(array $args) {
    $page = 1;
    $done = false;
    $totals = ['processed'=>0,'updated'=>0,'errors'=>0,'total'=>0];
    $last_log = '';
    $max_loops = 500;
    while (!$done && $max_loops-- > 0) {
        $batch = omtb_run_content_action_batch(array_merge($args, ['page'=>$page]));
        if (is_wp_error($batch)) {
            return $batch;
        }
        $totals['processed'] += intval($batch['processed']);
        $totals['updated']   += intval($batch['updated']);
        $totals['errors']    += intval($batch['errors']);
        $totals['total']      = intval($batch['total']);
        $last_log = $batch['log_path'] ?? $last_log;
        $done = !empty($batch['done']);
        $page = ($batch['next_page'] ?? ($page+1));
        if (!$batch['processed'] && !$batch['next_page']) {
            // nothing to do
            $done = true;
        }
    }
    return [
        'message' => 'Completed action '.$args['action'].' on '.$totals['processed'].' items (updated '.$totals['updated'].', errors '.$totals['errors'].')',
        'log_path'=> $last_log,
        'stats'   => $totals,
        'done'    => true,
    ];
}

/**
 * Append to content action log file.
 */
function omtb_append_content_action_log(string $run_id, array $payload): string {
    $log_dir = trailingslashit(OMTB_PLUGIN_DIR . 'backups');
    if (!file_exists($log_dir)) {
        wp_mkdir_p($log_dir);
    }
    $path = $log_dir . 'content-action-' . $run_id . '.log.json';
    $existing = [];
    if (file_exists($path)) {
        $json = file_get_contents($path);
        $existing = json_decode($json, true);
        if (!is_array($existing)) {
            $existing = [];
        }
    }
    if (!isset($existing['run_id'])) {
        $existing['run_id'] = $run_id;
        $existing['created'] = current_time('mysql');
        $existing['batches'] = [];
    }
    $existing['updated'] = current_time('mysql');
    $existing['batches'][] = $payload;
    $existing['action'] = $payload['action'] ?? ($existing['action'] ?? '');
    $existing['dry_run'] = $payload['dry_run'] ?? ($existing['dry_run'] ?? false);
    $existing['post_types'] = $payload['post_types'] ?? ($existing['post_types'] ?? []);

    file_put_contents($path, wp_json_encode($existing, JSON_PRETTY_PRINT));
    // Best-effort URL for convenience (may require direct file access permissions).
    $url = OMTB_PLUGIN_URL . 'backups/content-action-' . $run_id . '.log.json';
    return $url;
}

// Breakdance: ensure default template exists and helper to apply it
add_action('init', function () {
    if (!get_option('omtb_breakdance_template_id')) {
        update_option('omtb_breakdance_template_id', 43027);
    }
});

function omtb_apply_breakdance_template(array $post_ids, int $template_id): array {
    $updated = [];

    foreach ($post_ids as $pid) {
        $pid = (int) $pid;
        if (!$pid) continue;
        $post = get_post($pid);
        if (!$post) continue;
        update_post_meta($pid, '_breakdance_enabled', '1');
        update_post_meta($pid, 'breakdance_enabled', '1');
        update_post_meta($pid, '_breakdance_use_builder', '1');
        update_post_meta($pid, 'breakdance_use_builder', '1');
        // Revert to per-post layout (no template) to avoid builder errors.
        update_post_meta($pid, '_breakdance_template_id', 0);
        update_post_meta($pid, '_breakdance_template', 0);
        update_post_meta($pid, '_breakdance_template_override_id', 0);
        update_post_meta($pid, 'breakdance_template_id', 0);
        update_post_meta($pid, 'breakdance_template', 0);
        // Singularity must be a string "false" for Breakdance; clear any old truthy values.
        delete_post_meta($pid, '_breakdance_singularity_meta');
        update_post_meta($pid, '_breakdance_singularity_meta', 'false');
        delete_post_meta($pid, 'breakdance_singularity_meta');
        update_post_meta($pid, '_omtb_breakdance_last_template', $template_id);
        // Populate Breakdance meta so the page immediately renders in the builder.
        update_post_meta($pid, '_breakdance_hide_in_design_set', '');
        update_post_meta($pid, '_breakdance_tags', '');
        update_post_meta($pid, '_breakdance_dependency_cache', json_encode([
            'scripts' => [], 'inlineScripts' => [], 'styles' => [], 'inlineStyles' => [], 'googleFonts' => []
        ]));
        // Clear css cache so Breakdance regenerates.
        delete_post_meta($pid, '_breakdance_css_file_paths_cache');
        // Do NOT write builder JSON here; layout must be created inside Breakdance.
        $updated[] = $pid;
    }
    update_option('omtb_breakdance_template_id', $template_id);
    return $updated;
}

/**
 * Hard reset Breakdance meta for a single post/page and inject a minimal layout.
 */
function omtb_reset_breakdance_page(int $post_id): bool {
    global $wpdb;
    if (!$post_id || !get_post($post_id)) {
        return false;
    }
    // Wipe breakdance-related meta
    $keys = [
        '_breakdance_data',
        '_breakdance_hide_in_design_set',
        '_breakdance_tags',
        '_breakdance_dependency_cache',
        '_breakdance_css_file_paths_cache',
        '_breakdance_template',
        '_breakdance_template_id',
        '_breakdance_template_override_id',
        'breakdance_template',
        'breakdance_template_id',
        '_breakdance_enabled',
        'breakdance_enabled',
        '_breakdance_use_builder',
        'breakdance_use_builder',
        '_breakdance_singularity_meta',
        'breakdance_singularity_meta',
        'singularity_meta',
        '_omtb_breakdance_last_template',
    ];
    foreach ($keys as $k) {
        delete_post_meta($post_id, $k);
    }
    // Also clear any lingering breakdance* meta keys directly in DB
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
        $post_id,
        $wpdb->esc_like('breakdance') . '%'
    ));

    // Build minimal layout
    $post = get_post($post_id);
    $title = get_the_title($post) ?: 'Untitled';
    $content_html = apply_filters('the_content', $post->post_content ?? '');
    $tree = [
        'root' => [
            'id' => 1,
            'data' => ['type' => 'root', 'properties' => []],
            'children' => [
                [
                    'id' => 100,
                    'data' => [
                        'type' => 'EssentialElements\\Section',
                        'properties' => [
                            'design' => [
                                'layout_v2' => ['layout' => 'vertical'],
                                'size'      => ['width' => ['breakpoint_base' => 'full']],
                                'spacing'   => [
                                    'padding' => [
                                        'breakpoint_base' => [
                                            'top'    => ['number' => 32, 'unit' => 'px', 'style' => '32px'],
                                            'bottom' => ['number' => 32, 'unit' => 'px', 'style' => '32px'],
                                            'left'   => ['number' => 0, 'unit' => 'px', 'style' => '0px'],
                                            'right'  => ['number' => 0, 'unit' => 'px', 'style' => '0px'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'children' => [
                        [
                            'id' => 101,
                            'data' => [
                                'type' => 'EssentialElements\\Container',
                                'properties' => [
                                    'design' => [
                                        'layout_v2' => ['layout' => 'vertical'],
                                        'container' => [
                                            'width' => ['breakpoint_base' => ['number' => 100, 'unit' => '%', 'style' => '100%']],
                                        ],
                                    ],
                                ],
                            ],
                            'children' => [
                                [
                                    'id' => 102,
                                    'data' => [
                                        'type' => 'EssentialElements\\Heading',
                                        'properties' => [
                                            'content' => ['content' => ['text' => $title, 'tags' => 'h1']],
                                            'design'  => ['spacing' => ['margin_bottom' => ['breakpoint_base' => ['number' => 12, 'unit' => 'px', 'style' => '12px']]]],
                                        ],
                                    ],
                                    'children' => [],
                                ],
                                [
                                    'id' => 103,
                                    'data' => [
                                        'type' => 'EssentialElements\\RichText',
                                        'properties' => [
                                            'content' => ['content' => ['text' => $content_html]],
                                        ],
                                    ],
                                    'children' => [],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        '_nextNodeId' => 104,
        'status'      => 'exported',
    ];
    $layout = json_encode(['tree_json_string' => json_encode($tree)]);

    // Reapply safe meta
    update_post_meta($post_id, '_breakdance_enabled', '1');
    update_post_meta($post_id, 'breakdance_enabled', '1');
    update_post_meta($post_id, '_breakdance_use_builder', '1');
    update_post_meta($post_id, 'breakdance_use_builder', '1');
    update_post_meta($post_id, '_breakdance_template_id', 0);
    update_post_meta($post_id, '_breakdance_template', 0);
    update_post_meta($post_id, '_breakdance_template_override_id', 0);
    update_post_meta($post_id, 'breakdance_template_id', 0);
    update_post_meta($post_id, 'breakdance_template', 0);
    update_post_meta($post_id, '_breakdance_singularity_meta', 'false');
    update_post_meta($post_id, 'singularity_meta', 'false');
    update_post_meta($post_id, '_breakdance_hide_in_design_set', '');
    update_post_meta($post_id, '_breakdance_tags', '');
    update_post_meta($post_id, '_breakdance_dependency_cache', json_encode([
        'scripts' => [], 'inlineScripts' => [], 'styles' => [], 'inlineStyles' => [], 'googleFonts' => []
    ]));
    delete_post_meta($post_id, '_breakdance_css_file_paths_cache');
    // Do NOT write builder JSON. Leave _breakdance_data untouched/cleared.
    delete_post_meta($post_id, '_breakdance_data');

    return true;
}

/**
 * One-time cleanup: remove bad Breakdance meta (builder JSON stored in non-breakdance keys).
 */
add_action('admin_init', function () {
    if (!current_user_can('manage_options')) return;
    $flag = get_option('omtb_breakdance_meta_cleanup_v1');
    if ($flag === 'done') return;

    global $wpdb;
    $rows = $wpdb->get_results("
        SELECT meta_id, post_id, meta_key, meta_value
        FROM {$wpdb->postmeta}
        WHERE meta_key NOT LIKE '_breakdance_%'
          AND (
            meta_key LIKE '%builder%'
            OR meta_key LIKE '%breakdance%'
            OR meta_key LIKE '%layout%'
            OR meta_key LIKE '%json%'
          )
          AND meta_value LIKE '{\"builderElements%';
    ");
    if ($rows) {
        $log = [];
        foreach ($rows as $row) {
            $log[] = [
                'meta_id' => (int) $row->meta_id,
                'post_id' => (int) $row->post_id,
                'meta_key' => $row->meta_key,
                'meta_value' => $row->meta_value,
            ];
            $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $row->meta_id], ['%d']);
        }
        $log_path = OMTB_PLUGIN_DIR . 'backups/bad-breakdance-meta-' . date('Ymd-His') . '.log.json';
        if (!is_dir(dirname($log_path))) {
            wp_mkdir_p(dirname($log_path));
        }
        file_put_contents($log_path, wp_json_encode($log, JSON_PRETTY_PRINT));
    }
    update_option('omtb_breakdance_meta_cleanup_v1', 'done');
});

// ---------- Treweler marker repair ----------
function omtb_repair_treweler_meta(int $post_id): bool {
    $defaults = [
        '_treweler_circle_marker_size' => '24',
        '_treweler_circle_marker_border_width' => '3',
        '_treweler_circle_marker_color' => '#f44336',
        '_treweler_circle_marker_border_color' => '#ffffff',
        '_treweler_circle_marker_use_category_color' => 'close',
        '_treweler_circle_marker_border_use_category_color' => 'close',
    ];
    $changed = false;
    foreach ($defaults as $key => $value) {
        $current = get_post_meta($post_id, $key, true);
        if ($current === '' || $current === null) {
            update_post_meta($post_id, $key, $value);
            $changed = true;
        }
    }
    return $changed;
}

function omtb_collect_treweler_marker_ids(): array {
    global $wpdb;
    $ids = [];
    $ids = array_merge($ids, $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s,%s)",
        'treweler_marker',
        'treweler_markers'
    )));
    $ids = array_merge($ids, $wpdb->get_col("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key LIKE '_treweler_circle_marker_%'"));
    $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
    return $ids;
}

function omtb_repair_all_treweler_markers(): array {
    $ids = omtb_collect_treweler_marker_ids();
    $repaired = 0;
    foreach ($ids as $pid) {
        if (omtb_repair_treweler_meta($pid)) {
            $repaired++;
        }
    }
    // Log to omtb_data
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $wpdb->insert(
        $table,
        [
            'type' => 'treweler_repair',
            'reference_id' => wp_generate_uuid4(),
            'meta' => wp_json_encode([
                'scanned' => count($ids),
                'repaired' => $repaired,
                'run_at' => current_time('mysql'),
            ]),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ],
        ['%s','%s','%s','%s','%s']
    );
    return [
        'scanned' => count($ids),
        'repaired' => $repaired,
    ];
}

// Diagnostic: view Breakdance meta for known-good examples
add_action('admin_menu', function () {
    add_submenu_page(
        null,
        'Breakdance Diagnostics',
        'Breakdance Diagnostics',
        'manage_options',
        'omtb-breakdance-diag',
        function () {
            if (!current_user_can('manage_options')) {
                wp_die('Unauthorized', 403);
            }
            $examples = [
                'Good Post (42403)' => 42403,
                'Good Page (9)' => 9,
            ];
            $export = isset($_GET['export']) ? sanitize_text_field($_GET['export']) : '';
            if ($export) {
                $payload = [];
                foreach ($examples as $label => $pid) {
                    $meta = get_post_meta($pid);
                    if (!$meta) continue;
                    foreach ($meta as $k => $vals) {
                        if (stripos($k, 'breakdance') === false) continue;
                        $val = is_array($vals) ? maybe_unserialize($vals[0]) : $vals;
                        $payload[$pid][$k] = $val;
                    }
                }
                wp_send_json($payload);
            }
            echo '<div class="wrap"><h1>Breakdance Meta Diagnostics</h1><p>These dumps help confirm the exact meta keys Breakdance uses. Do not share publicly.</p>';
            $force_url = add_query_arg([
                'action' => 'omtb_breakdance_diag_export',
                '_wpnonce' => wp_create_nonce('omtb_breakdance_diag_export'),
            ], admin_url('admin-post.php'));
            echo '<p><a class="button button-primary" href="'.esc_url(add_query_arg('export','1')).'">Download JSON (keys + values)</a> &nbsp; <a class="button" href="'.esc_url(rest_url('openmtb/v1/breakdance/diag')).'" target="_blank" rel="noreferrer">REST JSON</a> &nbsp; <a class="button" href="'.esc_url($force_url).'">Force download (admin-post)</a></p>';
            foreach ($examples as $label => $pid) {
                echo '<h2>' . esc_html($label) . ' (ID: ' . intval($pid) . ')</h2>';
                $meta = get_post_meta($pid);
                if (!$meta) {
                    echo '<p>No meta found.</p>';
                    continue;
                }
                echo '<table class="widefat striped"><thead><tr><th>Meta key</th><th>Value (truncated)</th></tr></thead><tbody>';
                foreach ($meta as $k => $vals) {
                    if (stripos($k, 'breakdance') === false) continue;
                    $val = is_array($vals) ? maybe_unserialize($vals[0]) : $vals;
                    $display = print_r($val, true);
                    if (strlen($display) > 400) {
                        $display = substr($display,0,400) . ' ... (truncated)';
                    }
                    echo '<tr><td><code>'.esc_html($k).'</code></td><td><pre style="white-space:pre-wrap;">'.esc_html($display).'</pre></td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div>';
        }
    );
});

// Admin-post fallback to force JSON download with cookies (avoids REST auth edge cases)
add_action('admin_post_omtb_breakdance_diag_export', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized', 403);
    }
    check_admin_referer('omtb_breakdance_diag_export');
    $example_ids = [42403, 9];
    $payload = [];
    foreach ($example_ids as $pid) {
        $meta = get_post_meta($pid);
        if (!$meta) continue;
        foreach ($meta as $k => $vals) {
            if (stripos($k, 'breakdance') === false) continue;
            $val = is_array($vals) ? maybe_unserialize($vals[0]) : $vals;
            $payload[$pid][$k] = $val;
        }
    }
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="breakdance-meta.json"');
    echo wp_json_encode($payload, JSON_PRETTY_PRINT);
    exit;
});

/**
 * Admin tools: dump and cleanup Breakdance meta to fix io-ts errors.
 * NOTE: We never touch _breakdance_data; only rogue/bad keys.
 */
function omtb_cleanup_breakdance_meta_for_post(int $post_id): array {
    global $wpdb;
    $deleted = 0;
    if (!$post_id) return ['deleted' => 0];

    // Delete meta rows with builderElements in value (but not _breakdance_data)
    $bad_rows = $wpdb->get_col($wpdb->prepare(
        "SELECT meta_id FROM {$wpdb->postmeta}
         WHERE post_id = %d
           AND meta_key != %s
           AND meta_value LIKE %s",
        $post_id,
        '_breakdance_data',
        '%\"builderElements\"%'
    ));
    if ($bad_rows) {
        foreach ($bad_rows as $mid) {
            $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $mid], ['%d']);
            $deleted++;
        }
    }

    // Delete known bad keys
    $bad_keys = ['builderElements','builder_data','breakdanceBuilder','layout_json'];
    foreach ($bad_keys as $k) {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s",
            $post_id,
            $k
        ));
        if ($ids) {
            foreach ($ids as $mid) {
                $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $mid], ['%d']);
                $deleted++;
            }
        }
    }

    // Normalize singularity meta
    $wpdb->update(
        $wpdb->postmeta,
        ['meta_value' => 'false'],
        ['post_id' => $post_id, 'meta_key' => '_breakdance_singularity_meta'],
        ['%s'],
        ['%d','%s']
    );
    $wpdb->update(
        $wpdb->postmeta,
        ['meta_value' => 'false'],
        ['post_id' => $post_id, 'meta_key' => 'breakdance_singularity_meta'],
        ['%s'],
        ['%d','%s']
    );
    $wpdb->update(
        $wpdb->postmeta,
        ['meta_value' => 'false'],
        ['post_id' => $post_id, 'meta_key' => 'singularity_meta'],
        ['%s'],
        ['%d','%s']
    );

    return ['deleted' => $deleted];
}

add_action('admin_post_omtb_dump_breakdance_meta', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized', 403);
    }
    $post_id = intval($_GET['post_id'] ?? 0);
    if (!$post_id) {
        wp_die('Missing post_id', 400);
    }
    $meta = get_post_meta($post_id);
    $filtered = [];
    foreach ($meta as $k => $vals) {
        if (stripos($k, 'breakdance') !== false || stripos($k, 'singularity') !== false || stripos($k, 'builder') !== false) {
            $filtered[$k] = $vals;
        }
    }
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    echo wp_json_encode([
        'post_id' => $post_id,
        'meta' => $filtered,
    ], JSON_PRETTY_PRINT);
    exit;
});

add_action('admin_post_omtb_cleanup_breakdance_meta', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized', 403);
    }
    $post_id = intval($_GET['post_id'] ?? 0);
    if (!$post_id) {
        wp_die('Missing post_id', 400);
    }
    $result = omtb_cleanup_breakdance_meta_for_post($post_id);
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    echo wp_json_encode(['post_id' => $post_id, 'deleted' => $result['deleted']], JSON_PRETTY_PRINT);
    exit;
});


// Admin: row action to convert a post to Breakdance using default template
add_filter('post_row_actions', function ($actions, $post) {
    if (!current_user_can('edit_post', $post->ID)) return $actions;
    $nonce = wp_create_nonce('omtb_breakdance_convert');
    $url = add_query_arg([
        'action' => 'omtb_breakdance_convert',
        'post_id' => $post->ID,
        '_wpnonce' => $nonce,
    ], admin_url('admin-post.php'));
    $actions['omtb_breakdance_convert'] = '<a href="'.esc_url($url).'">Convert to Breakdance</a>';
    return $actions;
}, 10, 2);

add_action('admin_post_omtb_breakdance_convert', function () {
    $post_id = intval($_GET['post_id'] ?? 0);
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_die('Unauthorized', 403);
    }
    check_admin_referer('omtb_breakdance_convert');
    $template_id = (int) get_option('omtb_breakdance_template_id', 43027);
    if (!$template_id) {
        $template_id = 43027;
        update_option('omtb_breakdance_template_id', $template_id);
    }
    if ($post_id) {
        $updated = omtb_apply_breakdance_template([$post_id], $template_id);
        $redirect_url = add_query_arg([
            'converted'=> count($updated),
            'omtb_template'=>$template_id
        ], wp_get_referer() ?: admin_url('edit.php'));
        wp_redirect($redirect_url);
        exit;
    }
    wp_redirect(wp_get_referer() ?: admin_url('edit.php'));
    exit;
});

// Breakdance helper: apply template to posts (single or all modified today)
add_action('rest_api_init', function () {
    register_rest_route('openmtb/v1', '/breakdance/apply-template', [
        'methods'  => 'POST',
        'callback' => function (WP_REST_Request $req) {
            if (!current_user_can('manage_options')) {
                return new WP_Error('forbidden', 'Unauthorized', ['status' => 403]);
            }
            $default_template = (int) get_option('omtb_breakdance_template_id', 43027);
            if (!$default_template) {
                update_option('omtb_breakdance_template_id', 43027);
                $default_template = 43027;
            }
            $template_id = intval($req->get_param('template_id') ?: $default_template);
            $today_only = filter_var($req->get_param('today'), FILTER_VALIDATE_BOOLEAN);
            $ids_param = $req->get_param('post_ids');
            $post_ids = [];
            if (is_array($ids_param)) {
                $post_ids = array_map('intval', $ids_param);
            } elseif (is_string($ids_param)) {
                $post_ids = array_map('intval', array_filter(array_map('trim', explode(',', $ids_param))));
            }
            if ($today_only) {
                $q = new WP_Query([
                    'post_type' => 'post',
                    'post_status' => ['publish','draft'],
                    'date_query' => [
                        [
                            'after' => 'today',
                            'inclusive' => true,
                        ],
                    ],
                    'posts_per_page' => 500,
                    'fields' => 'ids',
                ]);
                if ($q->posts) {
                    $post_ids = array_merge($post_ids, $q->posts);
                }
            }
            $post_ids = array_values(array_unique(array_filter($post_ids)));
            if (!$template_id || empty($post_ids)) {
                return new WP_Error('bad_request', 'Missing template_id or post_ids', ['status' => 400]);
            }
            $updated = omtb_apply_breakdance_template($post_ids, $template_id);
            return [
                'applied_template' => $template_id,
                'updated_posts' => $updated,
                'count' => count($updated),
            ];
        },
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
    ]);

    // Diagnostics: return Breakdance meta for given IDs (default: 42403, 9)
    register_rest_route('openmtb/v1', '/breakdance/diag', [
        'methods'  => 'GET',
        'callback' => function (WP_REST_Request $req) {
            if (!current_user_can('manage_options')) {
                return new WP_Error('forbidden', 'Unauthorized', ['status' => 403]);
            }
            $ids_param = $req->get_param('ids');
            $ids = [];
            if ($ids_param) {
                if (is_array($ids_param)) {
                    $ids = array_map('intval', $ids_param);
                } else {
                    $ids = array_map('intval', array_filter(array_map('trim', explode(',', $ids_param))));
                }
            }
            if (!$ids) {
                $ids = [42403, 9];
            }
            $payload = [];
            foreach ($ids as $pid) {
                $meta = get_post_meta($pid);
                if (!$meta) continue;
                foreach ($meta as $k => $vals) {
                    if (stripos($k, 'breakdance') === false) continue;
                    $val = is_array($vals) ? maybe_unserialize($vals[0]) : $vals;
                    $payload[$pid][$k] = $val;
                }
            }
            return $payload;
        },
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
    ]);
});

// Ensure default Breakdance template option exists
add_action('init', function () {
    if (!get_option('omtb_breakdance_template_id')) {
        update_option('omtb_breakdance_template_id', 43027);
    }
});

/**
 * Normalize Breakdance meta for current post to avoid io-ts decoding issues.
 */
function omtb_normalize_breakdance_meta(int $post_id): void {
    // Remove any numeric/true singularity flags
    delete_post_meta($post_id, '_breakdance_singularity_meta');
    delete_post_meta($post_id, 'breakdance_singularity_meta');
    delete_post_meta($post_id, 'singularity_meta');
    update_post_meta($post_id, '_breakdance_singularity_meta', 'false');
    update_post_meta($post_id, 'singularity_meta', 'false');
    // Clear stale template overrides if mismatched
    $tpl = get_post_meta($post_id, '_breakdance_template', true);
    if (is_numeric($tpl) && intval($tpl) !== 0) {
        update_post_meta($post_id, '_breakdance_template', 0);
        update_post_meta($post_id, '_breakdance_template_id', 0);
        update_post_meta($post_id, '_breakdance_template_override_id', 0);
        update_post_meta($post_id, 'breakdance_template', 0);
        update_post_meta($post_id, 'breakdance_template_id', 0);
    }
    // Ensure builder flags exist
    update_post_meta($post_id, '_breakdance_enabled', '1');
    update_post_meta($post_id, '_breakdance_use_builder', '1');
}

function omtb_normalize_all_breakdance_documents() {
    // normalize default template if present
    $default_tpl = (int) get_option('omtb_breakdance_template_id', 43027);
    if ($default_tpl) {
        omtb_normalize_breakdance_meta($default_tpl);
    }
    // normalize all breakdance_template posts
    $q = new WP_Query([
        'post_type' => 'breakdance_template',
        'post_status' => ['publish','draft','private','pending'],
        'posts_per_page' => 100,
        'fields' => 'ids',
    ]);
    if ($q->posts) {
        foreach ($q->posts as $pid) {
            omtb_normalize_breakdance_meta((int) $pid);
        }
    }
}

add_action('admin_init', function () {
    if (isset($_GET['post'])) {
        $pid = intval($_GET['post']);
        if ($pid) {
            omtb_normalize_breakdance_meta($pid);
        }
    }
});

// Normalize when loading Breakdance builder via front-end (?breakdance=builder&id=)
add_action('template_redirect', function () {
    if (isset($_GET['breakdance'], $_GET['id']) && $_GET['breakdance'] === 'builder') {
        $pid = intval($_GET['id']);
        if ($pid) {
            omtb_normalize_breakdance_meta($pid);
        }
    }
});

// Post edit screen button (submit box) to convert current post
add_action('post_submitbox_misc_actions', function () {
    if (!current_user_can('manage_options')) return;
    global $post;
    $nonce = wp_create_nonce('omtb_breakdance_convert');
    $url = add_query_arg([
        'action' => 'omtb_breakdance_convert',
        'post_id' => $post->ID,
        '_wpnonce' => $nonce,
    ], admin_url('admin-post.php'));
    echo '<div class="misc-pub-section"><a class="button button-secondary" href="'.esc_url($url).'">Convert to Breakdance</a></div>';
});

// Bulk action to convert selected posts to Breakdance default template
add_filter('bulk_actions-edit-post', function ($bulk_actions) {
    if (current_user_can('edit_posts')) {
        $bulk_actions['omtb_breakdance_convert_bulk'] = 'Convert to Breakdance';
    }
    return $bulk_actions;
});

add_filter('handle_bulk_actions-edit-post', function ($redirect, $doaction, $post_ids) {
    if ($doaction !== 'omtb_breakdance_convert_bulk') return $redirect;
    if (!current_user_can('edit_posts')) return $redirect;
    $template_id = (int) get_option('omtb_breakdance_template_id', 43027);
    if (!$template_id) {
        $template_id = 43027;
        update_option('omtb_breakdance_template_id', $template_id);
    }
    $updated_posts = omtb_apply_breakdance_template((array) $post_ids, $template_id);
    $redirect = add_query_arg('omtb_breakdance_bulk', count($updated_posts), $redirect);
    return $redirect;
}, 10, 3);

// Admin notice for conversions
add_action('admin_notices', function () {
    if (!is_admin()) return;
    if (isset($_GET['converted']) && isset($_GET['omtb_template'])) {
        $count = intval($_GET['converted']);
        $template = intval($_GET['omtb_template']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>Breakdance template %d applied to %d post(s).</p></div>',
            $template,
            $count
        );
    }
    if (isset($_GET['omtb_breakdance_bulk'])) {
        $count = intval($_GET['omtb_breakdance_bulk']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>Breakdance bulk convert applied to %d post(s).</p></div>',
            $count
        );
    }
});

/**
 * REST: Route preview payload (path + markers + meta). Regenerates preview from GPX if missing.
 */
add_action('rest_api_init', function () {
    register_rest_route('openmtb/v1', '/route-preview', [
        'methods' => 'GET',
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
        'callback' => function (WP_REST_Request $request) {
            $id = intval($request->get_param('id'));
            if (!$id) {
                return new WP_Error('omtb_missing_route', 'Missing route id', ['status' => 400]);
            }
            $route = omtb_get_route_by_id($id);
            if (!$route) {
                return new WP_Error('omtb_route_not_found', 'Route not found', ['status' => 404]);
            }
            $attachment_id = (int) $route->attachment_id;
            $preview = $route->preview ? json_decode($route->preview, true) : [];
            // Fallback to stored path meta if preview missing
            if ((!$preview || !is_array($preview) || count($preview) < 2) && $attachment_id) {
                $path_meta = get_post_meta($attachment_id, '_omtb_gpx_path', true);
                $path_decoded = $path_meta ? json_decode($path_meta, true) : [];
                if (is_array($path_decoded) && count($path_decoded) > 1) {
                    $preview = $path_decoded;
                }
            }
            // Regenerate preview if empty and file exists, and persist it
            if ((!$preview || !is_array($preview) || count($preview) < 2) && $attachment_id) {
                $file = get_attached_file($attachment_id);
                if ($file && file_exists($file)) {
                    $content = file_get_contents($file);
                    if ($content) {
                        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                        $metrics = omtb_parse_route_by_ext($attachment_id, $ext, $content);
                        if ($metrics && !empty($metrics['preview'])) {
                            $preview = $metrics['preview'];
                            $hash = get_post_meta($attachment_id, '_omtb_gpx_hash', true) ?: sha1($content);
                            omtb_upsert_route_record($attachment_id, $hash, $metrics);
                            // persist regenerated preview
                            global $wpdb;
                            $table = omtb_routes_table_name();
                            $wpdb->update($table, ['preview' => wp_json_encode(array_slice($preview, 0, 5000))], ['id' => $id], ['%s'], ['%d']);
                        }
                    }
                }
            }
            $categories = wp_get_object_terms($attachment_id, 'omtb_route_cat', ['fields' => 'names']);
            $download_url = $attachment_id ? (wp_get_attachment_url($attachment_id) ?: '') : '';
            $post = null;
            if (!empty($route->post_id)) {
                $post_obj = get_post((int) $route->post_id);
                if ($post_obj) {
                    $post = [
                        'id' => $post_obj->ID,
                        'title' => get_the_title($post_obj),
                        'edit_link' => get_edit_post_link($post_obj) ?: '',
                        'link' => get_permalink($post_obj),
                    ];
                }
            }
            $transcripts = function_exists('omtb_get_transcripts_for_route') ? omtb_get_transcripts_for_route($id, 10) : [];
            return [
                'id' => $id,
                'name' => $route->name ?: '',
                'status' => $route->status ?: '',
                'surface_type' => $route->surface_type ?: '',
                'categories' => array_values(array_filter($categories ?: [])),
                'distance_km' => $route->distance_km,
                'elevation_gain_m' => $route->elevation_gain_m,
                'preview' => $preview,
                'download_url' => $download_url,
                'post' => $post,
                'markers' => omtb_get_route_markers_payload($id),
                'transcripts' => $transcripts,
            ];
        },
    ]);
});

add_action('wp_ajax_omtb_route_path', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing'], 400);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $route = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $route_id));
    if (!$route) {
        wp_send_json_error(['message' => 'Route not found'], 404);
    }
    $path = get_post_meta($route->attachment_id, '_omtb_gpx_path', true);
    $decoded = $path ? json_decode($path, true) : [];
    if (!$decoded && $route->preview) {
        $decoded = json_decode($route->preview, true) ?: [];
    }
    if (!$decoded || !is_array($decoded)) {
        wp_send_json_error(['message' => 'Route path missing'], 400);
    }
    $limited = array_values($decoded);
    if (count($limited) > 2000) {
        $limited = array_slice($limited, 0, 2000);
    }
    wp_send_json_success([
        'path' => $limited,
        'name' => $route->name ?: ('Route #'.$route->id),
    ]);
});

add_action('wp_ajax_omtb_route_trim', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    $start_pct = isset($_POST['start_pct']) ? max(0, min(95, (float) $_POST['start_pct'])) : 0;
    $end_pct = isset($_POST['end_pct']) ? max($start_pct + 1, min(100, (float) $_POST['end_pct'])) : 100;
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing'], 400);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $route = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $route_id));
    if (!$route) {
        wp_send_json_error(['message' => 'Route not found'], 404);
    }
    $path_meta = get_post_meta($route->attachment_id, '_omtb_gpx_path', true);
    $path = $path_meta ? json_decode($path_meta, true) : [];
    if (!$path && $route->preview) {
        $path = json_decode($route->preview, true) ?: [];
    }
    if (!$path || !is_array($path) || count($path) < 3) {
        wp_send_json_error(['message' => 'Route path missing or too short'], 400);
    }
    $trimmed = omtb_trim_route_path($path, $start_pct, $end_pct);
    if (!$trimmed || count($trimmed) < 2) {
        wp_send_json_error(['message' => 'Unable to trim route with selected range'], 400);
    }
    $new_distance = omtb_calculate_path_distance($trimmed);
    $ratio = ($route->distance_km > 0 && $new_distance > 0) ? min(1, $new_distance / $route->distance_km) : 1;
    $new_duration = $route->duration_s ? (int) max(60, round($route->duration_s * $ratio)) : 0;
    $metrics = [
        'distance_km'      => $new_distance,
        'elevation_gain_m' => round((float) $route->elevation_gain_m * $ratio, 1),
        'elevation_loss_m' => round((float) $route->elevation_loss_m * $ratio, 1),
        'duration_s'       => $new_duration,
        'avg_speed_kmh'    => ($new_duration > 0 ? round($new_distance / ($new_duration / 3600), 3) : 0),
        'start_lat'        => $trimmed[0][0] ?? null,
        'start_lng'        => $trimmed[0][1] ?? null,
        'end_lat'          => $trimmed[count($trimmed) - 1][0] ?? null,
        'end_lng'          => $trimmed[count($trimmed) - 1][1] ?? null,
        'path'             => $trimmed,
        'points_count'     => count($trimmed),
    ];
    update_post_meta($route->attachment_id, '_omtb_gpx_path', wp_json_encode($trimmed));
    update_post_meta($route->attachment_id, '_omtb_gpx_distance', $metrics['distance_km']);
    update_post_meta($route->attachment_id, '_omtb_gpx_gain', $metrics['elevation_gain_m']);
    update_post_meta($route->attachment_id, '_omtb_gpx_loss', $metrics['elevation_loss_m']);
    omtb_upsert_route_record($route->attachment_id, $route->hash, $metrics);
    omtb_route_history_log($route_id, $route->attachment_id, $route->status, $route->status, sprintf('Trimmed to %d%%–%d%%', (int)$start_pct, (int)$end_pct));
    $preview = wp_json_encode(array_slice($trimmed, 0, 200));
    wp_send_json_success([
        'distance' => $metrics['distance_km'],
        'preview'  => rawurlencode($preview),
    ]);
});

add_action('wp_ajax_omtb_route_get_detail', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing'], 400);
    }
    $route = omtb_get_route_by_id($route_id);
    if (!$route) {
        wp_send_json_error(['message' => 'Route not found'], 404);
    }
    $attachment_id = (int) $route->attachment_id;
    $categories = wp_get_object_terms($attachment_id, 'omtb_route_cat', ['fields' => 'names']);
    $allow_download = get_post_meta($attachment_id, '_omtb_route_download', true);
    $post = null;
    if (!empty($route->post_id)) {
        $post_obj = get_post((int) $route->post_id);
        if ($post_obj) {
            $post = [
                'id'        => $post_obj->ID,
                'title'     => get_the_title($post_obj),
                'edit_link' => get_edit_post_link($post_obj) ?: '',
            ];
        }
    }
    $is_generated_name = omtb_is_generated_route_name($route->name ?: '');
    $suggested_name = '';
    $suggest_context = [
        'post_title'   => $post['title'] ?? '',
        'region_local' => $route->region_local ?? '',
        'region_city'  => $route->region_city ?? '',
        'region_state' => $route->region_state ?? '',
        'distance_km'  => $route->distance_km ?? 0,
        'surface_type' => $route->surface_type ?? '',
    ];
    $candidate_name = omtb_build_route_name($suggest_context);
    if ($candidate_name && strcasecmp($candidate_name, $route->name ?: '') !== 0 && strtolower($candidate_name) !== 'route') {
        $suggested_name = $candidate_name;
    }
    $preview_points = $route->preview ? json_decode($route->preview, true) : [];
    $markers = omtb_get_route_markers_payload($route_id);
    $download_url = $attachment_id ? (wp_get_attachment_url($attachment_id) ?: '') : '';
    wp_send_json_success([
        'id' => $route_id,
        'name' => $route->name ?: '',
        'categories' => array_values(array_filter($categories ?: [])),
        'allow_download' => $allow_download,
        'post' => $post,
        'is_generated_name' => $is_generated_name,
        'suggested_name' => $suggested_name,
        'preview' => $preview_points,
        'preview_encoded' => $preview_points ? rawurlencode(wp_json_encode($preview_points)) : '',
        'markers' => $markers,
        'download_url' => $download_url,
    ]);
});

add_action('wp_ajax_omtb_route_modal_update', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing'], 400);
    }
    $route = omtb_get_route_by_id($route_id);
    if (!$route) {
        wp_send_json_error(['message' => 'Route not found'], 404);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $data = [];
    $formats = [];
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    if ($name) {
        $data['name'] = $name;
        $formats[] = '%s';
    }
    $post_id_raw = $_POST['post_id'] ?? null;
    $post_id = intval($post_id_raw);
    if ($post_id > 0 && get_post($post_id)) {
        $data['post_id'] = $post_id;
        $formats[] = '%d';
    } elseif ($post_id_raw !== null && $post_id === 0) {
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET post_id = NULL WHERE id = %d", $route_id));
    }
    if ($data) {
        $wpdb->update($table, $data, ['id' => $route_id], $formats, ['%d']);
    }
    $attachment_id = (int) $route->attachment_id;
    $categories = sanitize_text_field(wp_unslash($_POST['categories'] ?? ''));
    $cat_terms = array_values(array_filter(array_map('trim', explode(',', $categories))));
    $allow_download_flag = (isset($_POST['allow_download']) && $_POST['allow_download'] === '1') ? '1' : '0';
    $attachment_url = '';
    if ($attachment_id) {
        if ($cat_terms) {
            wp_set_object_terms($attachment_id, $cat_terms, 'omtb_route_cat');
        } else {
            wp_set_object_terms($attachment_id, [], 'omtb_route_cat');
        }
        update_post_meta($attachment_id, '_omtb_route_download', $allow_download_flag);
        $attachment_url = wp_get_attachment_url($attachment_id) ?: '';
    }
    $updated_route = omtb_get_route_by_id($route_id);
    $response_post = null;
    if (!empty($updated_route->post_id)) {
        $post_obj = get_post((int) $updated_route->post_id);
        if ($post_obj) {
            $response_post = [
                'id'        => $post_obj->ID,
                'title'     => get_the_title($post_obj),
                'edit_link' => get_edit_post_link($post_obj) ?: '',
            ];
        }
    }
    $renamed = false;
    $suggested_name = '';
    if ($updated_route) {
        $context = [
            'post_title'   => $response_post['title'] ?? '',
            'region_local' => $updated_route->region_local ?? '',
            'region_city'  => $updated_route->region_city ?? '',
            'region_state' => $updated_route->region_state ?? '',
            'distance_km'  => $updated_route->distance_km ?? 0,
            'surface_type' => $updated_route->surface_type ?? '',
        ];
        $suggested_name = omtb_build_route_name($context);
        if (omtb_is_generated_route_name($updated_route->name) && $suggested_name && strcasecmp($suggested_name, $updated_route->name) !== 0 && strtolower($suggested_name) !== 'route') {
            $wpdb->update($table, ['name' => $suggested_name], ['id' => $route_id], ['%s'], ['%d']);
            update_post_meta($attachment_id, '_omtb_gpx_name', $suggested_name);
            omtb_route_history_log($route_id, $attachment_id, $updated_route->status ?? 'active', $updated_route->status ?? 'active', 'Auto renamed to '.$suggested_name);
            $updated_route->name = $suggested_name;
            $renamed = true;
        }
    }
    wp_send_json_success([
        'name'          => $renamed ? $suggested_name : ($name ?: ($route->name ?: '')),
        'post'          => $response_post,
        'categories'    => $cat_terms,
        'allow_download' => $allow_download_flag,
        'download_url'  => $attachment_url,
        'suggested_name' => $renamed ? '' : $suggested_name,
        'is_generated_name' => omtb_is_generated_route_name($updated_route->name ?? ''),
    ]);
});

add_action('wp_ajax_omtb_route_add_poi_ajax', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    $title = sanitize_text_field($_POST['title'] ?? '');
    $latlng_raw = sanitize_text_field($_POST['latlng'] ?? '');
    $icon = sanitize_text_field($_POST['icon'] ?? 'marker');
    $category = sanitize_text_field($_POST['category'] ?? '');
    $marker_post = intval($_POST['marker_post'] ?? 0);
    if (!$route_id || !$latlng_raw) {
        wp_send_json_error(['message' => 'Missing route or lat,lng'], 400);
    }
    $coords = omtb_cast_latlng($latlng_raw);
    if (!$coords) {
        wp_send_json_error(['message' => 'Invalid lat,lng'], 400);
    }
    $poi_id = wp_insert_post([
        'post_title' => $title ?: 'POI',
        'post_type' => 'omtb_marker',
        'post_status' => 'publish',
    ]);
    if (is_wp_error($poi_id) || !$poi_id) {
        wp_send_json_error(['message' => 'Could not save POI'], 500);
    }
    update_post_meta($poi_id, '_omtb_marker_lat', $coords['lat']);
    update_post_meta($poi_id, '_omtb_marker_lng', $coords['lng']);
    update_post_meta($poi_id, '_omtb_marker_type', 'poi');
    update_post_meta($poi_id, '_omtb_marker_role', 'poi');
    update_post_meta($poi_id, '_omtb_marker_route', $route_id);
    update_post_meta($poi_id, '_omtb_marker_icon', $icon);
    if ($category) update_post_meta($poi_id, '_omtb_marker_category', $category);
    if ($marker_post) update_post_meta($poi_id, '_omtb_marker_post', $marker_post);
    wp_send_json_success([
        'message' => 'POI saved',
        'pois' => omtb_get_route_pois($route_id),
        'markers' => omtb_get_route_markers_payload($route_id),
    ]);
});

add_action('wp_ajax_omtb_route_delete_poi', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $poi_id = intval($_POST['poi_id'] ?? 0);
    if (!$poi_id) {
        wp_send_json_error(['message' => 'POI missing'], 400);
    }
    $route_id = (int) get_post_meta($poi_id, '_omtb_marker_route', true);
    if ($route_id) {
        wp_delete_post($poi_id, true);
        wp_send_json_success([
            'message' => 'POI deleted',
            'pois' => omtb_get_route_pois($route_id),
            'markers' => omtb_get_route_markers_payload($route_id),
        ]);
    }
    wp_delete_post($poi_id, true);
    wp_send_json_success(['message' => 'POI deleted', 'pois' => []]);
});

// Update marker/POI metadata (title/icon/coords) while staying attached to the route
add_action('wp_ajax_omtb_route_update_marker', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $marker_id = intval($_POST['marker_id'] ?? 0);
    $route_id = intval($_POST['route_id'] ?? 0);
    $title = sanitize_text_field($_POST['title'] ?? '');
    $latlng_raw = sanitize_text_field($_POST['latlng'] ?? '');
    $icon = sanitize_text_field($_POST['icon'] ?? 'marker');
    $category = sanitize_text_field($_POST['category'] ?? '');
    $marker_post = intval($_POST['marker_post'] ?? 0);
    if (!$marker_id || !$route_id || !$latlng_raw) {
        wp_send_json_error(['message' => 'Missing marker, route, or lat/lng'], 400);
    }
    $route_for_marker = (int) get_post_meta($marker_id, '_omtb_marker_route', true);
    if ($route_for_marker && $route_for_marker !== $route_id) {
        wp_send_json_error(['message' => 'Marker not attached to this route'], 400);
    }
    $coords = omtb_cast_latlng($latlng_raw);
    if (!$coords) {
        wp_send_json_error(['message' => 'Invalid lat,lng'], 400);
    }
    wp_update_post([
        'ID' => $marker_id,
        'post_title' => $title ?: 'POI',
    ]);
    update_post_meta($marker_id, '_omtb_marker_lat', $coords['lat']);
    update_post_meta($marker_id, '_omtb_marker_lng', $coords['lng']);
    update_post_meta($marker_id, '_omtb_marker_icon', $icon);
    update_post_meta($marker_id, '_omtb_marker_route', $route_id);
    if ($category) update_post_meta($marker_id, '_omtb_marker_category', $category);
    if ($marker_post) update_post_meta($marker_id, '_omtb_marker_post', $marker_post);
    wp_send_json_success([
        'message' => 'Marker updated',
        'markers' => omtb_get_route_markers_payload($route_id),
    ]);
});

// Rebuild and persist route preview from attached GPX/Geo file
add_action('wp_ajax_omtb_route_rebuild_preview', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Missing route id'], 400);
    }
    $route = omtb_get_route_by_id($route_id);
    if (!$route) {
        wp_send_json_error(['message' => 'Route not found'], 404);
    }
    $attachment_id = (int) $route->attachment_id;
    if (!$attachment_id) {
        wp_send_json_error(['message' => 'Route has no attachment'], 400);
    }
    $file = get_attached_file($attachment_id);
    if (!$file || !file_exists($file)) {
        wp_send_json_error(['message' => 'Attachment file missing'], 400);
    }
    $content = file_get_contents($file);
    if (!$content) {
        wp_send_json_error(['message' => 'Unable to read file'], 400);
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $metrics = omtb_parse_route_by_ext($attachment_id, $ext, $content);
    $preview_points = [];
    if (!empty($metrics['preview'])) {
        $preview_points = $metrics['preview'];
    } elseif (!empty($metrics['path'])) {
        $preview_points = $metrics['path'];
    }
    if (!$metrics || empty($preview_points)) {
        wp_send_json_error(['message' => 'Could not parse preview from file'], 400);
    }
    $preview = $preview_points;
    $hash = get_post_meta($attachment_id, '_omtb_gpx_hash', true) ?: sha1($content);
    omtb_upsert_route_record($attachment_id, $hash, $metrics);
    // persist preview
    global $wpdb;
    $table = omtb_routes_table_name();
    $wpdb->update($table, ['preview' => wp_json_encode(array_slice($preview, 0, 5000))], ['id' => $route_id], ['%s'], ['%d']);
    wp_send_json_success([
        'message' => 'Preview rebuilt',
        'preview' => $preview,
        'markers' => omtb_get_route_markers_payload($route_id),
    ]);
});

// Bulk rebuild previews for all routes (admin-post)
add_action('admin_post_omtb_rebuild_previews_all', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_rebuild_previews_all');
    @set_time_limit(90);
    global $wpdb;
    $table = omtb_routes_table_name();
    $routes = $wpdb->get_results("SELECT id, attachment_id FROM {$table} ORDER BY id DESC");
    $rebuilt = 0;
    $skipped = 0;
    if ($routes) {
        foreach ($routes as $route) {
            $attachment_id = (int) $route->attachment_id;
    if (!$attachment_id) {
        $skipped++;
        continue;
    }
    $file = get_attached_file($attachment_id);
            if (!$file || !file_exists($file)) {
                $skipped++;
                continue;
            }
    $content = file_get_contents($file);
    if (!$content) {
        $skipped++;
        continue;
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $metrics = omtb_parse_route_by_ext($attachment_id, $ext, $content);
    if (!empty($metrics['path'])) {
        update_post_meta($attachment_id, '_omtb_gpx_path', wp_json_encode($metrics['path']));
    }
    $preview_points = [];
    if (!empty($metrics['preview'])) {
        $preview_points = $metrics['preview'];
    } elseif (!empty($metrics['path'])) {
        $preview_points = $metrics['path'];
    }
    if (!$metrics || empty($preview_points)) {
        $skipped++;
        continue;
    }
    $preview = array_slice($preview_points, 0, 5000);
    $hash = get_post_meta($attachment_id, '_omtb_gpx_hash', true) ?: sha1($content);
    omtb_upsert_route_record($attachment_id, $hash, $metrics);
    $wpdb->update($table, ['preview' => wp_json_encode($preview)], ['id' => (int)$route->id], ['%s'], ['%d']);
    $rebuilt++;
}
    }
    $note = rawurlencode("Preview rebuild complete: {$rebuilt} updated, {$skipped} skipped.");
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => $note], admin_url('admin.php')));
    exit;
});

// Post edit meta box: post markers + attach to route
add_action('add_meta_boxes', function () {
    add_meta_box('omtb_post_markers', 'OpenMTB Markers', function ($post) {
        if (!current_user_can('manage_options')) {
            echo '<p>Unauthorized.</p>';
            return;
        }
        $post_id = (int) $post->ID;
        $existing = get_post_meta($post_id, '_omtb_post_marker', true);
        $route_id = get_post_meta($post_id, '_omtb_post_route', true);
        $nonce = wp_create_nonce('omtb_post_marker_'.$post_id);
        ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <input type="hidden" id="omtb-post-marker-nonce" value="<?php echo esc_attr($nonce); ?>" />
          <label>Marker title<input type="text" id="omtb-post-marker-title" value="<?php echo esc_attr($existing['title'] ?? get_the_title($post_id)); ?>" style="width:100%;" /></label>
          <label>Lat,Lng<input type="text" id="omtb-post-marker-latlng" value="<?php echo esc_attr($existing['latlng'] ?? ''); ?>" placeholder="35.12,-82.33" style="width:100%;" /></label>
          <label>Icon<input type="text" id="omtb-post-marker-icon" value="<?php echo esc_attr($existing['icon'] ?? 'marker'); ?>" style="width:100%;" /></label>
          <label>Route ID (optional link)<input type="number" id="omtb-post-marker-route" value="<?php echo esc_attr($route_id ?: ''); ?>" style="width:100%;" /></label>
          <button type="button" class="button" id="omtb-post-marker-save">Save marker</button>
          <div id="omtb-post-marker-status" style="color:#555;"></div>
        </div>
        <script>
        (function(){
          const saveBtn = document.getElementById('omtb-post-marker-save');
          const status = document.getElementById('omtb-post-marker-status');
          function ajax(action, data){
            return fetch(ajaxurl, {
              method:'POST',
              headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},
              body: new URLSearchParams(Object.assign({ action: action }, data))
            }).then(r=>r.json());
          }
          if (saveBtn) {
            saveBtn.addEventListener('click', function(){
              const postId = <?php echo intval($post_id); ?>;
              const title = document.getElementById('omtb-post-marker-title').value;
              const latlng = document.getElementById('omtb-post-marker-latlng').value;
              const icon = document.getElementById('omtb-post-marker-icon').value;
              const route = document.getElementById('omtb-post-marker-route').value;
              status.textContent = 'Saving...';
              ajax('omtb_post_marker_save', {
                nonce: document.getElementById('omtb-post-marker-nonce').value,
                post_id: postId,
                title: title,
                latlng: latlng,
                icon: icon,
                route_id: route
              }).then(function(res){
                status.textContent = res && res.success ? 'Saved.' : (res && res.data && res.data.message ? res.data.message : 'Save failed');
              }).catch(function(){ status.textContent = 'Request failed'; });
            });
          }
        })();
        </script>
        <?php
    }, ['post','page'], 'side', 'high');
});

add_action('wp_ajax_omtb_post_marker_save', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    $post_id = intval($_POST['post_id'] ?? 0);
    $nonce = sanitize_text_field($_POST['nonce'] ?? '');
    if (!$post_id || !wp_verify_nonce($nonce, 'omtb_post_marker_'.$post_id)) {
        wp_send_json_error(['message' => 'Bad nonce'], 400);
    }
    $title = sanitize_text_field($_POST['title'] ?? '');
    $latlng = sanitize_text_field($_POST['latlng'] ?? '');
    $icon = sanitize_text_field($_POST['icon'] ?? 'marker');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$latlng) {
        wp_send_json_error(['message' => 'Lat,lng required'], 400);
    }
    $coords = omtb_cast_latlng($latlng);
    if (!$coords) {
        wp_send_json_error(['message' => 'Invalid lat,lng'], 400);
    }
    $payload = [
        'title' => $title ?: get_the_title($post_id),
        'latlng' => $latlng,
        'lat' => $coords['lat'],
        'lng' => $coords['lng'],
        'icon' => $icon ?: 'marker',
    ];
    update_post_meta($post_id, '_omtb_post_marker', $payload);
    if ($route_id) {
        update_post_meta($post_id, '_omtb_post_route', $route_id);
        // also add as marker to route for visibility
        wp_insert_post([
            'post_title' => $payload['title'],
            'post_type' => 'omtb_marker',
            'post_status' => 'publish',
            'meta_input' => [
                '_omtb_marker_lat' => $coords['lat'],
                '_omtb_marker_lng' => $coords['lng'],
                '_omtb_marker_role' => 'post',
                '_omtb_marker_route' => $route_id,
                '_omtb_marker_icon' => $payload['icon'],
                '_omtb_marker_post' => $post_id,
            ],
        ]);
    }
    wp_send_json_success(['message' => 'Saved']);
});

// Export routes (CSV or GeoJSON)
add_action('admin_post_omtb_export_routes', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_export_routes');
    $format = isset($_GET['format']) ? sanitize_text_field($_GET['format']) : 'csv';
    global $wpdb;
    $table = omtb_routes_table_name();
    $routes = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC");
    if ($format === 'geojson') {
        $features = [];
        if ($routes) {
            foreach ($routes as $route) {
                $preview = $route->preview ? json_decode($route->preview, true) : [];
                if (!$preview || !is_array($preview) || count($preview) < 2) {
                    continue;
                }
                $coords = array_map(function ($p) { return [$p[1], $p[0]]; }, $preview);
                $features[] = [
                    'type' => 'Feature',
                    'properties' => [
                        'id' => (int)$route->id,
                        'name' => $route->name,
                        'status' => $route->status,
                        'surface' => $route->surface_type,
                        'distance_km' => $route->distance_km,
                    ],
                    'geometry' => [
                        'type' => 'LineString',
                        'coordinates' => $coords,
                    ],
                ];
            }
        }
        $geo = ['type' => 'FeatureCollection', 'features' => $features];
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="omtb-routes.geojson"');
        echo wp_json_encode($geo);
        exit;
    }
    // default CSV
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="omtb-routes.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id','name','status','surface','distance_km','elevation_gain_m','points','attachment_id','post_id']);
    if ($routes) {
        foreach ($routes as $route) {
            fputcsv($out, [
                $route->id,
                $route->name,
                $route->status,
                $route->surface_type,
                $route->distance_km,
                $route->elevation_gain_m,
                $route->points_count,
                $route->attachment_id,
                $route->post_id,
            ]);
        }
    }
    fclose($out);
    exit;
});

// Persist a freshly-fetched path preview for a route (used by builder fallback)
add_action('wp_ajax_omtb_route_store_preview', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    $payload = $_POST['preview'] ?? '';
    if (!$route_id || !$payload) {
        wp_send_json_error(['message' => 'Missing route or preview'], 400);
    }
    $decoded = json_decode(stripslashes($payload), true);
    if (!$decoded || !is_array($decoded) || count($decoded) < 2) {
        wp_send_json_error(['message' => 'Invalid preview'], 400);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $limit = array_slice(array_values($decoded), 0, 5000);
    $wpdb->update($table, ['preview' => wp_json_encode($limit)], ['id' => $route_id], ['%s'], ['%d']);
    wp_send_json_success(['message' => 'Preview stored']);
});

// Bulk attach routes to a post
add_action('wp_ajax_omtb_attach_routes_to_post', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit');
    $post_id = intval($_POST['post_id'] ?? 0);
    $route_ids = isset($_POST['route_ids']) ? array_filter(array_map('intval', (array) $_POST['route_ids'])) : [];
    if (!$post_id || !$route_ids) {
        wp_send_json_error(['message' => 'Missing post or routes'], 400);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $placeholders = implode(',', array_fill(0, count($route_ids), '%d'));
    $wpdb->query($wpdb->prepare("UPDATE {$table} SET attachment_id = %d WHERE id IN ($placeholders)", array_merge([$post_id], $route_ids)));
    // store linked routes on post meta
    $existing = get_post_meta($post_id, '_omtb_linked_routes', true);
    $existing = is_array($existing) ? $existing : [];
    $merged = array_values(array_unique(array_merge($existing, $route_ids)));
    update_post_meta($post_id, '_omtb_linked_routes', $merged);
    wp_send_json_success(['message' => 'Attached ' . count($route_ids) . ' routes to post #' . $post_id]);
});

add_action('wp_ajax_omtb_route_post_search', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_edit', 'nonce');
    $term = sanitize_text_field(wp_unslash($_POST['term'] ?? ''));
    if (!$term) {
        wp_send_json_error(['message' => 'Missing search term'], 400);
    }
    $query = new WP_Query([
        's' => $term,
        'post_type' => ['post','page'],
        'post_status' => ['publish','draft','pending','future','private'],
        'posts_per_page' => 10,
    ]);
    $results = [];
    foreach ($query->posts as $post) {
        $results[] = [
            'id'        => $post->ID,
            'title'     => get_the_title($post),
            'edit_link' => get_edit_post_link($post) ?: '',
        ];
    }
    wp_send_json_success(['results' => $results]);
});

add_action('wp_ajax_omtb_route_quick_update', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing'], 400);
    }
    check_ajax_referer('omtb_route_quick_' . $route_id, 'nonce');
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $difficulty = isset($_POST['difficulty']) ? sanitize_text_field(wp_unslash($_POST['difficulty'])) : '';
    $cats_raw = isset($_POST['categories']) ? sanitize_text_field(wp_unslash($_POST['categories'])) : '';
    $cat_terms = array_values(array_filter(array_map('trim', explode(',', $cats_raw))));
    $data = [];
    $formats = [];
    if ($name !== '') {
        $data['name'] = $name;
        $formats[] = '%s';
    }
    $data['difficulty'] = $difficulty ? $difficulty : null;
    $formats[] = '%s';
    if (!$data && !$cat_terms) {
        wp_send_json_error(['message' => 'Nothing to update'], 400);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $route = omtb_get_route_by_id($route_id);
    $updated = $wpdb->update($table, $data, ['id' => $route_id], $formats, ['%d']);
    if ($updated === false) {
        wp_send_json_error(['message' => 'Update failed']);
    }
    if ($route && $route->attachment_id) {
        wp_set_object_terms((int) $route->attachment_id, $cat_terms, 'omtb_route_cat');
    }
    wp_send_json_success([
        'updated' => $updated,
        'categories' => $cat_terms
    ]);
});

add_action('wp_ajax_omtb_marker_quick_update', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    $marker_id = intval($_POST['marker_id'] ?? 0);
    if (!$marker_id) {
        wp_send_json_error(['message' => 'Marker missing'], 400);
    }
    check_ajax_referer('omtb_marker_quick_' . $marker_id, 'nonce');
    $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    $marker_type = sanitize_text_field(wp_unslash($_POST['marker_type'] ?? 'info'));
    if ($title) {
        $res = wp_update_post(['ID' => $marker_id, 'post_title' => $title], true);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
    }
    update_post_meta($marker_id, '_omtb_marker_type', $marker_type ?: 'info');
    wp_send_json_success();
});

add_action('wp_ajax_omtb_dedupe_compare', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_dedupe_compare', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing']);
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $route = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $route_id));
    if (!$route || !$route->hash) {
        wp_send_json_error(['message' => 'Route hash not found']);
    }
    $related = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE hash = %s ORDER BY id ASC", $route->hash));
    if (!$related) {
        wp_send_json_error(['message' => 'No duplicates found']);
    }
    $routes = [];
    foreach ($related as $r) {
        $routes[] = [
            'id' => (int) $r->id,
            'name' => $r->name ?: ('Route #'.$r->id),
            'distance' => $r->distance_km ? number_format_i18n($r->distance_km, 2) : '—',
            'gain' => $r->elevation_gain_m ? '+'.number_format_i18n($r->elevation_gain_m, 0).' m' : '—',
            'loss' => $r->elevation_loss_m ? '−'.number_format_i18n($r->elevation_loss_m, 0).' m' : '—',
            'confidence' => $r->trail_confidence ? intval($r->trail_confidence) : 0,
            'attachment' => (int) $r->attachment_id,
            'file' => wp_get_attachment_url($r->attachment_id),
            'path' => $r->preview ? json_decode($r->preview, true) : [],
            'keep_nonce' => wp_nonce_field('omtb_route_keep_'.$r->id, '', true, false),
            'dup_nonce' => wp_nonce_field('omtb_route_markdup_'.$r->id, '', true, false),
        ];
    }
    wp_send_json_success([
        'routes' => $routes,
        'admin' => esc_url(admin_url('admin-post.php')),
    ]);
});

add_action('wp_ajax_omtb_route_history', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_history', 'nonce');
    $route_id = intval($_POST['route_id'] ?? 0);
    if (!$route_id) {
        wp_send_json_error(['message' => 'Route missing']);
    }
    global $wpdb;
    $history_table = omtb_route_history_table_name();
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$history_table} WHERE route_id = %d ORDER BY created_at DESC LIMIT 20", $route_id));
    $entries = [];
    foreach ($rows as $row) {
        $entries[] = [
            'status_before' => $row->status_before ?: '—',
            'status_after' => $row->status_after ?: '—',
            'message' => $row->message ?: '',
            'created_at' => $row->created_at,
        ];
    }
    wp_send_json_success(['entries' => $entries]);
});

// AJAX: lightweight duplicate check by filename for route uploads
add_action('wp_ajax_omtb_check_route_duplicates', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    check_ajax_referer('omtb_route_dedupe_check', 'nonce');
    $names = json_decode(stripslashes($_POST['names'] ?? ''), true);
    if (!is_array($names)) {
        wp_send_json_error(['message' => 'No filenames']);
    }
    global $wpdb;
    $dups = [];
    foreach ($names as $n) {
        $base = strtolower(trim(basename($n)));
        if (!$base) continue;
        $extless = strtolower(preg_replace('/\\.[^.]+$/', '', $base));
        // Exact match on attached file basename or exact post_title match (case-insensitive)
        $match = $wpdb->get_var($wpdb->prepare("
            SELECT p.ID
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
            WHERE p.post_type = 'attachment'
              AND (
                LOWER(pm.meta_value) LIKE %s
                OR LOWER(pm.meta_value) LIKE %s
                OR LOWER(p.post_title) = %s
                OR LOWER(p.post_title) = %s
              )
            LIMIT 1
        ", '%' . $wpdb->esc_like('/'.$base), '%' . $wpdb->esc_like('/'.$extless), $base, $extless));
        if ($match) {
            $dups[] = $base;
        }
    }
    wp_send_json_success(['duplicates' => array_values(array_unique($dups))]);
});

add_action('admin_post_omtb_route_dedupe_all', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_route_dedupe_all');
    global $wpdb;
    $table = omtb_routes_table_name();
    $affected = 0;
    $hashes = $wpdb->get_col("SELECT hash FROM {$table} WHERE hash IS NOT NULL AND hash != '' GROUP BY hash HAVING COUNT(*) > 1");
    foreach ($hashes as $hash) {
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE hash = %s ORDER BY id ASC", $hash));
        if (!$rows || count($rows) < 2) {
            continue;
        }
        $keep_id = (int) $rows[0]->id;
        foreach (array_slice($rows, 1) as $row) {
            if ($row->status !== 'duplicate') {
                $wpdb->update($table, ['status' => 'duplicate'], ['id' => (int) $row->id], ['%s'], ['%d']);
                omtb_route_history_log((int) $row->id, (int) $row->attachment_id, $row->status ?? 'active', 'duplicate', 'Marked duplicate via bulk scan (kept #'.$keep_id.')');
                $affected++;
            }
        }
    }
    $note = $affected ? "Bulk dedupe marked {$affected} duplicates" : "Bulk dedupe found no duplicates";
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});
add_action('admin_post_omtb_quality_refresh', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('omtb_quality_refresh');
    global $wpdb;
    $table = omtb_routes_table_name();
    $routes = $wpdb->get_results("SELECT * FROM {$table} WHERE status != 'trashed' ORDER BY updated_at ASC LIMIT 30", ARRAY_A);
    $updated = 0;
    foreach ($routes as $route) {
        $trailTags = $route['trail_tags'] ? json_decode($route['trail_tags'], true) : [];
        $difficulty = omtb_estimate_difficulty([
            'distance_km' => $route['distance_km'],
            'elevation_gain_m' => $route['elevation_gain_m'],
            'trail_tags' => $trailTags,
        ]);
        $confidence = omtb_calculate_trail_confidence([
            'distance_km' => $route['distance_km'],
            'points_count' => $route['points_count'],
        ], $trailTags);
        $routeTags = omtb_generate_route_tags($route);
        $quality = omtb_compute_quality_score([
            'distance_km' => $route['distance_km'],
            'elevation_gain_m' => $route['elevation_gain_m'],
            'trail_tags' => $trailTags,
            'trail_confidence' => $confidence,
        ]);
        $wpdb->update($table, [
            'difficulty' => $difficulty,
            'trail_confidence' => $confidence,
            'route_tags' => $routeTags ? wp_json_encode($routeTags) : null,
            'quality_score' => $quality,
        ], ['id' => $route['id']], ['%s','%f','%s','%f'], ['%d']);
        $updated++;
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode("Quality updated for {$updated} routes")], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_attach_post', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $id = intval($_POST['route_id'] ?? 0);
    $post_id = intval($_POST['post_id'] ?? 0);
    check_admin_referer('omtb_route_attach_'.$id);
    $note = '';
    if ($id && $post_id) {
        global $wpdb;
        $table = omtb_routes_table_name();
        $wpdb->update($table, ['post_id' => $post_id], ['id' => $id], ['%d'], ['%d']);
        $note = 'Attached route to post '.$post_id;
    } else {
        $note = 'Route or post missing.';
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

// Dedupe review actions
add_action('admin_post_omtb_route_keep_canonical', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_keep_'.$id);
    global $wpdb;
    $table = omtb_routes_table_name();
    $row = $wpdb->get_row($wpdb->prepare("SELECT hash FROM {$table} WHERE id = %d", $id));
    if ($row && $row->hash) {
        // keep this active, mark others with same hash as duplicate
        $wpdb->update($table, ['status' => 'active'], ['id' => $id], ['%s'], ['%d']);
        $wpdb->update($table, ['status' => 'duplicate'], ['hash' => $row->hash, 'id !=' => $id]);
        // above won't work with 'id !=', so run explicit query
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET status = 'duplicate' WHERE hash = %s AND id != %d", $row->hash, $id));
        $note = 'Set route '.$id.' as canonical; others marked duplicate.';
    } else {
        $note = 'Route not found.';
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes-dedupe', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_mark_duplicate', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_markdup_'.$id);
    global $wpdb;
    $table = omtb_routes_table_name();
    $wpdb->update($table, ['status' => 'duplicate'], ['id' => $id], ['%s'], ['%d']);
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes-dedupe', 'note' => 'Marked duplicate'], admin_url('admin.php')));
    exit;
});

// Bulk actions for routes (status/duplicate)
add_action('admin_post_omtb_route_bulk_action', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('omtb_route_bulk');
    $ids = isset($_POST['route_ids']) ? array_map('intval', (array) $_POST['route_ids']) : [];
    $action = sanitize_text_field($_POST['bulk_action'] ?? '');
    if (!$ids || !$action) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'No routes or action selected'], admin_url('admin.php')));
        exit;
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    switch ($action) {
        case 'mark_duplicate':
            $wpdb->query("UPDATE {$table} SET status = 'duplicate' WHERE id IN (" . implode(',', $ids) . ")");
            $note = 'Marked duplicates: '.count($ids);
            break;
        case 'status_active':
        case 'status_inactive':
        case 'status_trashed':
            $status = str_replace('status_', '', $action);
            foreach ($ids as $rid) {
                $current = $wpdb->get_row($wpdb->prepare("SELECT status, attachment_id FROM {$table} WHERE id = %d", $rid));
                if (!$current) continue;
                $wpdb->update($table, ['status' => $status], ['id' => $rid], ['%s'], ['%d']);
                omtb_route_history_log($rid, (int)$current->attachment_id, $current->status, $status, 'Bulk status change');
            }
            $note = 'Updated status: '.count($ids);
            break;
        case 'auto_attach':
            $attached = 0;
            foreach ($ids as $rid) {
                $route = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $rid));
                if (!$route) continue;
                $post_id = omtb_find_nearby_post_for_route($route);
                if ($post_id) {
                    $wpdb->update($table, ['post_id' => $post_id], ['id' => $rid], ['%d'], ['%d']);
                    $attached++;
                    omtb_route_history_log($rid, (int)$route->attachment_id, $route->status, $route->status, 'Auto-attached to post '.$post_id);
                }
            }
            $note = $attached ? "Auto-attached {$attached} routes" : 'No suitable posts found';
            break;
        default:
            $note = 'Unknown action.';
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

function omtb_route_rescan_logic(array $route): string {
    $attachment_id = intval($route['attachment_id']);
    $queued = omtb_enqueue_route_task($attachment_id, 'rescan');
    return $queued ? 'Queued route '.$route['id'].' for processing' : 'Queue failed';
}

add_action('admin_post_omtb_route_rescan', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $id = intval($_POST['route_id'] ?? 0);
    check_admin_referer('omtb_route_rescan_'.$id);
    global $wpdb;
    $table = omtb_routes_table_name();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
    $note = $row ? omtb_route_rescan_logic($row) : 'Route not found.';
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_route_bulk_rescan', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('omtb_route_bulk_rescan');
    $ids = isset($_POST['route_ids']) ? array_map('intval', (array) $_POST['route_ids']) : [];
    if (!$ids) {
        wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => 'No routes selected'], admin_url('admin.php')));
        exit;
    }
    global $wpdb;
    $table = omtb_routes_table_name();
    $rows = $wpdb->get_results("SELECT * FROM {$table} WHERE id IN (" . implode(',', $ids) . ")", ARRAY_A);
    $messages = [];
    foreach ($rows as $row) {
        $messages[] = omtb_route_rescan_logic($row);
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-routes', 'note' => urlencode(implode(' | ', $messages))], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_queue_process', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $id = intval($_POST['queue_id'] ?? 0);
    check_admin_referer('omtb_queue_process_'.$id);
    $success = $id ? omtb_process_queue_item($id) : false;
    $note = $success ? 'Queue item processed.' : 'Queue item failed.';
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-queue', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_queue_delete', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $id = intval($_POST['queue_id'] ?? 0);
    check_admin_referer('omtb_queue_delete_'.$id);
    global $wpdb;
    if ($id) {
        $wpdb->delete(omtb_route_queue_table_name(), ['id' => $id], ['%d']);
    }
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-queue', 'note' => urlencode('Entry removed.')], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_queue_process_bulk', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('omtb_queue_bulk');
    $ids = isset($_POST['queue_ids']) ? array_map('intval', (array) $_POST['queue_ids']) : [];
    $action = sanitize_text_field($_POST['queue_bulk_action'] ?? 'process');
    $processed = 0;
    $deleted = 0;
    if ($ids) {
        global $wpdb;
        foreach ($ids as $id) {
            if (!$id) continue;
            if ($action === 'delete') {
                $wpdb->delete(omtb_route_queue_table_name(), ['id' => $id], ['%d']);
                $deleted++;
            } else {
                if (omtb_process_queue_item($id)) {
                    $processed++;
                }
            }
        }
    }
    $note = $action === 'delete' ? "Deleted {$deleted} entries" : "Processed {$processed} entries";
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-queue', 'note' => urlencode($note)], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_queue_clear', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('omtb_queue_clear');
    global $wpdb;
    $table = omtb_route_queue_table_name();
    $wpdb->query("TRUNCATE TABLE {$table}");
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-queue', 'note' => urlencode('Queue cleared.')], admin_url('admin.php')));
    exit;
});

add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    global $wpdb;
    $table = omtb_route_queue_table_name();
    $failed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status = 'failed'");
    if ($failed > 0) {
        $url = esc_url(admin_url('admin.php?page=openmtb-assistant-queue'));
        echo '<div class="notice notice-error"><p>OpenMTB queue has '.intval($failed).' failed task(s). <a href="'.$url.'">Review queue</a>.</p></div>';
    }
});

add_action('admin_post_omtb_marker_save', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_marker_save');
    $title = sanitize_text_field($_POST['marker_title'] ?? '');
    if (!$title) {
        wp_redirect(add_query_arg(['page'=>'openmtb-assistant-markers','note'=>'Title required'], admin_url('admin.php')));
        exit;
    }
    $type = sanitize_text_field($_POST['marker_type'] ?? 'info');
    $lat = sanitize_text_field($_POST['marker_lat'] ?? '');
    $lng = sanitize_text_field($_POST['marker_lng'] ?? '');
    $icon = esc_url_raw($_POST['marker_icon'] ?? '');
    $post_id = intval($_POST['marker_post'] ?? 0);
    $content = wp_kses_post($_POST['marker_content'] ?? '');
    $gallery = array_filter(array_map('intval', explode(',', $_POST['marker_gallery'] ?? '')));
    $cats = isset($_POST['marker_cat']) ? array_map('intval', (array) $_POST['marker_cat']) : [];

    $marker_id = wp_insert_post([
        'post_type' => 'omtb_marker',
        'post_status' => 'publish',
        'post_title' => $title,
        'post_content' => $content,
    ]);
    if ($marker_id && !is_wp_error($marker_id)) {
        update_post_meta($marker_id, '_omtb_marker_type', $type);
        update_post_meta($marker_id, '_omtb_marker_lat', $lat);
        update_post_meta($marker_id, '_omtb_marker_lng', $lng);
        update_post_meta($marker_id, '_omtb_marker_icon', $icon);
        update_post_meta($marker_id, '_omtb_marker_post', $post_id);
        update_post_meta($marker_id, '_omtb_marker_gallery', $gallery);
        if ($cats) {
            wp_set_post_terms($marker_id, $cats, 'category', false);
        }
    }
    wp_redirect(add_query_arg(['page'=>'openmtb-assistant-markers','note'=>'Marker saved'], admin_url('admin.php')));
    exit;
});

// Map settings save
add_action('admin_post_omtb_map_settings', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_map_settings');
    $provider = sanitize_text_field($_POST['map_provider'] ?? 'default');
    update_option('omtb_map_provider', $provider);
    update_option('omtb_map_tile_url', esc_url_raw($_POST['map_tile_url'] ?? ''));
    update_option('omtb_map_tile_attrib', sanitize_text_field($_POST['map_tile_attrib'] ?? ''));
    update_option('omtb_map_mapbox_style', sanitize_text_field($_POST['map_mapbox_style'] ?? 'mapbox/streets-v12'));
    update_option('omtb_map_mapbox_token', sanitize_text_field($_POST['map_mapbox_token'] ?? ''));
    update_option('omtb_map_center', sanitize_text_field($_POST['map_center'] ?? ''));
    update_option('omtb_map_zoom', intval($_POST['map_zoom'] ?? 6));
    update_option('omtb_map_base_style', sanitize_text_field($_POST['omtb_map_base_style'] ?? 'dark'));
    update_option('omtb_units_imperial', isset($_POST['omtb_units_imperial']) ? '1' : '0');
    update_option('omtb_map_ads_html', wp_kses_post($_POST['map_ads_html'] ?? ''));
    update_option('omtb_auto_route_markers', isset($_POST['omtb_auto_route_markers']) ? '1' : '0');
    update_option('omtb_popup_theme', sanitize_text_field($_POST['omtb_popup_theme'] ?? 'dark'));
    update_option('omtb_popup_max_width', sanitize_text_field($_POST['omtb_popup_max_width'] ?? '420px'));
    update_option('omtb_popup_radius', sanitize_text_field($_POST['omtb_popup_radius'] ?? '12px'));
    update_option('omtb_popup_blur', sanitize_text_field($_POST['omtb_popup_blur'] ?? '8px'));
    update_option('omtb_marker_color', sanitize_text_field($_POST['omtb_marker_color'] ?? '#f97316'));
    update_option('omtb_cluster_color_sm', sanitize_text_field($_POST['omtb_cluster_color_sm'] ?? '#e5e7eb'));
    update_option('omtb_cluster_color_md', sanitize_text_field($_POST['omtb_cluster_color_md'] ?? '#fbbf24'));
    update_option('omtb_cluster_color_lg', sanitize_text_field($_POST['omtb_cluster_color_lg'] ?? '#34d399'));
    update_option('omtb_cluster_radius', intval($_POST['omtb_cluster_radius'] ?? 35));
    update_option('omtb_cluster_disable_zoom', intval($_POST['omtb_cluster_disable_zoom'] ?? 0));
    $region_cats = isset($_POST['map_region_cats']) ? array_map('intval', (array) $_POST['map_region_cats']) : [];
    $activity_cats = isset($_POST['map_activity_cats']) ? array_map('intval', (array) $_POST['map_activity_cats']) : [];
    update_option('omtb_map_region_cats', $region_cats);
    update_option('omtb_map_activity_cats', $activity_cats);
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-map', 'saved' => 1], admin_url('admin.php')));
    exit;
});

// Run scanner now
add_action('admin_post_omtb_run_scan_now', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_run_scan_now');
    $result = omtb_run_site_scan();
    update_option('omtb_scan_last_run', current_time('mysql'));
    update_option('omtb_scan_last_result', $result);
    wp_redirect(add_query_arg(['page' => 'openmtb-assistant-scanner', 'scan_ran' => 1], admin_url('admin.php')));
    exit;
});

// Save/delete map presets (lightweight builder for multiple maps)
add_action('admin_post_omtb_save_map_preset', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_save_map_preset');
    $presets = get_option('omtb_map_presets', []);
    if (!is_array($presets)) $presets = [];
    $name = sanitize_text_field($_POST['preset_name'] ?? '');
    $slug = sanitize_title($_POST['preset_slug'] ?? $name);
    if (!$name || !$slug) {
        wp_redirect(add_query_arg(['page'=>'openmtb-assistant-map','preset_error'=>'1'], admin_url('admin.php')));
        exit;
    }
    $config = [
        'route'         => sanitize_text_field($_POST['preset_routes'] ?? ''),
        'height'        => sanitize_text_field($_POST['preset_height'] ?? '520'),
        'style'         => sanitize_text_field($_POST['preset_style'] ?? ''),
        'base_style'    => sanitize_text_field($_POST['preset_base_style'] ?? ''),
        'center'        => sanitize_text_field($_POST['preset_center'] ?? ''),
        'zoom'          => intval($_POST['preset_zoom'] ?? 6),
        'tile_url'      => sanitize_text_field($_POST['preset_tile_url'] ?? ''),
        'cat'           => sanitize_text_field($_POST['preset_cat'] ?? ''),
        'cat2'          => sanitize_text_field($_POST['preset_cat2'] ?? ''),
        'post'          => sanitize_text_field($_POST['preset_post'] ?? ''),
        'show_markers'  => isset($_POST['preset_show_markers']) ? 'true' : 'false',
        'show_posts'    => isset($_POST['preset_show_posts']) ? 'true' : 'false',
        'show_routes'   => isset($_POST['preset_show_routes']) ? 'true' : 'false',
        'show_gallery'  => isset($_POST['preset_show_gallery']) ? 'true' : 'false',
        'show_list'     => isset($_POST['preset_show_list']) ? 'true' : 'false',
        'show_controls' => isset($_POST['preset_show_controls']) ? 'true' : 'false',
        'layers'        => sanitize_text_field($_POST['preset_layers'] ?? 'posts,markers,routes'),
    ];
    $presets[$slug] = $config;
    update_option('omtb_map_presets', $presets);
    wp_redirect(add_query_arg(['page'=>'openmtb-assistant-map','preset_saved'=>'1'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_omtb_delete_map_preset', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    check_admin_referer('omtb_delete_map_preset');
    $slug = sanitize_title($_POST['preset_slug'] ?? '');
    $presets = get_option('omtb_map_presets', []);
    if ($slug && isset($presets[$slug])) {
        unset($presets[$slug]);
        update_option('omtb_map_presets', $presets);
    }
    wp_redirect(add_query_arg(['page'=>'openmtb-assistant-map','preset_deleted'=>'1'], admin_url('admin.php')));
    exit;
});

    // Map REST: return map-enabled posts
    add_action('rest_api_init', function () {
        register_rest_route('openmtb/v1', '/map-posts', [
            'methods' => 'GET',
            'callback' => function () {
        $cat = isset($_GET['cat']) ? array_map('intval', explode(',', $_GET['cat'])) : [];
        $cat2 = isset($_GET['cat2']) ? array_map('intval', explode(',', $_GET['cat2'])) : [];
        $tax_query = [];
        if ($cat) {
            $tax_query[] = ['taxonomy' => 'category', 'field' => 'term_id', 'terms' => $cat];
        }
        if ($cat2) {
            $tax_query[] = ['taxonomy' => 'category', 'field' => 'term_id', 'terms' => $cat2];
        }
        if (count($tax_query) > 1) $tax_query['relation'] = 'AND';
        $args = [
            'post_type' => ['post','page'],
            'post_status' => 'publish',
            'meta_query' => [
                [
                    'key' => '_omtb_map_enabled',
                    'value' => '1'
                ]
            ],
            'posts_per_page' => 300,
        ];
        if ($tax_query) $args['tax_query'] = $tax_query;
        $q = new WP_Query($args);
        $out = [];
        foreach ($q->posts as $p) {
            $lat = get_post_meta($p->ID, '_omtb_map_lat', true);
            $lng = get_post_meta($p->ID, '_omtb_map_lng', true);
            if ($lat === '' || $lng === '') continue;
                $gallery = get_post_meta($p->ID, '_omtb_treweler_gallery', true);
                $gallery = is_array($gallery) ? array_values(array_filter($gallery)) : [];
                $out[] = [
                    'id' => $p->ID,
                    'title' => get_the_title($p),
                    'excerpt' => get_the_excerpt($p),
                    'link' => get_permalink($p),
                    'lat' => (float) $lat,
                    'lng' => (float) $lng,
                    'icon' => get_post_meta($p->ID, '_omtb_map_icon', true),
                    'featured' => get_the_post_thumbnail_url($p, 'medium'),
                    'gallery' => $gallery,
                ];
            }
            return ['posts' => $out];
        },
        'permission_callback' => '__return_true'
    ]);

    // Combined data: posts, markers, routes (with filters)
    register_rest_route('openmtb/v1', '/map-data', [
        'methods' => 'GET',
        'callback' => function () {
            global $wpdb;
            $cat = isset($_GET['cat']) ? array_map('intval', explode(',', sanitize_text_field($_GET['cat']))) : [];
            $cat2 = isset($_GET['cat2']) ? array_map('intval', explode(',', sanitize_text_field($_GET['cat2']))) : [];
            $post_id = isset($_GET['post']) ? intval($_GET['post']) : 0;
            // Allow larger datasets while bounding for safety/perf
            $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 2500;
            $limit = max(50, min(5000, $limit));

            $items = [];

            // posts
            $tax_query = [];
            if ($cat) $tax_query[] = ['taxonomy' => 'category', 'field' => 'term_id', 'terms' => $cat];
            if ($cat2) $tax_query[] = ['taxonomy' => 'category', 'field' => 'term_id', 'terms' => $cat2];
            if (count($tax_query) > 1) $tax_query['relation'] = 'AND';
            $post_args = [
                'post_type' => ['post','page'],
                'post_status' => 'publish',
                'meta_query' => [['key' => '_omtb_map_enabled','value' => '1']],
                'tax_query' => $tax_query ?: null,
                'posts_per_page' => $limit,
            ];
            if ($post_id) $post_args['post__in'] = [$post_id];
            $q = new WP_Query($post_args);
            foreach ($q->posts as $p) {
                $lat = get_post_meta($p->ID, '_omtb_map_lat', true);
                $lng = get_post_meta($p->ID, '_omtb_map_lng', true);
                if ($lat === '' || $lng === '') continue;
                $gallery = get_post_meta($p->ID, '_omtb_gallery_ids', true);
                if (!is_array($gallery) || !count($gallery)) {
                    $gallery = get_post_meta($p->ID, '_omtb_treweler_gallery', true);
                }
                $gallery = is_array($gallery) ? array_values(array_filter($gallery)) : [];
                $gallery_urls = [];
                foreach ($gallery as $gid) {
                    $u = wp_get_attachment_image_url($gid, 'medium');
                    if ($u) $gallery_urls[$gid] = $u;
                }
                $linked_markers = get_post_meta($p->ID, '_omtb_linked_markers', true);
                $linked_markers = is_array($linked_markers) ? array_values(array_filter($linked_markers)) : [];
                $linked_payload = [];
                if ($linked_markers) {
                    $lm = get_posts(['post_type'=>'omtb_marker','post_status'=>'publish','post__in'=>$linked_markers]);
                    foreach ($lm as $m) {
                        $linked_payload[] = [
                            'id' => $m->ID,
                            'title' => get_the_title($m),
                            'excerpt' => get_the_excerpt($m),
                            'lat' => (float) get_post_meta($m->ID, '_omtb_marker_lat', true),
                            'lng' => (float) get_post_meta($m->ID, '_omtb_marker_lng', true),
                            'type' => get_post_meta($m->ID, '_omtb_marker_type', true) ?: 'info',
                            'icon' => get_post_meta($m->ID, '_omtb_marker_icon', true),
                        ];
                    }
                }
                $items[] = [
                    'id' => $p->ID,
                    'title' => get_the_title($p),
                    'excerpt' => get_the_excerpt($p),
                    'link' => get_permalink($p),
                    'lat' => (float) $lat,
                    'lng' => (float) $lng,
                    'layer' => 'posts',
                    'subtype' => 'post',
                    'icon' => get_post_meta($p->ID, '_omtb_map_icon', true),
                    'featured' => get_the_post_thumbnail_url($p, 'medium'),
                    'gallery' => $gallery,
                    'gallery_urls' => $gallery_urls,
                    'gallery_srcs' => array_values($gallery_urls),
                    'linked_markers' => $linked_markers,
                    'linked_marker_details' => $linked_payload,
                ];
            }

            // markers
            $mq_args = [
                'post_type' => 'omtb_marker',
                'post_status' => 'publish',
                'posts_per_page' => $limit,
                'tax_query' => [],
                'meta_query' => [
                    [
                        'key' => '_omtb_marker_route',
                        'compare' => 'NOT EXISTS',
                    ],
                ],
            ];
            if ($post_id) {
                $mq_args['meta_query'][] = [
                    'key' => '_omtb_marker_post',
                    'value' => $post_id,
                ];
            }
            if ($cat) $mq_args['tax_query'][] = ['taxonomy' => 'category','field'=>'term_id','terms'=>$cat];
            if ($cat2) $mq_args['tax_query'][] = ['taxonomy' => 'category','field'=>'term_id','terms'=>$cat2];
            if (count($mq_args['tax_query']) > 1) $mq_args['tax_query']['relation'] = 'AND';
            if (empty($mq_args['tax_query'])) unset($mq_args['tax_query']);
            $mq = new WP_Query($mq_args);
            foreach ($mq->posts as $m) {
                $lat = get_post_meta($m->ID, '_omtb_marker_lat', true);
                $lng = get_post_meta($m->ID, '_omtb_marker_lng', true);
                if ($lat === '' || $lng === '') continue;
                $gallery = get_post_meta($m->ID, '_omtb_marker_gallery', true);
                $gallery = is_array($gallery) ? array_values(array_filter($gallery)) : [];
                if (empty($gallery)) {
                    $linked_post = intval(get_post_meta($m->ID, '_omtb_marker_post', true));
                    if ($linked_post) {
                        $gallery = omtb_get_post_gallery_ids($linked_post);
                    }
                }
                $gallery_urls = [];
                foreach ($gallery as $gid) {
                    $u = wp_get_attachment_image_url($gid, 'medium');
                    if ($u) $gallery_urls[$gid] = $u;
                }
                $featured_url = get_the_post_thumbnail_url($m, 'medium');
                if (!$featured_url) {
                    $linked_post = intval(get_post_meta($m->ID, '_omtb_marker_post', true));
                    if ($linked_post) {
                        $f2 = get_post_thumbnail_id($linked_post);
                        if ($f2) $featured_url = wp_get_attachment_image_url($f2, 'medium');
                    }
                }
                $poi_terms = [];
                $popup_size = 'large';
                $m_terms = wp_get_object_terms($m->ID, 'omtb_poi');
                if (!is_wp_error($m_terms) && $m_terms) {
                    foreach ($m_terms as $t) {
                        $poi_terms[] = $t->name;
                        $ps = get_term_meta($t->term_id, '_omtb_popup_size', true);
                        if ($ps && $ps !== $popup_size) {
                            $popup_size = $ps;
                        }
                    }
                }
                $items[] = [
                    'id' => $m->ID,
                    'title' => get_the_title($m),
                    'excerpt' => get_the_excerpt($m),
                    'link' => get_edit_post_link($m->ID),
                    'lat' => (float) $lat,
                    'lng' => (float) $lng,
                    'layer' => 'markers',
                    'subtype' => get_post_meta($m->ID, '_omtb_marker_type', true) ?: 'info',
                    'icon' => get_post_meta($m->ID, '_omtb_marker_icon', true),
                    'featured' => $featured_url,
                    'gallery' => $gallery,
                    'gallery_urls' => $gallery_urls,
                    'gallery_srcs' => array_values($gallery_urls),
                    'categories' => $poi_terms,
                    'popup_size' => $popup_size,
                ];
            }

            // routes
            $route_tax_query = [];
            if ($cat) $route_tax_query[] = ['taxonomy' => 'omtb_route_cat','field'=>'term_id','terms'=>$cat];
            if ($cat2) $route_tax_query[] = ['taxonomy' => 'omtb_route_cat','field'=>'term_id','terms'=>$cat2];
            if (count($route_tax_query) > 1) $route_tax_query['relation'] = 'AND';
            $routes_table = omtb_routes_table_name();
            $term_ids = [];
            $where = "status IN ('active','inactive','watch_sync')";
            if ($post_id) {
                $where .= $wpdb->prepare(" AND (post_id = %d)", $post_id);
            }
            // marker counts per route
            $marker_counts = [];
            $mc = $wpdb->get_results("SELECT meta_value as rid, COUNT(*) as total FROM {$wpdb->postmeta} WHERE meta_key = '_omtb_marker_route' GROUP BY meta_value");
            if ($mc) {
                foreach ($mc as $row) {
                    $marker_counts[(int)$row->rid] = (int)$row->total;
                }
            }
            if ($route_tax_query) {
                foreach ($route_tax_query as $tq) {
                    if (!empty($tq['terms'])) {
                        $term_ids = array_merge($term_ids, (array) $tq['terms']);
                    }
                }
                $term_ids = array_filter(array_map('intval', $term_ids));
                if ($term_ids) {
                    $placeholders = implode(',', array_fill(0, count($term_ids), '%d'));
                    $where .= " AND attachment_id IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr WHERE tr.term_taxonomy_id IN ({$placeholders}))";
                    // will prepare below with $term_ids
                }
            }
            $sql = "SELECT * FROM {$routes_table} WHERE {$where} ORDER BY id DESC LIMIT %d";
            $routes_rows = $term_ids ? $wpdb->get_results($wpdb->prepare($sql, array_merge($term_ids, [$limit]))) : $wpdb->get_results($wpdb->prepare($sql, $limit));
            foreach ($routes_rows as $route) {
                $path = $route->preview ? json_decode($route->preview, true) : [];
                $route_terms = [];
                $route_popup = 'large';
                $term_objs = wp_get_object_terms($route->attachment_id, ['omtb_activity','omtb_route_cat']);
                if (!is_wp_error($term_objs) && $term_objs) {
                    foreach ($term_objs as $t) {
                        $route_terms[] = $t->name;
                        $ps = get_term_meta($t->term_id, '_omtb_popup_size', true);
                        if ($ps && $ps !== $route_popup) {
                            $route_popup = $ps;
                        }
                    }
                }
                $items[] = [
                    'id' => (int) $route->id,
                    'title' => $route->name ?: wp_basename(get_attached_file($route->attachment_id)),
                    'link' => wp_get_attachment_url($route->attachment_id),
                    'start' => omtb_cast_latlng(['lat' => $route->start_lat, 'lng' => $route->start_lng]),
                    'end' => omtb_cast_latlng(['lat' => $route->end_lat, 'lng' => $route->end_lng]),
                    'layer' => 'routes',
                    'subtype' => 'route',
                    'stats' => [
                        'distance' => $route->distance_km ? round((float) $route->distance_km, 2) : null,
                        'gain' => $route->elevation_gain_m ? round((float) $route->elevation_gain_m) : null,
                        'loss' => $route->elevation_loss_m ? round((float) $route->elevation_loss_m) : null,
                        'duration' => $route->duration_s ? (int) $route->duration_s : null,
                    ],
                    'categories' => $route_terms,
                    'markers_count' => $marker_counts[(int) $route->id] ?? 0,
                    'post_id' => (int) ($route->post_id ?? 0),
                    'path' => is_array($path) ? $path : [],
                    'profile' => [], // profile not stored in v2 yet
                    'popup_size' => $route_popup,
                ];
            }

            return ['items' => $items];
        },
        'permission_callback' => '__return_true'
    ]);

    // Route IDs for bulk actions (filter aware)
    register_rest_route('openmtb/v1', '/route-ids', [
        'methods' => 'GET',
        'callback' => function (\WP_REST_Request $req) use ($wpdb) {
            if (!current_user_can('manage_options')) {
                return new WP_Error('omtb_forbidden', 'Unauthorized', ['status' => 403]);
            }
            $route_search = sanitize_text_field($req->get_param('route_search') ?: '');
            $route_status_filter = sanitize_text_field($req->get_param('route_status') ?: '');
            $route_cat_filter = array_filter(array_map('intval', (array) $req->get_param('route_cat')));
            $route_act_filter = array_filter(array_map('intval', (array) $req->get_param('route_act')));
            $missing_only = $req->get_param('missing_only') ? true : false;
            $routes_table = omtb_routes_table_name();
            $allowed_status = ['active','inactive','duplicate','trashed'];
            if ($route_status_filter && !in_array($route_status_filter, $allowed_status, true)) {
                $route_status_filter = '';
            }
            $where = ['1=1'];
            $params = [];
            if ($route_status_filter) {
                $where[] = 'r.status = %s';
                $params[] = $route_status_filter;
            }
            if ($route_search) {
                $like = '%' . $wpdb->esc_like($route_search) . '%';
                $where[] = '(r.name LIKE %s)';
                $params[] = $like;
            }
            if ($missing_only) {
                $where[] = '(r.preview IS NULL OR r.preview = "")';
            }
            if ($route_cat_filter || $route_act_filter) {
                $all_terms = array_merge($route_cat_filter, $route_act_filter);
                $all_terms = array_filter(array_map('intval', $all_terms));
                if ($all_terms) {
                    $placeholders = implode(',', array_fill(0, count($all_terms), '%d'));
                    $where[] = "r.attachment_id IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.term_id IN ({$placeholders}))";
                    $params = array_merge($params, $all_terms);
                }
            }
            $sql = "SELECT r.id FROM {$routes_table} r WHERE " . implode(' AND ', $where) . " ORDER BY r.id DESC";
            $ids = $params ? $wpdb->get_col($wpdb->prepare($sql, $params)) : $wpdb->get_col($sql);
            return ['ids' => array_map('intval', $ids)];
        },
        'permission_callback' => function () {
            return current_user_can('manage_options');
        }
    ]);
});

// Route taxonomy for GPX attachments + Activities/POIs taxonomies
add_action('init', function () {
    register_taxonomy('omtb_route_cat', 'attachment', [
        'label' => 'Route Categories',
        'public' => false,
        'show_ui' => true,
        'hierarchical' => true,
        'show_admin_column' => true,
    ]);
    register_taxonomy('omtb_activity', 'attachment', [
        'label' => 'Activities',
        'public' => false,
        'show_ui' => true,
        'hierarchical' => true,
        'show_admin_column' => true,
    ]);
    register_post_type('omtb_marker', [
        'label' => 'Markers',
        'public' => false,
        'show_ui' => true,
        'supports' => ['title', 'thumbnail', 'editor'],
        'taxonomies' => ['category','omtb_poi'],
        'show_in_menu' => 'openmtb-assistant',
    ]);
    register_taxonomy('omtb_poi', 'omtb_marker', [
        'label' => 'POI Categories',
        'public' => false,
        'show_ui' => true,
        'hierarchical' => true,
        'show_admin_column' => true,
    ]);
});

/**
 * Term meta for popup size (small/large) on Activities and POIs.
 */
function omtb_term_popup_size_field($term) {
    $val = get_term_meta($term->term_id, '_omtb_popup_size', true) ?: 'large';
    ?>
    <tr class="form-field">
        <th scope="row"><label for="omtb_popup_size">Popup size</label></th>
        <td>
            <select name="omtb_popup_size" id="omtb_popup_size">
                <option value="small" <?php selected($val, 'small'); ?>>Small</option>
                <option value="large" <?php selected($val, 'large'); ?>>Large</option>
            </select>
            <p class="description">Controls default popup size for items in this category.</p>
        </td>
    </tr>
    <?php
}
function omtb_term_popup_size_field_add($taxonomy) {
    ?>
    <div class="form-field">
        <label for="omtb_popup_size">Popup size</label>
        <select name="omtb_popup_size" id="omtb_popup_size">
            <option value="small">Small</option>
            <option value="large" selected>Large</option>
        </select>
        <p class="description">Controls default popup size for items in this category.</p>
    </div>
    <?php
}
function omtb_save_term_popup_size($term_id) {
    if (isset($_POST['omtb_popup_size'])) {
        update_term_meta($term_id, '_omtb_popup_size', sanitize_text_field($_POST['omtb_popup_size']));
    }
}
add_action('omtb_activity_edit_form_fields', 'omtb_term_popup_size_field');
add_action('omtb_poi_edit_form_fields', 'omtb_term_popup_size_field');
add_action('omtb_activity_add_form_fields', 'omtb_term_popup_size_field_add');
add_action('omtb_poi_add_form_fields', 'omtb_term_popup_size_field_add');
add_action('edited_omtb_activity', 'omtb_save_term_popup_size');
add_action('edited_omtb_poi', 'omtb_save_term_popup_size');
add_action('created_omtb_activity', 'omtb_save_term_popup_size');
add_action('created_omtb_poi', 'omtb_save_term_popup_size');

add_action('add_meta_boxes', function () {
    $screens = apply_filters('omtb_route_embed_post_types', ['post', 'page']);
    foreach ($screens as $screen) {
        add_meta_box('omtb-route-embed', 'OpenMTB Embed', 'omtb_render_route_embed_metabox', $screen, 'side', 'low');
    }
    foreach ($screens as $screen) {
        add_meta_box('omtb-map-per-post', 'Map Settings (OpenMTB)', 'omtb_render_post_map_metabox', $screen, 'side', 'low');
    }
    foreach ($screens as $screen) {
        // place in main area below blocks for richer controls
        add_meta_box('omtb-routes-markers', 'Routes & Markers (OpenMTB)', 'omtb_render_routes_markers_metabox', $screen, 'normal', 'low');
    }
    foreach ($screens as $screen) {
        add_meta_box('omtb-gallery-source', 'Gallery Source (OpenMTB)', 'omtb_render_gallery_source_metabox', $screen, 'normal', 'low');
    }
});

function omtb_render_route_embed_metabox($post) {
    wp_nonce_field('omtb_route_embed', 'omtb_route_embed_nonce');
    $saved_route = (int) get_post_meta($post->ID, '_omtb_route_embed_route', true);
    $saved_mode = get_post_meta($post->ID, '_omtb_route_embed_mode', true) ?: 'route_card';
    $show_markers = get_post_meta($post->ID, '_omtb_route_embed_markers', true);
    $show_gallery = get_post_meta($post->ID, '_omtb_route_embed_gallery', true);
    $routes = omtb_get_route_options(200);
    $detected = omtb_detect_first_omtb_shortcode($post->post_content);
    $detected_route = $detected && isset($detected['atts']['route']) ? $detected['atts']['route'] : '';
    $box_id = 'omtb-embed-box-' . $post->ID;
    ?>
    <div class="omtb-embed-box" id="<?php echo esc_attr($box_id); ?>">
        <p><label for="omtb_route_embed_route"><strong>Route</strong></label>
        <select name="omtb_route_embed_route" id="omtb_route_embed_route" style="width:100%;">
            <option value="0">Select a route…</option>
            <?php foreach ($routes as $route): ?>
                <option value="<?php echo intval($route->id); ?>" <?php selected($saved_route, $route->id); ?>>
                    #<?php echo intval($route->id); ?> &mdash; <?php echo esc_html($route->name ?: 'Untitled'); ?>
                </option>
            <?php endforeach; ?>
        </select></p>

        <p><label for="omtb_route_embed_mode"><strong>Display</strong></label>
        <select name="omtb_route_embed_mode" id="omtb_route_embed_mode" style="width:100%;">
            <option value="map" <?php selected($saved_mode, 'map'); ?>>Full Map</option>
            <option value="route_card" <?php selected($saved_mode, 'route_card'); ?>>Route Card</option>
            <option value="route_stats" <?php selected($saved_mode, 'route_stats'); ?>>Stats Only</option>
        </select></p>

        <p><label><input type="checkbox" name="omtb_route_embed_markers" value="1" <?php checked($show_markers, '1'); ?> /> Show markers</label></p>
        <p><label><input type="checkbox" name="omtb_route_embed_gallery" value="1" <?php checked($show_gallery, '1'); ?> /> Show gallery pins</label></p>

        <p><strong>Generated shortcode</strong></p>
        <textarea readonly class="widefat omtb-embed-shortcode" rows="2"></textarea>
        <p><button type="button" class="button omtb-embed-copy">Copy shortcode</button></p>

        <?php if ($detected_route): ?>
            <div class="notice inline notice-info">
                <p>Detected shortcode in content referencing route: <code><?php echo esc_html($detected_route); ?></code></p>
            </div>
        <?php elseif ($detected): ?>
            <div class="notice inline notice-warning"><p>Shortcode detected but no route attribute found.</p></div>
        <?php else: ?>
            <div class="notice inline notice-warning"><p>No <code>[omtb_map]</code> shortcode detected in the content.</p></div>
        <?php endif; ?>
    </div>
    <script>
    (function(){
        const box = document.getElementById('<?php echo esc_js($box_id); ?>');
        if (!box) return;
        const fields = box.querySelectorAll('select, input[type="checkbox"]');
        const output = box.querySelector('.omtb-embed-shortcode');
        const copyBtn = box.querySelector('.omtb-embed-copy');
        function buildShortcode(){
            const route = box.querySelector('#omtb_route_embed_route').value;
            const mode = box.querySelector('#omtb_route_embed_mode').value || 'route_card';
            const parts = ['[omtb_map'];
            parts.push('mode="'+mode+'"');
            if (route && route !== '0') {
                parts.push('route="'+route+'"');
            }
            const markers = box.querySelector('input[name="omtb_route_embed_markers"]').checked;
            const gallery = box.querySelector('input[name="omtb_route_embed_gallery"]').checked;
            if (mode === 'map') {
                parts.push('show_markers="'+(markers ? 'true':'false')+'"');
                parts.push('show_gallery="'+(gallery ? 'true':'false')+'"');
            }
            parts.push(']');
            return parts.join(' ');
        }
        function renderShortcode(){
            output.value = buildShortcode();
        }
        fields.forEach(function(el){ el.addEventListener('change', renderShortcode); });
        copyBtn.addEventListener('click', function(){
            navigator.clipboard.writeText(output.value).then(function(){
                copyBtn.textContent = 'Copied!';
                setTimeout(function(){ copyBtn.textContent = 'Copy shortcode'; }, 1500);
            });
        });
        renderShortcode();
    })();
    </script>
    <?php
}

// Routes & Markers meta box (lightweight)
function omtb_render_routes_markers_metabox($post) {
    wp_nonce_field('omtb_routes_markers', 'omtb_routes_markers_nonce');
    $linked = get_post_meta($post->ID, '_omtb_linked_routes', true);
    $linked = is_array($linked) ? $linked : [];
    $csv = implode(',', array_map('intval', $linked));
    $gallery_ids = get_post_meta($post->ID, '_omtb_gallery_ids', true);
    if (!is_array($gallery_ids) || !count($gallery_ids)) {
        $gallery_ids = get_post_meta($post->ID, '_omtb_treweler_gallery', true);
    }
    $gallery_ids = is_array($gallery_ids) ? array_values(array_filter($gallery_ids)) : [];
    ?>
    <style>
      .omtb-box{background:#0B0F16;border:1px solid #2B3240;border-radius:12px;padding:12px 14px;margin-bottom:12px;box-shadow:0 12px 30px rgba(0,0,0,0.35);}
      .omtb-pill{display:inline-flex;align-items:center;gap:6px;background:rgba(15,23,42,0.7);border:1px solid #374151;color:#E5E7EB;padding:6px 10px;border-radius:999px;font-size:13px;}
      .omtb-chip-btn{background:none;border:none;color:#F97316;cursor:pointer;}
      .omtb-thumb-grid{display:flex;flex-wrap:wrap;gap:8px;}
      .omtb-thumb-grid img{border-radius:10px;border:1px solid #2B3240;box-shadow:0 8px 20px rgba(0,0,0,0.25);width:80px;height:80px;object-fit:cover;}
      .omtb-muted{color:#9CA3AF;font-size:12px;}
    </style>
    <div class="omtb-box">
      <p><strong>Linked routes</strong></p>
      <div style="display:flex;gap:8px;align-items:center;margin-bottom:8px;">
        <input type="search" id="omtb-route-search" placeholder="Search routes…" style="flex:1;" />
        <button type="button" class="button" id="omtb-route-search-btn">Find</button>
      </div>
      <div id="omtb-route-search-results" style="max-height:140px;overflow:auto;margin-bottom:8px;"></div>
      <div id="omtb-linked-routes" style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:6px;"></div>
      <input type="hidden" name="omtb_linked_routes_raw" id="omtb_linked_routes_raw" value="<?php echo esc_attr($csv); ?>"/>
      <p class="description">Search and add; or bulk-attach from Routes screen.</p>
    </div>

    <div class="omtb-box" style="margin-top:12px;">
      <p><strong>Post markers</strong></p>
      <div id="omtb-post-marker-map" style="width:100%;height:220px;border:1px solid #2B3240;border-radius:10px;overflow:hidden;margin-top:4px;"></div>
      <p class="description">Click to set lat,lng; then fill details and save.</p>
      <p><input type="text" id="omtb-post-marker-title" placeholder="Title" style="width:100%;margin-top:6px;"/></p>
      <p><input type="text" id="omtb-post-marker-latlng" placeholder="lat,lng" style="width:100%;"/></p>
      <p><input type="text" id="omtb-post-marker-icon" placeholder="Icon (e.g., marker, water)" style="width:100%;"/></p>
      <p><button type="button" class="button" id="omtb-post-marker-save" data-post="<?php echo intval($post->ID); ?>">Save marker</button></p>
      <div id="omtb-post-marker-list" style="margin-top:8px;border-top:1px solid #2B3240;padding-top:8px;"></div>
    </div>
    <hr/>
    <p><strong>Featured image</strong></p>
    <p><button type="button" class="button" id="omtb-set-featured-from-gallery" data-post="<?php echo intval($post->ID); ?>">Set from gallery</button></p>
    <p class="description">Uses the first image in this post's gallery meta (if any).</p>
    <div id="omtb-featured-status" style="margin-top:6px;font-size:12px;color:#cbd5f5;"></div>
    <div class="omtb-box">
      <p style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
        <strong>Gallery images</strong>
        <button type="button" class="button" id="omtb-gallery-select" data-post="<?php echo intval($post->ID); ?>">Select images</button>
      </p>
      <input type="hidden" name="omtb_gallery_ids_raw" id="omtb_gallery_ids_raw" value="<?php echo esc_attr(implode(',', array_map('intval', $gallery_ids))); ?>"/>
      <div id="omtb-gallery-preview" class="omtb-thumb-grid">
        <?php if ($gallery_ids): ?>
          <?php foreach ($gallery_ids as $gid):
            $thumb = wp_get_attachment_image_url($gid, 'thumbnail');
            if (!$thumb) continue;
          ?>
            <img src="<?php echo esc_url($thumb); ?>" alt="Gallery image" data-id="<?php echo intval($gid); ?>"/>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="omtb-muted">No gallery images selected.</div>
        <?php endif; ?>
      </div>
    </div>
    <script>
    jQuery(function($){
      // marker map
      if (typeof L !== 'undefined' && $('#omtb-post-marker-map').length) {
        const mapEl = document.getElementById('omtb-post-marker-map');
        const map = L.map(mapEl, { zoomControl:true, attributionControl:false }).setView([37.5,-119], 4);
        L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png').addTo(map);
        let tempMarker = null;
        map.on('click', function(ev){
          const latlng = ev.latlng.lat.toFixed(5) + ',' + ev.latlng.lng.toFixed(5);
          $('#omtb-post-marker-latlng').val(latlng);
          if (tempMarker) { map.removeLayer(tempMarker); }
          tempMarker = L.circleMarker(ev.latlng, { radius:6, color:'#f97316', fillColor:'#f97316', fillOpacity:0.9 }).addTo(map);
        });
      }
      $('#omtb-post-marker-save').on('click', function(){
        const postId = $(this).data('post');
        const title = $('#omtb-post-marker-title').val();
        const latlng = $('#omtb-post-marker-latlng').val();
        const icon = $('#omtb-post-marker-icon').val() || 'marker';
        if (!latlng) { alert('Enter lat,lng'); return; }
        $.post(ajaxurl, {
          action:'omtb_save_post_marker',
          nonce:'<?php echo esc_js(wp_create_nonce('omtb_route_edit')); ?>',
          post_id: postId,
          title: title,
          latlng: latlng,
          icon: icon
        }).done(function(res){
          alert(res && res.success ? (res.data && res.data.message ? res.data.message : 'Saved') : (res && res.data && res.data.message ? res.data.message : 'Failed'));
        }).fail(function(){ alert('Network error'); });
      });
      // linked routes chips
      const linkedInput = $('#omtb_linked_routes_raw');
      function renderLinked(){
        const wrap = $('#omtb-linked-routes');
        wrap.empty();
        const ids = (linkedInput.val() || '').split(',').map(v=>v.trim()).filter(Boolean);
        ids.forEach(id=>{
          const chip = $('<span class="omtb-pill"></span>').text('#'+id);
          const x = $('<button type="button" class="omtb-chip-btn" aria-label="Remove">×</button>');
          x.on('click', function(){
            const next = ids.filter(v=>v!==id);
            linkedInput.val(next.join(','));
            renderLinked();
          });
          chip.append(x);
          wrap.append(chip);
        });
      }
      renderLinked();
      function addLinked(id){
        const ids = (linkedInput.val() || '').split(',').map(v=>v.trim()).filter(Boolean);
        if (!ids.includes(id)) ids.push(id);
        linkedInput.val(ids.join(','));
        renderLinked();
      }
      $('#omtb-route-search-btn').on('click', function(){
        const term = $('#omtb-route-search').val();
        if (!term) return;
        $('#omtb-route-search-results').text('Searching…');
        $.post(ajaxurl, {
          action:'omtb_route_lookup',
          nonce:'<?php echo esc_js(wp_create_nonce('omtb_route_edit')); ?>',
          term: term
        }).done(function(res){
          const box = $('#omtb-route-search-results');
          box.empty();
          if (!res || !res.success || !res.data || !res.data.results || !res.data.results.length) {
            box.text('No matches.');
            return;
          }
          res.data.results.forEach(function(r){
            const row = $('<div style="padding:6px 8px;border:1px solid #2B3240;border-radius:8px;margin-bottom:6px;cursor:pointer;"></div>');
            row.append('<div><strong>'+r.title+'</strong> (#'+r.id+')</div>');
            if (r.meta) row.append('<div style="color:#9CA3AF;font-size:12px;">'+r.meta+'</div>');
            row.on('click', function(){ addLinked(String(r.id)); });
            box.append(row);
          });
        }).fail(function(){
          $('#omtb-route-search-results').text('Search failed.');
        });
      });

      // load existing markers list
      function loadMarkers(){
        $('#omtb-post-marker-list').text('Loading markers…');
        $.post(ajaxurl, {
          action:'omtb_list_post_markers',
          nonce:'<?php echo esc_js(wp_create_nonce('omtb_route_edit')); ?>',
          post_id: <?php echo intval($post->ID); ?>
        }).done(function(res){
          const box = $('#omtb-post-marker-list');
          box.empty();
          if (!res || !res.success || !res.data || !res.data.markers || !res.data.markers.length) {
            box.text('No markers yet.');
            return;
          }
          res.data.markers.forEach(function(m){
            const row = $('<div style="padding:6px 8px;border:1px solid #2B3240;border-radius:8px;margin-bottom:6px;display:flex;justify-content:space-between;align-items:center;"></div>');
            row.append('<div><strong>'+m.title+'</strong><br><span style="color:#9CA3AF;font-size:12px;">'+m.lat+','+m.lng+' · '+m.icon+'</span></div>');
            const del = $('<button type="button" class="button-link">Delete</button>');
            del.on('click', function(){
              if (!confirm('Delete this marker?')) return;
              $.post(ajaxurl, {
                action:'omtb_delete_post_marker',
                nonce:'<?php echo esc_js(wp_create_nonce('omtb_route_edit')); ?>',
                marker_id: m.id
              }).done(function(){
                loadMarkers();
              });
            });
            row.append(del);
            box.append(row);
          });
        }).fail(function(){
          $('#omtb-post-marker-list').text('Failed to load markers.');
        });
      }
      loadMarkers();

      // gallery picker
      let galleryFrame = null;
      function renderGalleryThumbs(ids){
        const box = $('#omtb-gallery-preview');
        box.empty();
        if (!ids.length){
          box.append('<div class="omtb-muted">No gallery images selected.</div>');
          return;
        }
        ids.forEach(id=>{
          const att = wp.media.attachment(id);
          const sizes = att && att.get && att.get('sizes');
          const url = sizes && sizes.thumbnail ? sizes.thumbnail.url : (att && att.get('url'));
          if (url){
            box.append($('<img>').attr('src', url).attr('data-id', id).attr('alt','Gallery image'));
          } else {
            box.append($('<div class="omtb-pill"></div>').text('#'+id));
          }
        });
      }
      $('#omtb-gallery-select').on('click', function(e){
        e.preventDefault();
        if (galleryFrame){
          galleryFrame.open();
          return;
        }
        galleryFrame = wp.media({
          title: 'Select gallery images',
          button: { text: 'Use selected images' },
          multiple: true
        });
        galleryFrame.on('select', function(){
          const selection = galleryFrame.state().get('selection');
          const ids = [];
          selection.each(function(att){ ids.push(att.id); });
          $('#omtb_gallery_ids_raw').val(ids.join(','));
          renderGalleryThumbs(ids);
        });
        galleryFrame.open();
      });
      const initialIds = ($('#omtb_gallery_ids_raw').val() || '').split(',').map(v=>v.trim()).filter(Boolean);
      if (initialIds.length && wp && wp.media){
        renderGalleryThumbs(initialIds);
      }

      $('#omtb-set-featured-from-gallery').on('click', function(){
        const postId = $(this).data('post');
        const $status = $('#omtb-featured-status');
        $status.text('Setting featured image…');
        $.post(ajaxurl, {
          action:'omtb_set_featured_from_gallery',
          nonce:'<?php echo esc_js(wp_create_nonce('omtb_route_edit')); ?>',
          post_id: postId
        }).done(function(res){
          if (res && res.success) {
            $status.text(res.data && res.data.message ? res.data.message : 'Featured set');
          } else {
            $status.text(res && res.data && res.data.message ? res.data.message : 'Failed');
          }
        }).fail(function(){
          $status.text('Network error');
        });
      });
    });
    </script>
    <?php
}

add_action('save_post', function($post_id){
    if (!isset($_POST['omtb_routes_markers_nonce']) || !wp_verify_nonce($_POST['omtb_routes_markers_nonce'], 'omtb_routes_markers')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    $raw = isset($_POST['omtb_linked_routes_raw']) ? sanitize_text_field(wp_unslash($_POST['omtb_linked_routes_raw'])) : '';
    $ids = array_filter(array_map('intval', array_map('trim', explode(',', $raw))));
    update_post_meta($post_id, '_omtb_linked_routes', array_values(array_unique($ids)));
    if (isset($_POST['omtb_gallery_ids_raw'])) {
        $graw = sanitize_text_field(wp_unslash($_POST['omtb_gallery_ids_raw']));
        $gids = array_filter(array_map('intval', array_map('trim', explode(',', $graw))));
        update_post_meta($post_id, '_omtb_gallery_ids', array_values($gids));
    }
});

// AJAX: route lookup
add_action('wp_ajax_omtb_route_lookup', function(){
    if (!current_user_can('edit_posts')) wp_send_json_error(['message'=>'Unauthorized'], 403);
    check_ajax_referer('omtb_route_edit', 'nonce');
    global $wpdb;
    $term = sanitize_text_field($_POST['term'] ?? '');
    if (!$term) wp_send_json_error(['message'=>'Missing term'], 400);
    $routes_table = omtb_routes_table_name();
    $like = '%' . $wpdb->esc_like($term) . '%';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id,name,distance_km,elevation_gain_m FROM {$routes_table} WHERE name LIKE %s ORDER BY id DESC LIMIT 20", $like));
    $results = [];
    if ($rows) {
        foreach ($rows as $r) {
            $meta = [];
            if ($r->distance_km) $meta[] = round($r->distance_km * 0.621371,1).' mi';
            if ($r->elevation_gain_m) $meta[] = '+'.round($r->elevation_gain_m * 3.28084).' ft';
            $results[] = [
                'id' => (int)$r->id,
                'title' => $r->name ?: 'Route '.$r->id,
                'meta' => implode(' · ', $meta)
            ];
        }
    }
    wp_send_json_success(['results'=>$results]);
});

// Save a marker tied to a post (standalone)
add_action('wp_ajax_omtb_save_post_marker', function(){
    if (!current_user_can('edit_posts')) wp_send_json_error(['message'=>'Unauthorized'], 403);
    check_ajax_referer('omtb_route_edit', 'nonce');
    $post_id = intval($_POST['post_id'] ?? 0);
    $title = sanitize_text_field($_POST['title'] ?? '');
    $latlng = sanitize_text_field($_POST['latlng'] ?? '');
    $icon = sanitize_text_field($_POST['icon'] ?? 'marker');
    if (!$post_id || !$latlng) wp_send_json_error(['message'=>'Missing data'], 400);
    $parts = array_map('trim', explode(',', $latlng));
    if (count($parts) < 2) wp_send_json_error(['message'=>'Invalid lat,lng'], 400);
    $lat = floatval($parts[0]); $lng = floatval($parts[1]);
    $marker_id = wp_insert_post([
        'post_title' => $title ?: 'Marker',
        'post_type' => 'omtb_marker',
        'post_status' => 'publish',
    ]);
    if (is_wp_error($marker_id)) wp_send_json_error(['message'=>'Failed to create marker']);
    update_post_meta($marker_id, '_omtb_marker_lat', $lat);
    update_post_meta($marker_id, '_omtb_marker_lng', $lng);
    update_post_meta($marker_id, '_omtb_marker_icon', $icon);
    update_post_meta($marker_id, '_omtb_marker_post', $post_id);
    wp_send_json_success(['message'=>'Marker saved', 'marker_id'=>$marker_id]);
});

// AJAX: list/delete post markers
add_action('wp_ajax_omtb_list_post_markers', function(){
    if (!current_user_can('edit_posts')) wp_send_json_error(['message'=>'Unauthorized'], 403);
    check_ajax_referer('omtb_route_edit', 'nonce');
    $post_id = intval($_POST['post_id'] ?? 0);
    if (!$post_id) wp_send_json_error(['message'=>'Missing post'], 400);
    $markers = get_posts([
        'post_type' => 'omtb_marker',
        'post_status' => 'publish',
        'meta_key' => '_omtb_marker_post',
        'meta_value' => $post_id,
        'posts_per_page' => 100,
    ]);
    $out = [];
    foreach ($markers as $m) {
        $out[] = [
            'id' => $m->ID,
            'title' => get_the_title($m) ?: 'Marker',
            'lat' => (float) get_post_meta($m->ID, '_omtb_marker_lat', true),
            'lng' => (float) get_post_meta($m->ID, '_omtb_marker_lng', true),
            'icon' => get_post_meta($m->ID, '_omtb_marker_icon', true) ?: 'marker',
        ];
    }
    wp_send_json_success(['markers'=>$out]);
});

add_action('wp_ajax_omtb_delete_post_marker', function(){
    if (!current_user_can('edit_posts')) wp_send_json_error(['message'=>'Unauthorized'], 403);
    check_ajax_referer('omtb_route_edit', 'nonce');
    $marker_id = intval($_POST['marker_id'] ?? 0);
    if (!$marker_id) wp_send_json_error(['message'=>'Missing marker'], 400);
    wp_delete_post($marker_id, true);
    wp_send_json_success(['message'=>'Deleted']);
});

// Gallery source meta box
function omtb_render_gallery_source_metabox($post){
    wp_nonce_field('omtb_gallery_source', 'omtb_gallery_source_nonce');
    $source = get_post_meta($post->ID, '_omtb_gallery_source', true) ?: '';
    $folder = get_post_meta($post->ID, '_omtb_gallery_folder', true) ?: '';
    ?>
    <p><strong>Gallery source</strong></p>
    <p>
      <select name="omtb_gallery_source" style="width:100%;">
        <option value="">None</option>
        <option value="wplr" <?php selected($source, 'wplr'); ?>>Meow WPLR / Photo Engine</option>
        <option value="folder" <?php selected($source, 'folder'); ?>>Gallery folder (manual)</option>
        <option value="media" <?php selected($source, 'media'); ?>>Media library selection</option>
      </select>
    </p>
    <p><input type="text" name="omtb_gallery_folder" value="<?php echo esc_attr($folder); ?>" placeholder="Folder ID/path or note" style="width:100%;"/></p>
    <p class="description">Stores your chosen gallery source so maps/popups can reference it. Does not auto-fetch without plugin integration.</p>
    <?php
}

add_action('save_post', function($post_id){
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['omtb_gallery_source_nonce']) && wp_verify_nonce($_POST['omtb_gallery_source_nonce'], 'omtb_gallery_source')) {
        $source = sanitize_text_field($_POST['omtb_gallery_source'] ?? '');
        $folder = sanitize_text_field($_POST['omtb_gallery_folder'] ?? '');
        update_post_meta($post_id, '_omtb_gallery_source', $source);
        update_post_meta($post_id, '_omtb_gallery_folder', $folder);
    }
});

// AJAX: set featured image from gallery meta
add_action('wp_ajax_omtb_set_featured_from_gallery', function(){
    if (!current_user_can('edit_posts')) wp_send_json_error(['message'=>'Unauthorized'], 403);
    $post_id = intval($_POST['post_id'] ?? 0);
    check_ajax_referer('omtb_route_edit', 'nonce');
    if (!$post_id) wp_send_json_error(['message'=>'Missing post'], 400);
    $gallery = get_post_meta($post_id, '_omtb_gallery_ids', true);
    if (!is_array($gallery) || !count($gallery)) {
        $gallery = get_post_meta($post_id, '_omtb_treweler_gallery', true);
    }
    if (!is_array($gallery) || !count($gallery)) {
        wp_send_json_error(['message'=>'No gallery found on this post']);
    }
    $img_id = intval(reset($gallery));
    if (!$img_id) wp_send_json_error(['message'=>'Invalid image']);
    set_post_thumbnail($post_id, $img_id);
    wp_send_json_success(['message'=>'Featured image set from gallery', 'image_id'=>$img_id]);
});
function omtb_render_post_map_metabox($post) {
    wp_nonce_field('omtb_post_map', 'omtb_post_map_nonce');
    $presets = get_option('omtb_map_presets', []);
    if (!is_array($presets)) $presets = [];
    $saved = [
        'preset'   => get_post_meta($post->ID, '_omtb_map_preset', true),
        'style'    => get_post_meta($post->ID, '_omtb_map_style', true),
        'route'    => get_post_meta($post->ID, '_omtb_map_route', true),
        'cat'      => get_post_meta($post->ID, '_omtb_map_cat', true),
        'cat2'     => get_post_meta($post->ID, '_omtb_map_cat2', true),
        'height'   => get_post_meta($post->ID, '_omtb_map_height', true),
        'show_list' => get_post_meta($post->ID, '_omtb_map_show_list', true),
        'show_controls' => get_post_meta($post->ID, '_omtb_map_show_controls', true),
        'show_markers' => get_post_meta($post->ID, '_omtb_map_show_markers', true),
        'show_posts' => get_post_meta($post->ID, '_omtb_map_show_posts', true),
        'show_routes' => get_post_meta($post->ID, '_omtb_map_show_routes', true),
        'show_gallery' => get_post_meta($post->ID, '_omtb_map_show_gallery', true),
    ];
    ?>
    <p><strong>Preset</strong><br>
    <select name="omtb_map_preset" style="width:100%;">
        <option value="">(None)</option>
        <?php foreach ($presets as $slug => $cfg): ?>
            <option value="<?php echo esc_attr($slug); ?>" <?php selected($saved['preset'], $slug); ?>>
                <?php echo esc_html($slug); ?>
            </option>
        <?php endforeach; ?>
    </select></p>

    <p><label>Route IDs<br><input type="text" name="omtb_map_route" value="<?php echo esc_attr($saved['route']); ?>" style="width:100%;" placeholder="14,22"></label></p>
    <p><label>Category (cat)<br><input type="text" name="omtb_map_cat" value="<?php echo esc_attr($saved['cat']); ?>" style="width:100%;" placeholder="123"></label></p>
    <p><label>Category 2 (cat2)<br><input type="text" name="omtb_map_cat2" value="<?php echo esc_attr($saved['cat2']); ?>" style="width:100%;" placeholder="124"></label></p>
    <p><label>Base style<br><input type="text" name="omtb_map_style" value="<?php echo esc_attr($saved['style']); ?>" style="width:100%;" placeholder="Terrain / Dark / Imagery"></label></p>
    <p><label>Height (px)<br><input type="number" name="omtb_map_height" value="<?php echo esc_attr($saved['height'] ?: '520'); ?>" style="width:100%;"></label></p>
    <p><strong>Show/hide</strong><br>
        <label><input type="checkbox" name="omtb_map_show_list" value="1" <?php checked($saved['show_list'], '1'); ?>> List</label><br>
        <label><input type="checkbox" name="omtb_map_show_controls" value="1" <?php checked($saved['show_controls'], '1'); ?>> Controls</label><br>
        <label><input type="checkbox" name="omtb_map_show_markers" value="1" <?php checked($saved['show_markers'], '1'); ?>> Markers</label><br>
        <label><input type="checkbox" name="omtb_map_show_posts" value="1" <?php checked($saved['show_posts'], '1'); ?>> Posts</label><br>
        <label><input type="checkbox" name="omtb_map_show_routes" value="1" <?php checked($saved['show_routes'], '1'); ?>> Routes</label><br>
        <label><input type="checkbox" name="omtb_map_show_gallery" value="1" <?php checked($saved['show_gallery'], '1'); ?>> Gallery pins</label>
    </p>
    <p class="description">Use shortcode with these settings:<br>
        <code id="omtb-map-shortcode-<?php echo esc_attr($post->ID); ?>">[omtb_map<?php echo $saved['preset'] ? ' preset=&quot;'.esc_attr($saved['preset']).'&quot;' : ''; ?> post="<?php echo esc_attr($post->ID); ?>"]</code>
    </p>
    <script>
    (function(){
      const code = document.getElementById('omtb-map-shortcode-<?php echo esc_js($post->ID); ?>');
      const box = code ? code.closest('.inside') : null;
      if (!code || !box) return;
      function build(){
        const preset = box.querySelector('[name="omtb_map_preset"]').value.trim();
        const route = box.querySelector('[name="omtb_map_route"]').value.trim();
        const cat = box.querySelector('[name="omtb_map_cat"]').value.trim();
        const cat2 = box.querySelector('[name="omtb_map_cat2"]').value.trim();
        const style = box.querySelector('[name="omtb_map_style"]').value.trim();
        const height = box.querySelector('[name="omtb_map_height"]').value.trim();
        const params = [];
        if (preset) params.push('preset="'+preset+'"');
        params.push('post="<?php echo esc_js($post->ID); ?>"');
        if (route) params.push('route="'+route+'"');
        if (cat) params.push('cat="'+cat+'"');
        if (cat2) params.push('cat2="'+cat2+'"');
        if (style) params.push('style="'+style.replace(/"/g,'&quot;')+'"');
        if (height) params.push('height="'+height+'"');
        ['show_list','show_controls','show_markers','show_posts','show_routes','show_gallery'].forEach(function(key){
          const cb = box.querySelector('[name="omtb_map_'+key+'"]');
          if (cb && !cb.checked) params.push(key+'="false"');
        });
        code.textContent = '[omtb_map '+params.join(' ')+']';
      }
      box.querySelectorAll('input,select').forEach(function(el){
        el.addEventListener('input', build);
        el.addEventListener('change', build);
      });
      build();
    })();
    </script>
    <?php
}

add_action('save_post', function ($post_id) {
    if (!isset($_POST['omtb_route_embed_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['omtb_route_embed_nonce'])), 'omtb_route_embed')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    $route = isset($_POST['omtb_route_embed_route']) ? (int) $_POST['omtb_route_embed_route'] : 0;
    $mode = isset($_POST['omtb_route_embed_mode']) ? sanitize_text_field(wp_unslash($_POST['omtb_route_embed_mode'])) : 'route_card';
    $markers = isset($_POST['omtb_route_embed_markers']) ? '1' : '';
    $gallery = isset($_POST['omtb_route_embed_gallery']) ? '1' : '';
    update_post_meta($post_id, '_omtb_route_embed_route', $route);
    update_post_meta($post_id, '_omtb_route_embed_mode', $mode);
    update_post_meta($post_id, '_omtb_route_embed_markers', $markers);
    update_post_meta($post_id, '_omtb_route_embed_gallery', $gallery);
});

add_action('save_post', function ($post_id) {
    if (!isset($_POST['omtb_post_map_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['omtb_post_map_nonce'])), 'omtb_post_map')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    $fields = [
        '_omtb_map_preset' => 'text',
        '_omtb_map_style' => 'text',
        '_omtb_map_route' => 'text',
        '_omtb_map_cat' => 'text',
        '_omtb_map_cat2' => 'text',
        '_omtb_map_height' => 'text',
        '_omtb_map_show_list' => 'checkbox',
        '_omtb_map_show_controls' => 'checkbox',
        '_omtb_map_show_markers' => 'checkbox',
        '_omtb_map_show_posts' => 'checkbox',
        '_omtb_map_show_routes' => 'checkbox',
        '_omtb_map_show_gallery' => 'checkbox',
    ];
    foreach ($fields as $meta_key => $type) {
        if ($type === 'checkbox') {
            $val = isset($_POST[str_replace('_omtb_', 'omtb_', $meta_key)]) ? '1' : '';
        } else {
            $val = isset($_POST[str_replace('_omtb_', 'omtb_', $meta_key)]) ? sanitize_text_field(wp_unslash($_POST[str_replace('_omtb_', 'omtb_', $meta_key)])) : '';
        }
        update_post_meta($post_id, $meta_key, $val);
    }
});

function omtb_run_site_scan(): array {
    $issues = [];
    $now = current_time('mysql');
    $source = [];
    $start = microtime(true);
    $severityCount = ['info' => 0, 'warning' => 0, 'critical' => 0];
    $states = omtb_get_scan_states_map(); // hash => state (ignored/resolved)

    // Broken links: check recent posts/pages
    $broken_links = [];
    $recent = new WP_Query([
        'post_type' => ['post', 'page'],
        'posts_per_page' => 5,
        'post_status' => 'publish',
    ]);
    $links = [];
    foreach ($recent->posts as $post) {
        if (count($links) >= 20) break;
        $content = $post->post_content ?? '';
        if (preg_match_all('#href=[\'"]([^\'"]+)#i', $content, $m)) {
            foreach ($m[1] as $href) {
                if (count($links) >= 20) break;
                if (stripos($href, 'http') !== 0) continue;
                $links[] = ['url' => $href, 'post' => get_the_title($post)];
            }
        }
    }
    foreach ($links as $l) {
        $res = wp_remote_head($l['url'], ['timeout' => 6, 'redirection' => 2]);
        if (is_wp_error($res)) {
            $broken_links[] = ['url' => $l['url'], 'post' => $l['post'], 'error' => $res->get_error_message()];
            continue;
        }
        $code = wp_remote_retrieve_response_code($res);
        if ($code >= 400) {
            $broken_links[] = ['url' => $l['url'], 'post' => $l['post'], 'status' => $code];
        }
    }
    if ($broken_links) {
        $issues[] = omtb_issue('broken_links', 'warning', $broken_links, $states);
        $severityCount['warning']++;
    }
    $source['links_checked'] = count($links);

    // SEO basics
    $seo = [];
    if (!get_option('blogdescription')) $seo[] = 'Missing site tagline/description.';
    if (get_option('blog_public') === '0') $seo[] = 'Search engine visibility is discouraged (blog_public=0).';
    if (!wp_get_document_title()) $seo[] = 'Missing document title.';
    if ($seo) {
        $issues[] = omtb_issue('seo', 'info', $seo, $states);
        $severityCount['info']++;
    }
    $source['seo_checks'] = count($seo);

    // Plugin health
    $inactive = [];
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $all_plugins = get_plugins();
    foreach ($all_plugins as $path => $data) {
        if (!is_plugin_active($path)) {
            $inactive[] = $data['Name'] ?? $path;
        }
    }
    $updates = get_plugin_updates();
    $outdated = [];
    if (is_array($updates)) {
        foreach ($updates as $path => $info) {
            $outdated[] = [
                'name' => $info->Name ?? $path,
                'current' => $info->Version ?? '',
                'new' => $info->update->new_version ?? '',
            ];
        }
    }
    if ($inactive) {
        $issues[] = omtb_issue('plugin_inactive', 'info', $inactive, $states);
        $severityCount['info']++;
    }
    if ($outdated) {
        $issues[] = omtb_issue('plugin_updates', 'warning', $outdated, $states);
        $severityCount['warning']++;
    }

    // Conflict hints (multiple security plugins)
    $security = [];
    $conflicts = [];
    $security['wordfence'] = class_exists('wordfence');
    $security['aios'] = class_exists('AIO_WP_Security');
    $security['sucuri'] = class_exists('SucuriScan');
    $active_sec = array_keys(array_filter($security));
    if (count($active_sec) > 1) {
        $conflicts[] = 'Multiple security plugins active: ' . implode(', ', $active_sec);
    }
    // Known conflict pairs (minimal)
    $conflict_map = [
        ['w3-total-cache/w3-total-cache.php', 'wp-super-cache/wp-cache.php', 'Two caching plugins active'],
        ['wordfence/wordfence.php', 'all-in-one-wp-security-and-firewall/wp-security.php', 'Two security plugins active'],
    ];
    if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $active_plugins = array_filter((array) get_option('active_plugins', []));
    foreach ($conflict_map as $pair) {
        [$p1, $p2, $msg] = $pair;
        if (in_array($p1, $active_plugins, true) && in_array($p2, $active_plugins, true)) {
            $conflicts[] = $msg;
        }
    }
    if ($conflicts) {
        $issues[] = omtb_issue('plugin_conflict', 'warning', $conflicts, $states);
        $severityCount['warning']++;
    }

    // Vulnerable versions (static hints)
    $vuln_map = [
        'revslider/revslider.php' => '6.7.0',
        'woocommerce/woocommerce.php' => '8.2.0',
        'elementor/elementor.php' => '3.20.0',
    ];
    $vuln_hits = [];
    foreach ($all_plugins as $path => $data) {
        foreach ($vuln_map as $slug => $ver) {
            if (stripos($path, $slug) !== false) {
                $cur = $data['Version'] ?? '0';
                if (version_compare($cur, $ver, '<=')) {
                    $vuln_hits[] = ['plugin' => $data['Name'] ?? $slug, 'version' => $cur, 'vulnerable_upto' => $ver];
                }
            }
        }
    }
    if ($vuln_hits) {
        $issues[] = omtb_issue('vulnerable_versions', 'critical', $vuln_hits, $states);
        $severityCount['critical']++;
    }

    // Security headers / TLS basic check
    $security_headers = [];
    $home = home_url();
    $res = wp_remote_head($home, ['timeout' => 6, 'redirection' => 2]);
    if (!is_wp_error($res)) {
        $h = wp_remote_retrieve_headers($res);
        $need = ['content-security-policy','strict-transport-security','x-frame-options','x-content-type-options','referrer-policy','permissions-policy'];
        foreach ($need as $key) {
            if (empty($h[$key])) {
                $security_headers[] = "Missing header: {$key}";
            }
        }
    }
    if ($security_headers) {
        $issues[] = omtb_issue('security_headers', 'info', $security_headers, $states);
        $severityCount['info']++;
    }

    // Cache headers / performance quick check
    $cache_header_issue = [];
    $cache_head = wp_remote_head($home, ['timeout' => 6, 'redirection' => 2]);
    if (!is_wp_error($cache_head)) {
        $h = wp_remote_retrieve_headers($cache_head);
        if (empty($h['cache-control']) && empty($h['etag'])) {
            $cache_header_issue[] = 'Missing cache-control/etag on home.';
        }
    }
    if ($cache_header_issue) {
        $issues[] = omtb_issue('cache_headers', 'info', $cache_header_issue, $states);
        $severityCount['info']++;
    }

    // Basic SEO per-page check (top 10 posts/pages)
    $seo_pages = [];
    $top = new WP_Query([
        'post_type' => ['post','page'],
        'post_status' => 'publish',
        'posts_per_page' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
    ]);
    foreach ($top->posts as $p) {
        $content = $p->post_content ?? '';
        $has_h1 = (bool) preg_match('#<h1[^>]*>#i', $content);
        $imgs = [];
        if (preg_match_all('#<img [^>]*>#i', $content, $m)) {
            foreach ($m[0] as $imgTag) {
                if (!preg_match('#alt=['."'".'"]([^'."'".'"]*)#i', $imgTag)) {
                    $imgs[] = 'Missing alt';
                }
            }
        }
        $meta_desc = get_post_meta($p->ID, '_yoast_wpseo_metadesc', true) ?: get_post_meta($p->ID, '_aioseo_description', true);
        $noindex = get_post_meta($p->ID, '_aioseop_noindex', true) === 'on' || get_post_meta($p->ID, '_yoast_wpseo_meta-robots-noindex', true);
        $issues_page = [];
        if (!$has_h1) $issues_page[] = 'No H1';
        if ($imgs) $issues_page[] = 'Images missing alt: ' . count($imgs);
        if (!$meta_desc) $issues_page[] = 'Missing meta description';
        if ($noindex) $issues_page[] = 'Noindex set';
        if ($issues_page) {
            $seo_pages[] = [
                'id' => $p->ID,
                'title' => get_the_title($p),
                'url' => get_permalink($p),
                'issues' => $issues_page,
            ];
        }
    }
    if ($seo_pages) {
        $issues[] = omtb_issue('seo_per_page', 'info', $seo_pages, $states);
        $severityCount['info']++;
    }

    // Cron overdue
    $cron_issues = [];
    $cron = _get_cron_array();
    $now_ts = time();
    if (is_array($cron)) {
        foreach ($cron as $ts => $hooks) {
            if ($ts < $now_ts - 300) { // overdue by >5 minutes
                foreach ($hooks as $hook => $events) {
                    $cron_issues[] = ['hook' => $hook, 'scheduled_for' => date('c', $ts)];
                }
            }
        }
    }
    if ($cron_issues) {
        $issues[] = omtb_issue('cron_overdue', 'info', $cron_issues, $states);
        $severityCount['info']++;
    }

    // Autoload bloat / transients
    global $wpdb;
    $autoload_size = (int) $wpdb->get_var("SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload = 'yes'");
    $autoload_mb = round($autoload_size / 1024 / 1024, 2);
    if ($autoload_mb > 8) {
        $issues[] = omtb_issue('autoload_bloat', 'warning', ["Autoload size ~{$autoload_mb} MB (threshold 8MB)"], $states);
        $severityCount['warning']++;
    }

    $expired_transients = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
        $wpdb->esc_like('_transient_timeout_') . '%',
        time()
    ));
    if ($expired_transients > 0) {
        $issues[] = omtb_issue('expired_transients', 'info', ["Expired transients: {$expired_transients}"], $states);
        $severityCount['info']++;
    }

    // Debug log tail (bucket errors + entries)
    $log_tail = omtb_tail_logs();
    $log_issues = $log_tail['buckets'] ?? [];
    if (!empty($log_tail['entries'])) {
        $debug['log_entries'] = $log_tail['entries'];
    }
    if ($log_issues) {
        $issues[] = omtb_issue('debug_log', 'warning', $log_issues, $states);
        $severityCount['warning']++;
    }

    // Debug readout
    $debug = [
        'timestamp' => $now,
        'php_version' => PHP_VERSION,
        'wp_version' => get_bloginfo('version'),
        'wp_debug' => defined('WP_DEBUG') ? WP_DEBUG : false,
        'script_debug' => defined('SCRIPT_DEBUG') ? SCRIPT_DEBUG : false,
        'memory_limit' => ini_get('memory_limit'),
        'site_url' => get_site_url(),
    ];

    $result = [
        'run_at' => $now,
        'issues' => $issues,
        'summary' => [
            'broken_links' => count($broken_links),
            'plugin_updates' => count($outdated),
            'inactive_plugins' => count($inactive),
            'conflicts' => count($conflicts),
            'seo_flags' => count($seo),
            'security_headers' => count($security_headers),
            'cron_overdue' => count($cron_issues),
            'autoload_mb' => $autoload_mb,
            'expired_transients' => $expired_transients,
            'log_signatures' => count($log_issues),
            'severity' => $severityCount,
        ],
        'debug' => $debug,
        'source' => $source,
        'duration_ms' => round((microtime(true) - $start) * 1000, 1),
        'severity' => $severityCount,
    ];

    // persist run
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $wpdb->insert(
        $table,
        [
            'type'         => 'scan_run',
            'reference_id' => wp_generate_uuid4(),
            'meta'         => wp_json_encode($result),
            'created_at'   => current_time('mysql'),
            'updated_at'   => current_time('mysql'),
        ],
        ['%s','%s','%s','%s','%s']
    );

    return $result;
}

function omtb_get_scan_history(): array {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE type = %s ORDER BY created_at DESC LIMIT 10", 'scan_run'));
    $out = [];
    foreach ($rows as $r) {
        $meta = json_decode($r->meta ?? '', true) ?: [];
        $out[] = [
            'id' => $r->id,
            'run_at' => $meta['run_at'] ?? $r->created_at,
            'summary' => $meta['summary'] ?? [],
            'duration_ms' => $meta['duration_ms'] ?? null,
        ];
    }
    return $out;
}

function omtb_issue(string $type, string $severity, $details, array $states): array {
    $hash = md5($type . wp_json_encode($details));
    $state = $states[$hash] ?? null;
    return [
        'type' => $type,
        'severity' => $severity,
        'details' => $details,
        'hash' => $hash,
        'state' => $state, // ignored/resolved/null
    ];
}

function omtb_get_scan_states_map(): array {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT meta FROM {$table} WHERE type = %s", 'scan_ignore'));
    $map = [];
    foreach ($rows as $r) {
        $meta = json_decode($r->meta ?? '', true) ?: [];
        if (!empty($meta['hash']) && !empty($meta['state'])) {
            $map[$meta['hash']] = $meta['state'];
        }
    }
    return $map;
}

function omtb_set_scan_state(string $hash, string $type, string $state): bool {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    return (bool) $wpdb->insert(
        $table,
        [
            'type'         => 'scan_ignore',
            'reference_id' => wp_generate_uuid4(),
            'meta'         => wp_json_encode(['hash' => $hash, 'type' => $type, 'state' => $state, 'set_at' => current_time('mysql')]),
            'created_at'   => current_time('mysql'),
            'updated_at'   => current_time('mysql'),
        ],
        ['%s','%s','%s','%s','%s']
    );
}

function omtb_get_last_scan() {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE type = %s ORDER BY created_at DESC LIMIT 1", 'scan_run'));
    if (!$row) return null;
    $meta = json_decode($row->meta ?? '', true) ?: [];
    return $meta;
}

function omtb_run_fix(string $task) {
    global $wpdb;
    switch ($task) {
        case 'clear_expired_transients':
            $now = time();
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like('_transient_timeout_') . '%', $now));
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like('_site_transient_timeout_') . '%', $now));
            return ['cleared' => $wpdb->rows_affected];
        case 'rotate_debug_log':
            $path = WP_CONTENT_DIR . '/debug.log';
            if (!file_exists($path)) return ['note' => 'No debug.log present'];
            $bak = WP_CONTENT_DIR . '/debug-' . date('Ymd-His') . '.log';
            @rename($path, $bak);
            @file_put_contents($path, '');
            return ['rotated_to' => basename($bak)];
        case 'enable_security_headers':
            update_option('omtb_security_headers_enabled', '1');
            return ['enabled' => true];
        case 'trim_autoload':
            // soft trim: delete orphaned transients autoloaded
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE autoload = 'yes' AND option_name LIKE '_transient_%'");
            return ['trimmed' => $wpdb->rows_affected];
        default:
            return new WP_Error('omtb_fix_unknown', 'Unknown fix task');
    }
}

function omtb_tail_logs(): array {
    $log_path = WP_CONTENT_DIR . '/debug.log';
    if (!file_exists($log_path) || !is_readable($log_path)) {
        return ['entries' => [], 'buckets' => []];
    }
    $max_bytes = 200000; // ~200KB
    $tail = '';
    $fh = @fopen($log_path, 'r');
    if ($fh) {
        $size = @filesize($log_path);
        if ($size === false) {
            $size = 0;
        }
        $start = max(0, $size - $max_bytes);
        if ($start > 0) {
            fseek($fh, $start, SEEK_SET);
        } else {
            rewind($fh);
        }
        $tail = stream_get_contents($fh);
        fclose($fh);
    } else {
        $tail = @file_get_contents($log_path) ?: '';
    }
    $lines = array_filter(array_map('trim', explode("\n", $tail)));
    $buckets = [];
    $entries = [];
    foreach ($lines as $line) {
        if (stripos($line, 'PHP') === false && stripos($line, 'Fatal') === false && stripos($line, 'Warning') === false) continue;
        $sig = preg_replace('/\\[.*?\\]/', '', $line);
        $sig = substr($sig, 0, 200);
        $hash = md5($sig);
        if (!isset($buckets[$hash])) $buckets[$hash] = ['signature' => $sig, 'count' => 0];
        $buckets[$hash]['count']++;
        if (count($entries) < 50) {
            $entries[] = $line;
        }
    }
    return ['entries' => $entries, 'buckets' => array_values($buckets)];
}

function omtb_parse_gpx_stats(int $attach_id, string $content): array {
    // lightweight GPX parser to extract distance, elevation, path, time
    $distance = 0;
    $gain = 0;
    $loss = 0;
    $durationSeconds = 0;
    $lastTime = null;
    $firstTime = null;
    $lastEle = null;
    $lastLat = null;
    $lastLng = null;
    $firstLat = null;
    $firstLng = null;
    $path = [];
    $sampleEvery = 8;
    $idx = 0;
    $eleProfile = [];
    if (preg_match_all('#<trkpt[^>]*lat="([^"]+)"[^>]*lon="([^"]+)"[^>]*>\\s*(?:<ele>([^<]+)</ele>)?\\s*(?:<time>([^<]+)</time>)?#i', $content, $m, PREG_SET_ORDER)) {
        foreach ($m as $pt) {
            $lat = (float) $pt[1];
            $lng = (float) $pt[2];
            $ele = isset($pt[3]) ? (float) $pt[3] : null;
            $tm  = isset($pt[4]) ? strtotime($pt[4]) : null;
            if ($firstLat === null && $firstLng === null) {
                $firstLat = $lat;
                $firstLng = $lng;
            }
            if ($idx % $sampleEvery === 0) {
                $path[] = [$lat, $lng];
            }
            if ($ele !== null) {
                $eleProfile[] = $ele;
            }
            if ($tm && $firstTime === null) $firstTime = $tm;
            if ($tm && $lastTime !== null) {
                $durationSeconds += max(0, $tm - $lastTime);
            }
            if ($lastLat !== null && $lastLng !== null) {
                $distance += omtb_haversine($lastLat, $lastLng, $lat, $lng);
            }
            if ($ele !== null && $lastEle !== null) {
                $delta = $ele - $lastEle;
                if ($delta > 0) $gain += $delta;
                else $loss += abs($delta);
            }
            $lastLat = $lat;
            $lastLng = $lng;
            $lastEle = $ele;
            $lastTime = $tm ?? $lastTime;
            $idx++;
        }
    }
    // If no incremental time differences found, but we have first/last times, use that range
    if ($durationSeconds <= 0 && $firstTime !== null && $lastTime !== null && $lastTime > $firstTime) {
        $durationSeconds = $lastTime - $firstTime;
    }
    $distance = round($distance, 2);
    $gain = round($gain, 1);
    $loss = round($loss, 1);
    $avgSpeed = ($durationSeconds > 0) ? round(($distance / ($durationSeconds / 3600)), 3) : 0;
    update_post_meta($attach_id, '_omtb_gpx_distance', $distance);
    update_post_meta($attach_id, '_omtb_gpx_gain', $gain);
    update_post_meta($attach_id, '_omtb_gpx_loss', $loss);
    if ($durationSeconds > 0) {
        update_post_meta($attach_id, '_omtb_gpx_duration', $durationSeconds);
        update_post_meta($attach_id, '_omtb_gpx_avg_speed', $avgSpeed);
    }
    // Seed start/end if not provided
    if ($firstLat !== null && $firstLng !== null) {
        $existing_start = get_post_meta($attach_id, '_omtb_gpx_start', true);
        $existing_end = get_post_meta($attach_id, '_omtb_gpx_end', true);
        if (!$existing_start) update_post_meta($attach_id, '_omtb_gpx_start', $firstLat . ',' . $firstLng);
        if ($lastLat !== null && $lastLng !== null && !$existing_end) {
            update_post_meta($attach_id, '_omtb_gpx_end', $lastLat . ',' . $lastLng);
        }
    }
    if ($path) {
        update_post_meta($attach_id, '_omtb_gpx_path', wp_json_encode($path));
    }
    if ($eleProfile) {
        // reduce to ~80 points for sparkline
        $target = 80;
        $count = count($eleProfile);
        if ($count > $target) {
            $step = max(1, floor($count / $target));
            $reduced = [];
            for ($i = 0; $i < $count; $i += $step) {
                $reduced[] = $eleProfile[$i];
            }
            $eleProfile = $reduced;
        }
        update_post_meta($attach_id, '_omtb_gpx_profile', wp_json_encode($eleProfile));
    }
    return [
        'distance_km'      => $distance,
        'elevation_gain_m' => $gain,
        'elevation_loss_m' => $loss,
        'duration_s'       => $durationSeconds,
        'avg_speed_kmh'    => $avgSpeed,
        'start_lat'        => $firstLat,
        'start_lng'        => $firstLng,
        'end_lat'          => $lastLat,
        'end_lng'          => $lastLng,
        'path'             => $path,
        'profile'          => $eleProfile,
        'points_count'     => count($path),
    ];
}

function omtb_parse_geojson_stats(string $content): array {
    $distance = 0;
    $gain = 0; $loss = 0;
    $coords = [];
    $data = json_decode($content, true);
    if (!$data) return [];
    // Attempt to find coordinates in common places
    if (isset($data['features']) && is_array($data['features'])) {
        foreach ($data['features'] as $feat) {
            if (isset($feat['geometry']['coordinates']) && is_array($feat['geometry']['coordinates'])) {
                $coords = $feat['geometry']['coordinates'];
                break;
            }
        }
    } elseif (isset($data['geometry']['coordinates'])) {
        $coords = $data['geometry']['coordinates'];
    } elseif (isset($data['coordinates'])) {
        $coords = $data['coordinates'];
    }
    // Flatten if nested
    if ($coords && is_array($coords[0]) && is_array($coords[0][0])) {
        $coords = $coords[0];
    }
    $path = [];
    $last = null;
    foreach ($coords as $pt) {
        if (!is_array($pt) || count($pt) < 2) continue;
        // GeoJSON is [lng, lat]
        $lng = (float) $pt[0];
        $lat = (float) $pt[1];
        $path[] = [$lat, $lng];
        if ($last) {
            $distance += omtb_haversine($last[0], $last[1], $lat, $lng);
        }
        $last = [$lat, $lng];
    }
    $distance = round($distance, 2);
    $bbox = null;
    if ($path) {
        $lats = array_column($path, 0);
        $lngs = array_column($path, 1);
        $bbox = [
            'minLat' => min($lats),
            'minLng' => min($lngs),
            'maxLat' => max($lats),
            'maxLng' => max($lngs),
        ];
    }
    return [
        'distance_km'      => $distance,
        'elevation_gain_m' => $gain,
        'elevation_loss_m' => $loss,
        'duration_s'       => 0,
        'avg_speed_kmh'    => 0,
        'start_lat'        => isset($path[0][0]) ? $path[0][0] : null,
        'start_lng'        => isset($path[0][1]) ? $path[0][1] : null,
        'end_lat'          => $last[0] ?? null,
        'end_lng'          => $last[1] ?? null,
        'path'             => $path,
        'profile'          => [],
        'points_count'     => count($path),
        'bbox'             => $bbox,
    ];
}

function omtb_parse_tcx_stats(string $content): array {
    $distance = 0;
    $gain = 0; $loss = 0;
    $duration = 0;
    $path = [];
    $lastEle = null; $lastLat = null; $lastLng = null; $lastTime = null; $firstTime = null;
    if (preg_match_all('#<Trackpoint>.*?<Time>([^<]+)</Time>.*?<Position>.*?<LatitudeDegrees>([^<]+)</LatitudeDegrees>.*?<LongitudeDegrees>([^<]+)</LongitudeDegrees>.*?(?:<AltitudeMeters>([^<]+)</AltitudeMeters>)?#is', $content, $m, PREG_SET_ORDER)) {
        foreach ($m as $pt) {
            $tm = strtotime($pt[1]);
            $lat = (float)$pt[2];
            $lng = (float)$pt[3];
            $ele = isset($pt[4]) ? (float)$pt[4] : null;
            $path[] = [$lat, $lng];
            if ($lastLat !== null && $lastLng !== null) {
                $distance += omtb_haversine($lastLat, $lastLng, $lat, $lng);
            }
            if ($ele !== null && $lastEle !== null) {
                $delta = $ele - $lastEle;
                if ($delta > 0) $gain += $delta; else $loss += abs($delta);
            }
            if ($tm && $lastTime !== null) $duration += max(0, $tm - $lastTime);
            if ($tm && $firstTime === null) $firstTime = $tm;
            $lastLat = $lat; $lastLng = $lng; $lastEle = $ele; $lastTime = $tm ?? $lastTime;
        }
    }
    if ($duration <= 0 && $firstTime && $lastTime && $lastTime > $firstTime) {
        $duration = $lastTime - $firstTime;
    }
    $distance = round($distance, 2);
    $gain = round($gain, 1);
    $loss = round($loss, 1);
    $avgSpeed = ($duration > 0) ? round(($distance / ($duration / 3600)), 3) : 0;
    if (count($path) > 200) {
        $step = max(1, floor(count($path) / 200));
        $reduced = [];
        foreach ($path as $index => $point) {
            if ($index % $step === 0) $reduced[] = $point;
        }
        $path = $reduced;
    }
    return [
        'distance_km'      => $distance,
        'elevation_gain_m' => $gain,
        'elevation_loss_m' => $loss,
        'duration_s'       => $duration,
        'avg_speed_kmh'    => $avgSpeed,
        'start_lat'        => isset($path[0][0]) ? $path[0][0] : null,
        'start_lng'        => isset($path[0][1]) ? $path[0][1] : null,
        'end_lat'          => $lastLat ?? null,
        'end_lng'          => $lastLng ?? null,
        'path'             => $path,
        'profile'          => [],
        'points_count'     => count($path),
    ];
}

function omtb_fit_convert_semicircles($val) {
    return $val * (180 / 2147483648);
}

function omtb_fit_timestamp_to_unix($val) {
    return $val + 631065600; // FIT epoch 1989-12-31
}

function omtb_fit_decode_base(int $base, string $raw, int $arch) {
    $type = $base & 0x1F;
    switch ($type) {
        case 0: // enum
        case 2: // uint8
        case 10: // uint8z
            return ord($raw[0]);
        case 1: // sint8
            $v = ord($raw[0]);
            if ($v > 127) $v -= 256;
            return $v;
        case 3: // sint16
            $v = unpack($arch ? 'n' : 'v', $raw)[1];
            if ($v >= 0x8000) $v -= 0x10000;
            return $v;
        case 4: // uint16
        case 11: // uint16z
            return unpack($arch ? 'n' : 'v', $raw)[1];
        case 5: // sint32
            $v = unpack($arch ? 'N' : 'V', $raw)[1];
            if ($v >= 0x80000000) $v -= 0x100000000;
            return $v;
        case 6: // uint32
        case 12: // uint32z
            $arr = unpack($arch ? 'N' : 'V', $raw);
            return $arr ? $arr[1] : 0;
        case 7: // string
            return rtrim($raw, "\0");
        case 8: // float32
            return unpack($arch ? 'G' : 'g', $raw)[1];
        case 9: // float64
            return unpack($arch ? 'E' : 'e', $raw)[1];
        case 13: // byte
            return $raw;
        default:
            return null;
    }
}

function omtb_parse_fit_stats(int $attach_id, string $content): array {
    $len = strlen($content);
    if ($len < 14) return [];
    $headerSize = ord($content[0]);
    if ($headerSize < 12 || $headerSize > 30) return [];
    $dataSize = unpack('V', substr($content, 4, 4))[1];
    $pos = $headerSize;
    $defs = [];
    $records = [];
    $path = [];
    $eleProfile = [];
    $distance = 0;
    $gain = 0;
    $loss = 0;
    $duration = 0;
    $lastTime = null;
    $firstTime = null;
    $firstLat = null;
    $firstLng = null;
    $lastLat = null;
    $lastLng = null;
    $distanceField = 0;
    $prevAlt = null;
    while ($pos < $headerSize + $dataSize && $pos < $len) {
        $recHeader = ord($content[$pos++]);
        if ($recHeader & 0x80) {
            // compressed timestamp; skip for now
            continue;
        }
        $localNum = $recHeader & 0x0F;
        $isDef = ($recHeader & 0x40) > 0;
        if ($isDef) {
            if ($pos + 4 >= $len) break;
            $pos++; // reserved
            $arch = ord($content[$pos++]);
            $globalMsg = $arch ? unpack('n', substr($content, $pos, 2))[1] : unpack('v', substr($content, $pos, 2))[1];
            $pos += 2;
            $fieldCount = ord($content[$pos++]);
            $fields = [];
            for ($i = 0; $i < $fieldCount; $i++) {
                if ($pos + 2 >= $len) break 2;
                $fieldNum = ord($content[$pos++]);
                $size = ord($content[$pos++]);
                $base = ord($content[$pos++]);
                $fields[] = ['num' => $fieldNum, 'size' => $size, 'base' => $base, 'arch' => $arch];
            }
            $defs[$localNum] = ['global' => $globalMsg, 'fields' => $fields, 'arch' => $arch];
        } else {
            if (!isset($defs[$localNum])) {
                break;
            }
            $def = $defs[$localNum];
            $global = $def['global'];
            $record = [];
            foreach ($def['fields'] as $field) {
                if ($pos + $field['size'] > $len) { $pos = $len; break; }
                $raw = substr($content, $pos, $field['size']);
                $pos += $field['size'];
                $value = omtb_fit_decode_base($field['base'], $raw, $field['arch']);
                $record[$field['num']] = $value;
            }
            if ($global === 20) {
                $records[] = $record;
            }
        }
    }

    foreach ($records as $record) {
        if (isset($record[253])) {
            $ts = omtb_fit_timestamp_to_unix((int) $record[253]);
            if ($firstTime === null) $firstTime = $ts;
            if ($lastTime !== null) $duration += max(0, $ts - $lastTime);
            $lastTime = $ts;
        }
        $lat = null;
        $lng = null;
        if (isset($record[0]) && isset($record[1])) {
            $latVal = (int)$record[0];
            $lngVal = (int)$record[1];
            if ($latVal !== 0x7fffffff && $lngVal !== 0x7fffffff) {
                $lat = omtb_fit_convert_semicircles($latVal);
                $lng = omtb_fit_convert_semicircles($lngVal);
                if ($firstLat === null) {
                    $firstLat = $lat;
                    $firstLng = $lng;
                }
                $path[] = [$lat, $lng];
                if ($lastLat !== null && $lastLng !== null) {
                    $distance += omtb_haversine($lastLat, $lastLng, $lat, $lng);
                }
                $lastLat = $lat;
                $lastLng = $lng;
            }
        }
        if (isset($record[5]) && is_numeric($record[5])) {
            $distanceField = max($distanceField, $record[5] / 100000); // convert to km
        }
        if (isset($record[2])) {
            $alt = ($record[2] / 5) - 500;
            if ($prevAlt !== null) {
                $delta = $alt - $prevAlt;
                if ($delta > 0) $gain += $delta;
                else $loss += abs($delta);
            }
            $prevAlt = $alt;
            $eleProfile[] = $alt;
        }
    }
    if ($distanceField > 0) {
        $distance = $distanceField;
    }
    if ($duration <= 0 && $firstTime !== null && $lastTime !== null) {
        $duration = max(0, $lastTime - $firstTime);
    }
    $distance = round($distance, 2);
    $gain = round($gain, 1);
    $loss = round($loss, 1);
    $avgSpeed = ($duration > 0) ? round(($distance / ($duration / 3600)), 3) : 0;
    return [
        'distance_km'      => $distance,
        'elevation_gain_m' => $gain,
        'elevation_loss_m' => $loss,
        'duration_s'       => $duration,
        'avg_speed_kmh'    => $avgSpeed,
        'start_lat'        => $firstLat,
        'start_lng'        => $firstLng,
        'end_lat'          => $lastLat,
        'end_lng'          => $lastLng,
        'path'             => $path,
        'profile'          => $eleProfile,
        'points_count'     => count($path),
    ];
}

function omtb_parse_route_by_ext(int $attach_id, string $ext, string $content): array {
    switch ($ext) {
        case 'gpx':
            return omtb_parse_gpx_stats($attach_id, $content);
        case 'geojson':
        case 'json':
            return omtb_parse_geojson_stats($content);
        case 'tcx':
            return omtb_parse_tcx_stats($content);
        case 'fit':
            return omtb_parse_fit_stats($attach_id, $content);
        default:
            return [];
    }
}
function omtb_upsert_route_record(int $attachment_id, string $hash, array $metrics): void {
    global $wpdb;
    $table = omtb_routes_table_name();
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE attachment_id = %d", $attachment_id));
    $existing_tags = [];
    if ($existing && $existing->route_tags) {
        $decoded = json_decode($existing->route_tags, true);
        if (is_array($decoded)) {
            $existing_tags = $decoded;
        }
    }
    $bbox = null;
    if (!empty($metrics['path'])) {
        $lats = array_column($metrics['path'], 0);
        $lngs = array_column($metrics['path'], 1);
        if ($lats && $lngs) {
            $bbox = [
                'minLat' => min($lats),
                'minLng' => min($lngs),
                'maxLat' => max($lats),
                'maxLng' => max($lngs),
            ];
        }
    }
    $preview = null;
    if (!empty($metrics['path'])) {
        $preview = wp_json_encode(array_slice($metrics['path'], 0, 200));
    }
    $geo = [];
    if (!empty($metrics['start_lat']) && !empty($metrics['start_lng'])) {
        $geo = omtb_reverse_geocode_lookup($metrics['start_lat'], $metrics['start_lng']);
    }
    $trailTags = [];
    if (!empty($metrics['path'])) {
        $trailTags = omtb_detect_route_trails($metrics['path']);
        if (!$trailTags) {
            $trailTags = omtb_detect_trail_segments($metrics['path']);
        }
    }
    $routeTags = omtb_generate_route_tags($metrics);
    $routeTags = array_values(array_unique(array_merge($existing_tags, $routeTags)));
    $difficulty = omtb_estimate_difficulty([
        'distance_km' => $metrics['distance_km'] ?? 0,
        'elevation_gain_m' => $metrics['elevation_gain_m'] ?? 0,
        'trail_tags' => $trailTags,
    ]);
    $confidence = omtb_calculate_trail_confidence([
        'distance_km' => $metrics['distance_km'] ?? 0,
        'points_count' => $metrics['points_count'] ?? 0,
    ], $trailTags);
    $quality = omtb_compute_quality_score([
        'distance_km' => $metrics['distance_km'] ?? 0,
        'elevation_gain_m' => $metrics['elevation_gain_m'] ?? 0,
        'trail_tags' => $trailTags,
        'trail_confidence' => $confidence,
    ]);
    $surface_type = omtb_estimate_surface_type([
        'distance_km' => $metrics['distance_km'] ?? 0,
        'elevation_gain_m' => $metrics['elevation_gain_m'] ?? 0,
        'avg_speed_kmh' => $metrics['avg_speed_kmh'] ?? 0,
    ], $routeTags, $trailTags);
    $suggested_categories = omtb_suggest_route_categories([
        'distance_km'      => $metrics['distance_km'] ?? 0,
        'elevation_gain_m' => $metrics['elevation_gain_m'] ?? 0,
        'avg_speed_kmh'    => $metrics['avg_speed_kmh'] ?? 0,
        'duration_s'       => $metrics['duration_s'] ?? 0,
        'surface_type'     => $surface_type,
        'difficulty'       => $difficulty,
        'route_tags'       => $routeTags,
        'trail_tags'       => $trailTags,
    ]);
    $weather = omtb_generate_weather_snapshot([
        'distance_km' => $metrics['distance_km'] ?? 0,
        'elevation_gain_m' => $metrics['elevation_gain_m'] ?? 0,
    ], $geo);
    $status = $existing->status ?? 'active';
    $is_watch_sync = omtb_is_watch_sync($metrics);
    if ($is_watch_sync) {
        $status = 'watch_sync';
        if (!in_array('Watch Sync', $routeTags, true)) {
            $routeTags[] = 'Watch Sync';
        }
    } elseif ($status === 'watch_sync') {
        $status = 'active';
        $routeTags = array_values(array_filter($routeTags, function ($tag) {
            return strtolower($tag) !== 'watch sync';
        }));
    }
    $routeTags = $routeTags ? array_values(array_unique($routeTags)) : [];
    $route_name = sanitize_text_field(get_post_meta($attachment_id, '_omtb_gpx_name', true) ?: get_the_title($attachment_id));
    $auto_rename_note = '';
    $auto_rename_new_name = '';
    $linked_post_id = $existing->post_id ?? (int) get_post_meta($attachment_id, '_omtb_gpx_post', true);
    $linked_post = $linked_post_id ? get_post($linked_post_id) : null;
    $rename_context = [
        'post_title'   => $linked_post ? get_the_title($linked_post) : '',
        'region_local' => $geo['local'] ?? ($existing->region_local ?? ''),
        'region_city'  => $geo['city'] ?? ($existing->region_city ?? ''),
        'region_state' => $geo['state'] ?? ($existing->region_state ?? ''),
        'distance_km'  => $metrics['distance_km'] ?? ($existing->distance_km ?? 0),
        'surface_type' => $surface_type,
    ];
    if (omtb_is_generated_route_name($route_name)) {
        $proposed_name = omtb_build_route_name($rename_context);
        if ($proposed_name && strtolower($proposed_name) !== strtolower($route_name) && strtolower($proposed_name) !== 'route') {
            $auto_rename_note = $route_name;
            $auto_rename_new_name = $proposed_name;
            $route_name = $proposed_name;
            update_post_meta($attachment_id, '_omtb_gpx_name', $route_name);
        }
    }
    $result = $wpdb->replace(
        $table,
        [
            'attachment_id'     => $attachment_id,
            'hash'              => $hash,
            'name'              => $route_name,
            'distance_km'       => isset($metrics['distance_km']) ? (float) $metrics['distance_km'] : 0,
            'elevation_gain_m'  => isset($metrics['elevation_gain_m']) ? (float) $metrics['elevation_gain_m'] : 0,
            'elevation_loss_m'  => isset($metrics['elevation_loss_m']) ? (float) $metrics['elevation_loss_m'] : 0,
            'duration_s'        => isset($metrics['duration_s']) ? (int) $metrics['duration_s'] : 0,
            'avg_speed_kmh'     => isset($metrics['avg_speed_kmh']) ? (float) $metrics['avg_speed_kmh'] : 0,
            'start_lat'         => isset($metrics['start_lat']) ? $metrics['start_lat'] : null,
            'start_lng'         => isset($metrics['start_lng']) ? $metrics['start_lng'] : null,
            'end_lat'           => isset($metrics['end_lat']) ? $metrics['end_lat'] : null,
            'end_lng'           => isset($metrics['end_lng']) ? $metrics['end_lng'] : null,
            'bbox'              => $bbox ? wp_json_encode($bbox) : null,
            'preview'           => $preview,
            'points_count'      => isset($metrics['points_count']) ? (int) $metrics['points_count'] : 0,
            'post_id'           => $linked_post_id ?: null,
            'status'            => $status,
            'region_state'      => $geo['state'] ?? null,
            'region_city'       => $geo['city'] ?? null,
            'region_local'      => $geo['local'] ?? null,
            'trail_tags'        => $trailTags ? wp_json_encode($trailTags) : null,
            'difficulty'        => $difficulty,
            'trail_confidence'  => $confidence,
            'route_tags'        => $routeTags ? wp_json_encode($routeTags) : null,
            'quality_score'     => $quality,
            'surface_type'      => $surface_type,
            'weather_summary'   => $weather['summary'],
            'weather_conditions'=> $weather['conditions'],
            'weather_temp_c'    => $weather['temp_c'],
            'weather_wind_kph'  => $weather['wind_kph'],
            'weather_updated'   => $weather['timestamp'],
        ],
        [
            '%d','%s','%s','%f','%f','%f','%d','%f','%f','%f','%f','%f','%s','%s','%d','%d','%s','%s','%s','%s','%s','%s','%s','%f','%s','%s','%s','%f','%f','%s'
        ]
    );
    if ($result === false) {
        throw new Exception('Database insert failed: ' . ($wpdb->last_error ?: 'unknown error'));
    }
    $route_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE attachment_id = %d", $attachment_id));
    if (!$route_row) {
        throw new Exception('Route row missing after insert');
    }
    if ($route_row) {
        if ($auto_rename_new_name) {
            omtb_route_history_log((int) $route_row->id, $attachment_id, $route_row->status ?? 'active', $route_row->status ?? 'active', 'Auto renamed to '.$auto_rename_new_name);
        }
        omtb_sync_route_markers(
            (int) $route_row->id,
            [
                'start_lat' => $route_row->start_lat ?? ($metrics['start_lat'] ?? null),
                'start_lng' => $route_row->start_lng ?? ($metrics['start_lng'] ?? null),
                'end_lat'   => $route_row->end_lat ?? ($metrics['end_lat'] ?? null),
                'end_lng'   => $route_row->end_lng ?? ($metrics['end_lng'] ?? null),
            ],
            $route_row->name ?: $route_name
        );
        if ($attachment_id && $suggested_categories) {
            $existing_terms = wp_get_object_terms($attachment_id, 'omtb_route_cat', ['fields' => 'names']);
            $merged_terms = array_values(array_unique(array_filter(array_merge((array) $existing_terms, $suggested_categories))));
            $new_terms = array_diff($merged_terms, (array) $existing_terms);
            if ($merged_terms) {
                wp_set_object_terms($attachment_id, $merged_terms, 'omtb_route_cat');
                if ($new_terms) {
                    $note = 'Auto categories added: ' . implode(', ', $new_terms);
                    omtb_route_history_log((int) $route_row->id, $attachment_id, $route_row->status ?? 'active', $route_row->status ?? 'active', $note);
                }
            }
        }
    }
}
function omtb_haversine(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $R = 6371; // km
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat/2) * sin($dLat/2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon/2) * sin($dLon/2);
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    return $R * $c; // km
}

function omtb_trim_route_path(array $points, float $start_pct, float $end_pct): array {
    if (!$points) return [];
    $totalSegments = count($points) - 1;
    if ($totalSegments <= 0) {
        return $points;
    }
    $startIndex = max(0, min($totalSegments, (int) floor(($start_pct / 100) * $totalSegments)));
    $endIndex = max($startIndex + 1, min(count($points), (int) ceil(($end_pct / 100) * $totalSegments) + 1));
    return array_slice($points, $startIndex, $endIndex - $startIndex);
}

function omtb_calculate_path_distance(array $path): float {
    if (count($path) < 2) return 0.0;
    $distance = 0.0;
    $prev = null;
    foreach ($path as $point) {
        if (!$prev) {
            $prev = $point;
            continue;
        }
        $distance += omtb_haversine((float) $prev[0], (float) $prev[1], (float) $point[0], (float) $point[1]);
        $prev = $point;
    }
    return round($distance, 2);
}

function omtb_sync_route_markers(int $route_id, array $coords, string $route_name = ''): void {
    if (!$route_id) return;
    $auto_markers = get_option('omtb_auto_route_markers', '1') === '1';
    if (!$auto_markers) {
        omtb_delete_route_markers($route_id);
        return;
    }
    $pairs = [
        'start' => [
            'lat' => $coords['start_lat'] ?? null,
            'lng' => $coords['start_lng'] ?? null,
        ],
        'end'   => [
            'lat' => $coords['end_lat'] ?? null,
            'lng' => $coords['end_lng'] ?? null,
        ],
    ];
    foreach ($pairs as $role => $data) {
        omtb_upsert_route_marker($route_id, $role, $data['lat'], $data['lng'], $route_name);
    }
}

function omtb_upsert_route_marker(int $route_id, string $role, $lat, $lng, string $route_name = ''): void {
    $marker = omtb_get_route_marker_post($route_id, $role);
    if (!$lat || !$lng) {
        if ($marker) wp_delete_post($marker->ID, true);
        return;
    }
    $title = trim($route_name ? $route_name . ' – ' : '') . ucfirst($role) . ' Marker';
    $postarr = [
        'post_title'  => $title,
        'post_type'   => 'omtb_marker',
        'post_status' => 'publish',
    ];
    if ($marker) {
        $postarr['ID'] = $marker->ID;
        wp_update_post($postarr);
        $marker_id = $marker->ID;
    } else {
        $marker_id = wp_insert_post($postarr);
    }
    if (!$marker_id || is_wp_error($marker_id)) return;
    update_post_meta($marker_id, '_omtb_marker_lat', $lat);
    update_post_meta($marker_id, '_omtb_marker_lng', $lng);
    update_post_meta($marker_id, '_omtb_marker_type', $role);
    update_post_meta($marker_id, '_omtb_marker_route', $route_id);
    update_post_meta($marker_id, '_omtb_marker_role', $role);
}

function omtb_delete_route_markers(int $route_id): void {
    if (!$route_id) return;
    $markers = get_posts([
        'post_type' => 'omtb_marker',
        'post_status' => 'any',
        'posts_per_page' => 100,
        'meta_query' => [
            [
                'key' => '_omtb_marker_route',
                'value' => $route_id,
            ],
        ],
    ]);
    foreach ($markers as $marker) {
        wp_delete_post($marker->ID, true);
    }
}

function omtb_get_route_pois(int $route_id): array {
    if (!$route_id) return [];
    $markers = get_posts([
        'post_type' => 'omtb_marker',
        'post_status' => 'any',
        'posts_per_page' => 200,
        'meta_query' => [
            ['key' => '_omtb_marker_route', 'value' => $route_id],
            ['key' => '_omtb_marker_role', 'value' => 'poi']
        ],
    ]);
    $out = [];
    foreach ($markers as $m) {
        $lat = get_post_meta($m->ID, '_omtb_marker_lat', true);
        $lng = get_post_meta($m->ID, '_omtb_marker_lng', true);
        $out[] = [
            'id' => $m->ID,
            'title' => get_the_title($m),
            'lat' => $lat,
            'lng' => $lng,
            'icon' => get_post_meta($m->ID, '_omtb_marker_icon', true),
        ];
    }
    return $out;
}

function omtb_get_route_markers_payload(int $route_id): array {
    if (!$route_id) return [];
    $markers = get_posts([
        'post_type' => 'omtb_marker',
        'post_status' => 'any',
        'posts_per_page' => 200,
        'meta_query' => [
            ['key' => '_omtb_marker_route', 'value' => $route_id],
        ],
    ]);
    $out = [];
    foreach ($markers as $m) {
        $lat = get_post_meta($m->ID, '_omtb_marker_lat', true);
        $lng = get_post_meta($m->ID, '_omtb_marker_lng', true);
        $linked_post = intval(get_post_meta($m->ID, '_omtb_marker_post', true));
        $gallery_ids = $linked_post ? omtb_get_post_gallery_ids($linked_post) : [];
        $featured = $linked_post ? get_post_thumbnail_id($linked_post) : 0;
        $out[] = [
            'id' => $m->ID,
            'title' => get_the_title($m),
            'lat' => $lat,
            'lng' => $lng,
            'icon' => get_post_meta($m->ID, '_omtb_marker_icon', true),
            'role' => get_post_meta($m->ID, '_omtb_marker_role', true) ?: '',
            'type' => get_post_meta($m->ID, '_omtb_marker_type', true) ?: '',
            'category' => get_post_meta($m->ID, '_omtb_marker_category', true) ?: '',
            'post' => $linked_post,
            'gallery' => $gallery_ids,
            'featured' => $featured,
        ];
    }
    return $out;
}

function omtb_get_route_marker_post(int $route_id, string $role) {
    $query = get_posts([
        'post_type'      => 'omtb_marker',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'meta_query'     => [
            [
                'key'   => '_omtb_marker_route',
                'value' => $route_id,
            ],
            [
                'key'   => '_omtb_marker_role',
                'value' => $role,
            ],
        ],
    ]);
    return $query ? $query[0] : null;
}

function omtb_cast_latlng($val): ?array {
    if (empty($val)) return null;
    if (is_array($val) && isset($val['lat']) && isset($val['lng'])) {
        return ['lat' => (float) $val['lat'], 'lng' => (float) $val['lng']];
    }
    if (is_string($val) && strpos($val, ',') !== false) {
        [$lat, $lng] = array_map('trim', explode(',', $val));
        if (is_numeric($lat) && is_numeric($lng)) {
            return ['lat' => (float) $lat, 'lng' => (float) $lng];
        }
    }
    return null;
}

function omtb_get_transcripts_for_route(int $route_id, int $limit = 5): array {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $links = $wpdb->get_results($wpdb->prepare(
        "SELECT id, meta, created_at FROM {$table} WHERE type = %s AND reference_id = %s ORDER BY created_at DESC",
        'transcript_link',
        (string) $route_id
    ));
    if (!$links) return [];
    $transcript_ids = [];
    $link_meta = [];
    foreach ($links as $link) {
        $meta = json_decode($link->meta ?? '', true) ?: [];
        if (empty($meta['transcript_id'])) {
            continue;
        }
        $tid = (int) $meta['transcript_id'];
        $transcript_ids[] = $tid;
        $link_meta[$tid] = [
            'link_id' => $link->id,
            'linked_at' => $link->created_at,
        ];
        if (count($transcript_ids) >= $limit) {
            break;
        }
    }
    $transcript_ids = array_unique($transcript_ids);
    if (!$transcript_ids) return [];
    $id_list = implode(',', array_map('intval', $transcript_ids));
    $rows = $wpdb->get_results("SELECT id, meta, created_at FROM {$table} WHERE type = 'chat_turn' AND id IN ({$id_list}) ORDER BY created_at DESC");
    $result = [];
    foreach ($rows as $row) {
        $meta = json_decode($row->meta ?? '', true) ?: [];
        $result[] = [
            'id'        => (int) $row->id,
            'linked_at' => $link_meta[$row->id]['linked_at'] ?? $row->created_at,
            'link_id'   => $link_meta[$row->id]['link_id'] ?? null,
            'timestamp' => $meta['timestamp'] ?? $row->created_at,
            'user'      => $meta['user'] ?? '',
            'snippet'   => wp_trim_words($meta['user_message'] ?? '', 20),
        ];
    }
    return $result;
}

function omtb_get_routes_for_transcript(int $transcript_id): array {
    global $wpdb;
    $table = $wpdb->prefix . 'omtb_data';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, reference_id, meta FROM {$table} WHERE type = %s AND meta LIKE %s",
        'transcript_link',
        '%' . $wpdb->esc_like('"transcript_id":' . (int) $transcript_id) . '%'
    ));
    if (!$rows) return [];
    $routes = [];
    foreach ($rows as $row) {
        $meta = json_decode($row->meta ?? '', true) ?: [];
        $route_id = !empty($meta['route_id']) ? (int) $meta['route_id'] : (int) $row->reference_id;
        if (!$route_id) continue;
        $routes[$route_id] = [
            'route_id' => $route_id,
            'link_id'  => (int) $row->id,
        ];
    }
    if (!$routes) return [];
    $route_table = omtb_routes_table_name();
    $id_list = implode(',', array_map('intval', array_keys($routes)));
    $route_rows = $wpdb->get_results("SELECT id, name FROM {$route_table} WHERE id IN ({$id_list})");
    foreach ($route_rows as $route_row) {
        $routes[$route_row->id]['name'] = $route_row->name ?: ('Route #' . $route_row->id);
    }
    return array_values($routes);
}

/**
 * Normalize token/usage info across providers.
 */
function omtb_extract_usage(string $provider, array $body): ?array {
    if (empty($body)) return null;
    // OpenAI / xAI (similar)
    if (isset($body['usage'])) {
        $u = $body['usage'];
        return [
            'prompt'     => isset($u['prompt_tokens']) ? intval($u['prompt_tokens']) : null,
            'completion' => isset($u['completion_tokens']) ? intval($u['completion_tokens']) : null,
            'total'      => isset($u['total_tokens']) ? intval($u['total_tokens']) : null,
            'raw'        => $u,
        ];
    }
    // Gemini usageMetadata
    if (isset($body['usageMetadata'])) {
        $u = $body['usageMetadata'];
        return [
            'prompt'     => isset($u['promptTokenCount']) ? intval($u['promptTokenCount']) : null,
            'completion' => isset($u['candidatesTokenCount']) ? intval($u['candidatesTokenCount']) : null,
            'total'      => isset($u['totalTokenCount']) ? intval($u['totalTokenCount']) : null,
            'raw'        => $u,
        ];
    }
    return null;
}

/**
 * Decide if we should turn this chat message into a draft post.
 * If auto-create is enabled (default), always draft; otherwise fall back to intent keywords.
 */
function omtb_should_create_post_from_message(string $message): bool {
    $auto = get_option('omtb_auto_create_drafts', '0');
    if ($auto === '1') {
        return true;
    }

    $message = strtolower($message);
    $keywords = [
        'draft a post',
        'make a post',
        'write a post',
        'create a post',
        'publish a post',
        'blog post',
        'draft post',
    ];

    foreach ($keywords as $needle) {
        if (strpos($message, $needle) !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Create a WordPress draft from AI content and return a user-facing note.
 */
function omtb_build_post_payload(string $user_message, string $ai_reply): array {
    $title      = omtb_extract_title_from_ai($ai_reply, $user_message);
    $excerpt    = omtb_generate_excerpt($ai_reply, 60);
    $categories = omtb_resolve_default_categories();
    $post_type  = sanitize_key(get_option('omtb_post_type', 'post') ?: 'post');
    $intent     = omtb_should_edit_existing($user_message) ? 'update' : 'create';

    // Try to resolve a target immediately for updates (best effort)
    $target_id = null;
    if ($intent === 'update') {
        $target = omtb_find_target_post($user_message, $title);
        if ($target) {
            $target_id = $target->ID;
            // If updating, prefer existing post type
            $post_type = $target->post_type;
        }
    }

    return [
        'intent'          => $intent,
        'title'           => $title,
        'content'         => $ai_reply,
        'excerpt'         => $excerpt,
        'categories'      => $categories,
        'categories_list' => omtb_categories_label($categories),
        'post_type'       => $post_type,
        'target_id'       => $target_id,
        'search_message'  => $user_message,
    ];
}

function omtb_execute_post_action(array $payload): string {
    $title      = $payload['title'];
    $excerpt    = $payload['excerpt'];
    $content    = wp_kses_post($payload['content']);
    $categories = $payload['categories'];
    $post_type  = $payload['post_type'] ?: 'post';

    // If update requested, try to resolve target (again, in case transient expired)
    $target_post = null;
    if ($payload['intent'] === 'update') {
        if (!empty($payload['target_id'])) {
            $target_post = get_post((int) $payload['target_id']);
        }
        if (!$target_post) {
            $target_post = omtb_find_target_post($payload['search_message'], $title);
        }

        if ($target_post) {
            $post_id = wp_update_post([
                'ID'           => $target_post->ID,
                'post_title'   => $title ?: $target_post->post_title,
                'post_content' => $content,
                'post_excerpt' => $excerpt ?: $target_post->post_excerpt,
                'post_status'  => $target_post->post_status ?: 'draft',
            ], true);

            if (is_wp_error($post_id)) {
                return '⚠️ Failed to update post: ' . $post_id->get_error_message();
            }

            if (!empty($categories) && $target_post->post_type === 'post') {
                wp_set_post_categories($post_id, $categories, false);
            }

            omtb_log(['post_updated_via_chat' => $post_id, 'title' => $title]);
            return sprintf("✅ Updated post ID %d (%s). Excerpt set. Categories: %s.", $post_id, $title, omtb_categories_label($categories));
        }
    }

    // Otherwise create a new draft
    $post_id = wp_insert_post([
        'post_title'    => $title,
        'post_content'  => $content,
        'post_excerpt'  => $excerpt,
        'post_status'   => 'draft',
        'post_type'     => $post_type,
        'post_category' => $post_type === 'post' ? $categories : [],
    ]);

    if (is_wp_error($post_id)) {
        return '⚠️ Failed to create draft: ' . $post_id->get_error_message();
    }

    if (!empty($categories) && $post_type === 'post') {
        wp_set_post_categories($post_id, $categories, false);
    }

    omtb_log(['post_created_via_chat' => $post_id, 'title' => $title, 'post_type' => $post_type]);
    return sprintf("✅ Draft created: %s (ID: %d, type: %s). Excerpt set. Categories: %s.", $title, $post_id, $post_type, omtb_categories_label($categories));
}

/**
 * Try to pull a reasonable title from AI output or fall back to the user prompt.
 */
function omtb_extract_title_from_ai(string $ai_reply, string $fallback): string {
    $title = '';

    // Markdown heading e.g., "# Title" or "## Title"
    if (preg_match('/^#+\s*(.+)$/m', $ai_reply, $m)) {
        $title = $m[1];
    }
    // Bold headline e.g., "**Title**"
    elseif (preg_match('/\*\*(.+?)\*\*/', $ai_reply, $m)) {
        $title = $m[1];
    }

    if (empty($title)) {
        $title = $fallback ?: 'AI Draft';
    }

    $title = wp_strip_all_tags($title);
    $title = trim($title);

    // Keep titles reasonable length
    if (strlen($title) > 140) {
        $title = mb_substr($title, 0, 140);
    }

    return $title ?: 'AI Draft';
}

/**
 * Generate a short excerpt from AI content.
 */
function omtb_generate_excerpt(string $content, int $word_limit = 60): string {
    $text = wp_strip_all_tags($content);
    $text = trim(preg_replace('/\s+/', ' ', $text));
    return wp_trim_words($text, $word_limit);
}

/**
 * Human-readable categories list.
 */
function omtb_categories_label(array $ids): string {
    if (empty($ids)) return '';
    $names = [];
    foreach ($ids as $id) {
        $term = get_category($id);
        if ($term && !is_wp_error($term)) {
            $names[] = $term->name;
        }
    }
    return $names ? implode(', ', $names) : '';
}

/**
 * Resolve default categories from settings (IDs or slugs).
 */
function omtb_resolve_default_categories(): array {
    $raw = get_option('omtb_default_categories', '');
    if (!$raw) return [];

    $parts = preg_split('/[,\\n]+/', $raw);
    $ids = [];

    foreach ($parts as $part) {
        $part = trim($part);
        if ($part === '') continue;

        // Numeric ID
        if (ctype_digit($part)) {
            $term_id = (int) $part;
            if (get_category($term_id)) {
                $ids[] = $term_id;
            }
            continue;
        }

        // Slug
        $term = get_category_by_slug($part);
        if (!$term) {
            // Try name lookup
            $term = get_term_by('name', $part, 'category');
        }
        if ($term && !is_wp_error($term)) {
            $ids[] = (int) $term->term_id;
        }
    }

    return array_values(array_unique(array_filter($ids)));
}

/**
 * Should we treat the request as an edit to an existing post?
 */
function omtb_should_edit_existing(string $message): bool {
    $message = strtolower($message);
    return (strpos($message, 'edit ') !== false || strpos($message, 'update ') !== false || strpos($message, 'add to ') !== false)
        && strpos($message, 'post') !== false;
}

/**
 * Does this user message look like a confirmation?
 */
function omtb_is_confirmation(string $message): bool {
    $message = strtolower($message);
    $keywords = ['yes', 'looks good', 'do it', 'go ahead', 'ship it', 'apply', 'confirm'];
    foreach ($keywords as $needle) {
        if (strpos($message, $needle) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Try to find a target post based on user message or derived title.
 * Prefers recent posts matching the message/title.
 */
function omtb_find_target_post(string $message, string $fallback_title) {
    $search_terms = [];

    // Capture quoted text or the words after "edit" up to "post"
    if (preg_match('/edit\\s+(.*?)\\s+post/i', $message, $m)) {
        $search_terms[] = trim($m[1]);
    }
    if (preg_match('/["“](.+?)["”]/', $message, $m)) {
        $search_terms[] = trim($m[1]);
    }

    if (empty($search_terms) && $fallback_title) {
        $search_terms[] = $fallback_title;
    }

    foreach ($search_terms as $term) {
        $query = new WP_Query([
            's'              => $term,
            'posts_per_page' => 1,
            'post_status'    => ['publish', 'draft', 'pending', 'future'],
            'post_type'      => 'post',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);
        if ($query->have_posts()) {
            return $query->posts[0];
        }
    }

    return null;
}

/**
 * Pending action helpers (stored briefly so user can confirm).
 */
function omtb_store_pending_action(array $payload) {
    $id = wp_generate_uuid4();
    set_transient('omtb_pending_action', ['id' => $id, 'payload' => $payload], 10 * MINUTE_IN_SECONDS);
    return $id;
}

function omtb_get_pending_action(): ?array {
    $payload = get_transient('omtb_pending_action');
    return is_array($payload) ? $payload : null;
}

function omtb_clear_pending_action(): void {
    delete_transient('omtb_pending_action');
}

function omtb_has_pending_action(): bool {
    return (bool) omtb_get_pending_action();
}

/**
 * 6️⃣ Breakdance helper CSS injector (per-page)
 * Stores CSS in _omtb_breakdance_css so the assistant can patch page layout
 * without touching Breakdance core data. Only outputs on the front end.
 */
add_action('wp_head', function () {
    if (is_admin()) {
        return;
    }
    $post_id = get_queried_object_id();
    if (!$post_id) {
        return;
    }
    $css = get_post_meta($post_id, '_omtb_breakdance_css', true);
    if (!$css) {
        return;
    }
    echo "<style id=\"omtb-breakdance-helper-css\">\n" . $css . "\n</style>";
}, 210);

/**
 * 7️⃣ Settings Page (API key + Project Token)
 */
add_action('admin_init', function () {
    // Register settings
    register_setting('omtb_settings', 'openmtb_api_key');
    register_setting('omtb_settings', 'openmtb_project_token');

    add_settings_section('omtb_main', 'OpenMTB Settings', null, 'omtb_settings');

    // OpenAI API key
    add_settings_field('openmtb_api_key', 'OpenAI API Key', function () {
        $key = esc_attr(get_option('openmtb_api_key'));
        echo "<input type='password' name='openmtb_api_key' value='{$key}' style='width:400px;' />";
        echo '<p class="description">Used by the OpenMTB Assistant chat inside WordPress.</p>';
    }, 'omtb_settings', 'omtb_main');

    // Project token (bridge auth)
    add_settings_field('openmtb_project_token', 'Project Token (Bridge)', function () {
        $token = esc_attr(get_option('openmtb_project_token'));
        echo "<input type='text' name='openmtb_project_token' value='{$token}' style='width:400px;' />";
        echo '<p class="description">Shared secret used by your OpenAI Project to call the OpenMTB REST API (file updates & commands).</p>';
    }, 'omtb_settings', 'omtb_main');
});

/**
 * Map meta box: enable/coords/icon/gps
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'omtb_map_meta',
        'Map Settings',
        function ($post) {
            $enabled = get_post_meta($post->ID, '_omtb_map_enabled', true) === '1';
            $lat = get_post_meta($post->ID, '_omtb_map_lat', true);
            $lng = get_post_meta($post->ID, '_omtb_map_lng', true);
            $icon = get_post_meta($post->ID, '_omtb_map_icon', true);
            ?>
            <p><label><input type="checkbox" name="omtb_map_enabled" value="1" <?php checked($enabled); ?> /> Map enabled</label></p>
            <p><label>Latitude <input type="text" name="omtb_map_lat" value="<?php echo esc_attr($lat); ?>" style="width:160px;" /></label></p>
            <p><label>Longitude <input type="text" name="omtb_map_lng" value="<?php echo esc_attr($lng); ?>" style="width:160px;" /></label></p>
            <p><label>Custom icon URL <input type="text" name="omtb_map_icon" value="<?php echo esc_attr($icon); ?>" style="width:100%;" placeholder="https://...png" /></label></p>
            <?php
        },
        ['post','page'],
        'side',
        'default'
    );

    add_meta_box(
        'omtb_linked_markers',
        'Linked Markers (optional)',
        function ($post) {
            $linked = get_post_meta($post->ID, '_omtb_linked_markers', true);
            $linked = is_array($linked) ? $linked : [];
            $markers = get_posts(['post_type'=>'omtb_marker','post_status'=>'publish','numberposts'=>200]);
            echo '<p>Select existing markers to associate with this post (useful for multi-point posts without re-entering data).</p>';
            echo '<select name="omtb_linked_markers[]" multiple style="width:100%;min-height:120px;">';
            foreach ($markers as $m) {
                echo '<option value="'.intval($m->ID).'" '.selected(in_array($m->ID, $linked), true, false).'>'.esc_html(get_the_title($m)).'</option>';
            }
            echo '</select>';
        },
        ['post','page'],
        'side',
        'default'
    );
});

add_action('save_post', function ($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['omtb_map_enabled']) || isset($_POST['omtb_map_lat']) || isset($_POST['omtb_map_lng'])) {
        update_post_meta($post_id, '_omtb_map_enabled', isset($_POST['omtb_map_enabled']) ? '1' : '0');
        if (isset($_POST['omtb_map_lat'])) update_post_meta($post_id, '_omtb_map_lat', sanitize_text_field($_POST['omtb_map_lat']));
        if (isset($_POST['omtb_map_lng'])) update_post_meta($post_id, '_omtb_map_lng', sanitize_text_field($_POST['omtb_map_lng']));
        if (isset($_POST['omtb_map_icon'])) update_post_meta($post_id, '_omtb_map_icon', esc_url_raw($_POST['omtb_map_icon']));
    }

    // Auto-sync: if map enabled, make/update a photo marker linked to this post
    $enabled = get_post_meta($post_id, '_omtb_map_enabled', true) === '1';
    $lat = get_post_meta($post_id, '_omtb_map_lat', true);
    $lng = get_post_meta($post_id, '_omtb_map_lng', true);
    if ($enabled && $lat !== '' && $lng !== '') {
        $existing = get_posts([
            'post_type' => 'omtb_marker',
            'post_status' => 'publish',
            'meta_query' => [
                ['key' => '_omtb_marker_post','value' => $post_id],
                ['key' => '_omtb_marker_auto','value' => '1'],
            ],
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);
        $marker_id = $existing ? $existing[0] : 0;
        $gallery = get_post_meta($post_id, '_omtb_treweler_gallery', true);
        $gallery = is_array($gallery) ? array_values(array_filter($gallery)) : [];
        $content = wp_kses_post(get_post_field('post_excerpt', $post_id) ?: get_post_field('post_content', $post_id));
        if (!$marker_id) {
            $marker_id = wp_insert_post([
                'post_type' => 'omtb_marker',
                'post_status' => 'publish',
                'post_title' => get_the_title($post_id),
                'post_content' => $content,
            ]);
            if (!is_wp_error($marker_id)) {
                update_post_meta($marker_id, '_omtb_marker_auto', '1');
            }
        } else {
            wp_update_post([
                'ID' => $marker_id,
                'post_title' => get_the_title($post_id),
                'post_content' => $content,
            ]);
        }
        if ($marker_id && !is_wp_error($marker_id)) {
            update_post_meta($marker_id, '_omtb_marker_type', 'photo');
            update_post_meta($marker_id, '_omtb_marker_lat', $lat);
            update_post_meta($marker_id, '_omtb_marker_lng', $lng);
            update_post_meta($marker_id, '_omtb_marker_icon', get_post_meta($post_id, '_omtb_map_icon', true));
            update_post_meta($marker_id, '_omtb_marker_post', $post_id);
            update_post_meta($marker_id, '_omtb_marker_gallery', $gallery);

            // Sync categories from post to marker for filtering
            $cats = wp_get_post_categories($post_id);
            if ($cats) {
                wp_set_post_terms($marker_id, $cats, 'category', false);
            }
            // Use same featured image if present
            $thumb = get_post_thumbnail_id($post_id);
            if ($thumb) {
                set_post_thumbnail($marker_id, $thumb);
            }
        }
    }

    if (isset($_POST['omtb_linked_markers'])) {
        $linked = array_filter(array_map('intval', (array) $_POST['omtb_linked_markers']));
        update_post_meta($post_id, '_omtb_linked_markers', $linked);
    }
}, 12, 1);
