<?php
/**
 * Authentication and REST API controller for WP Redirects & 404 Monitor.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPR_REST {
    public static function register_routes(): void {
        register_rest_route(
            'wp-redirects/v1',
            '/state',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( __CLASS__, 'get_state' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );

        register_rest_route(
            'wp-redirects/v1',
            '/rules',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( __CLASS__, 'save_rule' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );

        register_rest_route(
            'wp-redirects/v1',
            '/rules/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( __CLASS__, 'delete_rule' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );

        register_rest_route(
            'wp-redirects/v1',
            '/logs',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( __CLASS__, 'clear_logs' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );

        register_rest_route(
            'wp-redirects/v1',
            '/settings',
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array( __CLASS__, 'update_settings' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );

        register_rest_route(
            'wp-redirects/v1',
            '/suggestions/(?P<id>\d+)/approve',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( __CLASS__, 'approve_suggestion' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );

        register_rest_route(
            'wp-redirects/v1',
            '/suggestions/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( __CLASS__, 'dismiss_suggestion' ),
                'permission_callback' => array( __CLASS__, 'authorize' ),
            )
        );
    }

    /**
     * Require an authenticated WordPress administrator and valid REST nonce.
     */
    public static function authorize( WP_REST_Request $request ): bool|WP_Error {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            return new WP_Error(
                'wpr_forbidden',
                __( 'Administrator authentication required.', 'wp-redirects-monitor' ),
                array( 'status' => 403 )
            );
        }

        $nonce = $request->get_header( 'X-WP-Nonce' );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error(
                'wpr_bad_nonce',
                __( 'Invalid or expired security nonce.', 'wp-redirects-monitor' ),
                array( 'status' => 403 )
            );
        }

        return true;
    }

    public static function get_state(): WP_REST_Response {
        return rest_ensure_response(
            array(
                'rules'       => WPR_DB::list_rules(),
                'logs'        => WPR_DB::list_404s(),
                'suggestions' => WPR_DB::list_suggestions(),
                'settings'    => wp_parse_args( get_option( 'wpr_settings', array() ), WPR_DB::default_settings() ),
            )
        );
    }

    public static function approve_suggestion( WP_REST_Request $request ): WP_REST_Response|WP_Error {
        $id  = (int) $request['id'];
        $sug = WPR_DB::get_suggestion( $id );
        if ( ! $sug ) {
            return new WP_Error( 'wpr_not_found', __( 'Suggestion not found.', 'wp-redirects-monitor' ), array( 'status' => 404 ) );
        }
        $body   = $request->get_json_params() ?: array();
        $target = isset( $body['target_url'] ) ? (string) $body['target_url'] : (string) $sug['suggested_target'];
        $code   = isset( $body['status_code'] ) ? (int) $body['status_code'] : 301;
        $rid    = WPR_DB::upsert_rule(
            array(
                'source_path' => (string) $sug['source_path'],
                'target_url'  => $target,
                'status_code' => $code,
                'is_prefix'   => 0,
                'enabled'     => 1,
                'group_name'  => ucfirst( (string) $sug['object_type'] ),
            )
        );
        WPR_DB::delete_suggestion( $id );
        return rest_ensure_response(
            array(
                'rule_id'     => $rid,
                'rules'       => WPR_DB::list_rules(),
                'suggestions' => WPR_DB::list_suggestions(),
            )
        );
    }

    public static function dismiss_suggestion( WP_REST_Request $request ): WP_REST_Response {
        $ok = WPR_DB::delete_suggestion( (int) $request['id'] );
        return rest_ensure_response( array( 'dismissed' => $ok ) );
    }

    public static function save_rule( WP_REST_Request $request ): WP_REST_Response {
        $payload = $request->get_json_params() ?: array();
        $id      = WPR_DB::upsert_rule( $payload );
        return rest_ensure_response( array( 'id' => $id, 'rules' => WPR_DB::list_rules() ) );
    }

    public static function delete_rule( WP_REST_Request $request ): WP_REST_Response {
        $ok = WPR_DB::delete_rule( (int) $request['id'] );
        return rest_ensure_response( array( 'deleted' => $ok ) );
    }

    public static function clear_logs(): WP_REST_Response {
        WPR_DB::clear_404s();
        return rest_ensure_response( array( 'cleared' => true ) );
    }

    public static function update_settings( WP_REST_Request $request ): WP_REST_Response {
        $payload  = $request->get_json_params() ?: array();
        $defaults = WPR_DB::default_settings();
        $clean    = array();
        foreach ( $defaults as $key => $default ) {
            $clean[ $key ] = isset( $payload[ $key ] ) ? (bool) $payload[ $key ] : $default;
        }
        update_option( 'wpr_settings', $clean );
        return rest_ensure_response( array( 'settings' => $clean ) );
    }
}
