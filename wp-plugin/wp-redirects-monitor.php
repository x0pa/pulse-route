<?php
/**
 * Plugin Name:       WP Redirects & 404 Monitor
 * Plugin URI:        https://example.com/wp-redirects-monitor
 * Description:       Manage 301/302/307/410 URL redirects, monitor 404 hits, test rule matching, and visualize traffic with a Blood + Pora.UI admin dashboard.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            WP Redirects Team
 * License:           GPL-2.0-or-later
 * Text Domain:       wp-redirects-monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WPR_VERSION', '1.0.0' );
define( 'WPR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once WPR_PLUGIN_DIR . 'includes/class-wpr-db.php';
require_once WPR_PLUGIN_DIR . 'includes/class-wpr-rest.php';

/**
 * Plugin activation hook: create custom database tables and default options.
 */
function wpr_activate(): void {
    WPR_DB::create_tables();
    add_option( 'wpr_settings', WPR_DB::default_settings() );
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'wpr_activate' );

/**
 * Plugin deactivation hook.
 */
function wpr_deactivate(): void {
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'wpr_deactivate' );

/**
 * Initialize WordPress hooks.
 */
function wpr_init_hooks(): void {
    add_action( 'admin_menu', 'wpr_register_admin_menu' );
    add_action( 'admin_enqueue_scripts', 'wpr_enqueue_admin_assets' );
    add_action( 'rest_api_init', array( 'WPR_REST', 'register_routes' ) );
    add_action( 'template_redirect', 'wpr_handle_redirects_and_404', 1 );
    add_action( 'wp_trash_post', 'wpr_on_post_removed', 10, 1 );
    add_action( 'before_delete_post', 'wpr_on_post_removed', 10, 1 );
    add_action( 'pre_delete_term', 'wpr_on_term_deleted', 10, 2 );
    add_action( 'post_updated', 'wpr_on_post_updated', 10, 3 );
}
add_action( 'plugins_loaded', 'wpr_init_hooks' );

/**
 * Register the admin dashboard menu entry.
 */
function wpr_register_admin_menu(): void {
    add_management_page(
        __( 'Redirects & 404 Monitor', 'wp-redirects-monitor' ),
        __( 'Redirects & 404', 'wp-redirects-monitor' ),
        'manage_options',
        'wp-redirects-monitor',
        'wpr_render_admin_page'
    );
}

/**
 * Enqueue browser integration JS and minimal container CSS on our admin screen only.
 */
function wpr_enqueue_admin_assets( string $hook_suffix ): void {
    if ( $hook_suffix !== 'tools_page_wp-redirects-monitor' ) {
        return;
    }

    wp_enqueue_style(
        'wpr-admin',
        WPR_PLUGIN_URL . 'assets/wp-redirects-admin.css',
        array(),
        WPR_VERSION
    );

    wp_enqueue_script(
        'wpr-bridge',
        WPR_PLUGIN_URL . 'assets/wp-redirects-bridge.js',
        array(),
        WPR_VERSION,
        true
    );

    // Pass authenticated REST config and initial nonce to browser integration layer.
    wp_localize_script(
        'wpr-bridge',
        'WPR_CONFIG',
        array(
            'restUrl'   => esc_url_raw( rest_url( 'wp-redirects/v1/' ) ),
            'nonce'     => wp_create_nonce( 'wp_rest' ),
            'siteUrl'   => esc_url_raw( home_url( '/' ) ),
            'canManage' => current_user_can( 'manage_options' ),
        )
    );
}

/**
 * Render the admin dashboard mount point for the Blood + Pora.UI frontend.
 */
function wpr_render_admin_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-redirects-monitor' ), 403 );
    }
    echo '<div class="wrap wpr-wrap">';
    echo '<h1>' . esc_html__( 'WP Redirects & 404 Monitor', 'wp-redirects-monitor' ) . '</h1>';
    echo '<div id="wpr-blood-root" data-plugin-version="' . esc_attr( WPR_VERSION ) . '"></div>';
    echo '</div>';
}

/**
 * Runtime redirect matching and 404 hit logging hook.
 */
function wpr_handle_redirects_and_404(): void {
    if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return;
    }

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
    $path        = wp_parse_url( $request_uri, PHP_URL_PATH ) ?? '/';
    $query       = wp_parse_url( $request_uri, PHP_URL_QUERY ) ?? '';
    $settings    = wp_parse_args( get_option( 'wpr_settings', array() ), WPR_DB::default_settings() );

    $rule = WPR_DB::find_matching_rule( $path, $settings );
    if ( $rule !== null ) {
        WPR_DB::increment_rule_hits( (int) $rule['id'] );
        $code = (int) $rule['status_code'];

        if ( $code === 410 ) {
            status_header( 410 );
            nocache_headers();
            exit;
        }

        $target = (string) $rule['target_url'];
        if ( ! empty( $rule['is_prefix'] ) ) {
            $prefix = rtrim( (string) $rule['source_path'], '*' );
            $suffix = substr( $path, strlen( $prefix ) );
            $target = str_replace( '$1', ltrim( $suffix, '/' ), $target );
        }
        if ( ! empty( $settings['forward_query_strings'] ) && $query !== '' ) {
            $target .= ( str_contains( $target, '?' ) ? '&' : '?' ) . $query;
        }

        wp_safe_redirect( $target, $code, 'WP Redirects & 404 Monitor' );
        exit;
    }

    if ( is_404() && ! empty( $settings['log_404s'] ) ) {
        $referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
        $agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        WPR_DB::record_404( $path, $referrer, $agent );
    }
}

/**
 * Queue a redirect suggestion when a published post or page is trashed or deleted.
 */
function wpr_on_post_removed( int $post_id ): void {
    $settings = wp_parse_args( get_option( 'wpr_settings', array() ), WPR_DB::default_settings() );
    if ( empty( $settings['watch_deletions'] ) || wp_is_post_revision( $post_id ) ) {
        return;
    }

    $post = get_post( $post_id );
    if ( ! $post || ! in_array( $post->post_status, array( 'publish', 'trash' ), true ) ) {
        return;
    }
    if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
        return;
    }

    $permalink = get_permalink( $post_id );
    $path      = $permalink ? ( wp_parse_url( $permalink, PHP_URL_PATH ) ?? '' ) : '';
    if ( $path === '' || $path === '/' ) {
        return;
    }

    $target = '/';
    if ( $post->post_type === 'page' && $post->post_parent > 0 ) {
        $parent_url = get_permalink( (int) $post->post_parent );
        $target     = $parent_url ? ( wp_parse_url( $parent_url, PHP_URL_PATH ) ?? '/' ) : '/';
    } elseif ( $post->post_type === 'post' ) {
        $cats = get_the_category( $post_id );
        if ( ! empty( $cats ) ) {
            $cat_url = get_category_link( $cats[0]->term_id );
            $target  = ! is_wp_error( $cat_url ) ? ( wp_parse_url( $cat_url, PHP_URL_PATH ) ?? '/' ) : '/';
        }
    }

    $reason = current_filter() === 'wp_trash_post' ? 'trashed' : 'deleted';
    WPR_DB::add_suggestion( $path, $target, $post->post_type, $post->post_title, $reason );
}

/**
 * Queue a redirect suggestion when a category or tag archive is deleted.
 */
function wpr_on_term_deleted( int $term_id, string $taxonomy ): void {
    $settings = wp_parse_args( get_option( 'wpr_settings', array() ), WPR_DB::default_settings() );
    if ( empty( $settings['watch_deletions'] ) || ! in_array( $taxonomy, array( 'category', 'post_tag' ), true ) ) {
        return;
    }

    $term = get_term( $term_id, $taxonomy );
    if ( ! $term || is_wp_error( $term ) ) {
        return;
    }

    $link = get_term_link( $term );
    if ( is_wp_error( $link ) ) {
        return;
    }

    $path = wp_parse_url( $link, PHP_URL_PATH ) ?? '';
    if ( $path === '' || $path === '/' ) {
        return;
    }

    $target = '/';
    if ( $term->parent > 0 ) {
        $parent_link = get_term_link( (int) $term->parent, $taxonomy );
        if ( ! is_wp_error( $parent_link ) ) {
            $target = wp_parse_url( $parent_link, PHP_URL_PATH ) ?? '/';
        }
    }

    $obj_type = $taxonomy === 'category' ? 'category' : 'tag';
    WPR_DB::add_suggestion( $path, $target, $obj_type, $term->name, 'deleted' );
}

/**
 * Detect slug/permalink changes on published posts or pages and optionally auto-create a 301.
 */
function wpr_on_post_updated( int $post_id, WP_Post $post_after, WP_Post $post_before ): void {
    if ( wp_is_post_revision( $post_id ) || $post_before->post_status !== 'publish' || $post_after->post_status !== 'publish' ) {
        return;
    }
    if ( $post_before->post_name === $post_after->post_name ) {
        return;
    }

    $settings = wp_parse_args( get_option( 'wpr_settings', array() ), WPR_DB::default_settings() );
    $old_url  = get_permalink( $post_before );
    $new_url  = get_permalink( $post_after );
    $old_path = $old_url ? ( wp_parse_url( $old_url, PHP_URL_PATH ) ?? '' ) : '';
    $new_path = $new_url ? ( wp_parse_url( $new_url, PHP_URL_PATH ) ?? '' ) : '';
    if ( $old_path === '' || $new_path === '' || $old_path === $new_path ) {
        return;
    }

    if ( ! empty( $settings['auto_redirect_slug_change'] ) ) {
        WPR_DB::upsert_rule(
            array(
                'source_path' => $old_path,
                'target_url'  => $new_path,
                'status_code' => 301,
                'is_prefix'   => 0,
                'enabled'     => 1,
                'group_name'  => 'Slug Change',
            )
        );
    } elseif ( ! empty( $settings['watch_deletions'] ) ) {
        WPR_DB::add_suggestion( $old_path, $new_path, $post_after->post_type, $post_after->post_title, 'slug_changed' );
    }
}
