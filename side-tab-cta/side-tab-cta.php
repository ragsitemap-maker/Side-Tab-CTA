<?php
/**
 * Plugin Name: Side Tab CTA
 * Description: Design a floating action rail with language-aware WordPress destinations.
 * Version: 0.1.61
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: side-tab-cta
 */
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.61';
const OPTION = 'side_tab_cta_settings';
define( __NAMESPACE__ . '\\ASSETS', plugin_dir_url( __FILE__ ) . 'assets/' );

require_once __DIR__ . '/includes/design-stylesheet.php';
require_once __DIR__ . '/includes/typography.php';
require_once __DIR__ . '/includes/example-copy.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/links.php';
require_once __DIR__ . '/includes/render.php';

add_action( 'wp_enqueue_scripts', function () {
    $settings = settings();
    if ( ! $settings['enabled'] || ! $settings['buttons'] || excluded_page( $settings ) ) {
        return;
    }
    $previous = array();
    foreach ( google_font_urls( $settings, current_lang() ) as $url ) {
        wp_enqueue_style( 'side-tab-cta-font-' . md5( $url ), $url, array(), null );
    }
    foreach ( css_files( $settings['preset'] ) as $name ) {
        $handle = 'side-tab-cta-' . basename( $name, '.css' );
        wp_enqueue_style( $handle, ASSETS . $name, $previous, VERSION );
        $previous = array( $handle );
    }
    wp_add_inline_style( 'side-tab-cta-overrides', rail_design_css( $settings['preset'], $settings['custom_css'] ) );
    if ( 'direct' !== $settings['entry']['mode'] || $settings['visibility']['excluded_selectors'] || $settings['visibility']['hide_on_scroll_up'] ) {
        // Install the observer before the footer rail is parsed. Without JS the links stay visible.
        $policy = $settings['entry'];
        $policy['site'] = get_current_blog_id() . '-' . md5( (string) get_option( 'home' ) );
        $policy['excluded_selectors'] = $settings['visibility']['excluded_selectors'];
        $policy['hide_on_scroll_up'] = $settings['visibility']['hide_on_scroll_up'];
        wp_enqueue_script( 'side-tab-cta-entry', ASSETS . 'entry.js', array(), VERSION, false );
        wp_add_inline_script( 'side-tab-cta-entry', 'window.stctaEntryPolicy = ' . wp_json_encode( $policy, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }
    wp_enqueue_script( 'side-tab-cta-layout', ASSETS . 'layout.js', array(), VERSION, true );
    if ( array_column( $settings['buttons'], 'tracking_name' ) ) {
        wp_enqueue_script( 'side-tab-cta-tracking', ASSETS . 'tracking.js', array(), VERSION, true );
    }
    if ( has_animation( $settings ) ) {
        wp_enqueue_script_module( 'side-tab-cta-motion', ASSETS . 'motion.js', array(), VERSION );
    }
} );
add_action( 'wp_footer', function () {
    $settings = settings();
    if ( $settings['enabled'] ) {
        echo rail( $settings, current_lang() ); // Escaped by the shared renderer.
    }
} );
if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
    add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\\settings_action_links' );
}

