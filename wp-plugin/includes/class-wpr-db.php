<?php
/**
 * Database access layer using $wpdb for redirect rules and 404 hit logs.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPR_DB {
    public static function rules_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'wpr_redirects';
    }

    public static function logs_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'wpr_404_logs';
    }

    public static function suggestions_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'wpr_suggestions';
    }

    public static function default_settings(): array {
        return array(
            'normalize_trailing_slash'  => true,
            'case_insensitive'          => true,
            'forward_query_strings'     => true,
            'log_404s'                  => true,
            'strip_www'                 => false,
            'watch_deletions'           => true,
            'auto_redirect_slug_change' => true,
        );
    }

    public static function create_tables(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset     = $wpdb->get_charset_collate();
        $rules       = self::rules_table();
        $logs        = self::logs_table();
        $suggestions = self::suggestions_table();

        dbDelta(
            "CREATE TABLE {$rules} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                source_path varchar(512) NOT NULL,
                target_url varchar(1024) NOT NULL,
                status_code smallint(3) unsigned NOT NULL DEFAULT 301,
                is_prefix tinyint(1) NOT NULL DEFAULT 0,
                enabled tinyint(1) NOT NULL DEFAULT 1,
                group_name varchar(64) NOT NULL DEFAULT 'General',
                hits bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_source (source_path(191)),
                KEY idx_enabled (enabled)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$logs} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                path varchar(512) NOT NULL,
                referrer varchar(512) NOT NULL DEFAULT '',
                user_agent varchar(255) NOT NULL DEFAULT '',
                hits bigint(20) unsigned NOT NULL DEFAULT 1,
                last_seen datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uq_path (path(191))
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$suggestions} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                source_path varchar(512) NOT NULL,
                suggested_target varchar(1024) NOT NULL DEFAULT '/',
                object_type varchar(32) NOT NULL DEFAULT 'post',
                object_title varchar(255) NOT NULL DEFAULT '',
                reason varchar(32) NOT NULL DEFAULT 'deleted',
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uq_source (source_path(191))
            ) {$charset};"
        );
    }

    public static function list_rules(): array {
        global $wpdb;
        $table = self::rules_table();
        return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY hits DESC, id ASC", ARRAY_A ) ?: array();
    }

    public static function upsert_rule( array $data ): int {
        global $wpdb;
        $table = self::rules_table();
        $row   = array(
            'source_path' => sanitize_text_field( (string) ( $data['source_path'] ?? '/' ) ),
            'target_url'  => esc_url_raw( (string) ( $data['target_url'] ?? '/' ) ),
            'status_code' => in_array( (int) ( $data['status_code'] ?? 301 ), array( 301, 302, 307, 410 ), true )
                ? (int) $data['status_code']
                : 301,
            'is_prefix'   => ! empty( $data['is_prefix'] ) ? 1 : 0,
            'enabled'     => isset( $data['enabled'] ) ? ( $data['enabled'] ? 1 : 0 ) : 1,
            'group_name'  => sanitize_text_field( (string) ( $data['group_name'] ?? 'General' ) ),
        );

        $id = isset( $data['id'] ) ? (int) $data['id'] : 0;
        if ( $id > 0 ) {
            $wpdb->update( $table, $row, array( 'id' => $id ), array( '%s', '%s', '%d', '%d', '%d', '%s' ), array( '%d' ) );
            return $id;
        }

        $wpdb->insert( $table, $row, array( '%s', '%s', '%d', '%d', '%d', '%s' ) );
        return (int) $wpdb->insert_id;
    }

    public static function delete_rule( int $id ): bool {
        global $wpdb;
        return (bool) $wpdb->delete( self::rules_table(), array( 'id' => $id ), array( '%d' ) );
    }

    public static function increment_rule_hits( int $id ): void {
        global $wpdb;
        $table = self::rules_table();
        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1 WHERE id = %d", $id ) );
    }

    public static function find_matching_rule( string $path, array $settings ): ?array {
        $rules = self::list_rules();
        $norm  = self::normalize_path( $path, $settings );

        foreach ( $rules as $rule ) {
            if ( empty( $rule['enabled'] ) ) {
                continue;
            }
            $source = self::normalize_path( (string) $rule['source_path'], $settings );
            if ( ! empty( $rule['is_prefix'] ) ) {
                $prefix = rtrim( $source, '*' );
                if ( str_starts_with( $norm, $prefix ) ) {
                    return $rule;
                }
            } elseif ( $norm === $source ) {
                return $rule;
            }
        }
        return null;
    }

    public static function list_404s( int $limit = 100 ): array {
        global $wpdb;
        $table = self::logs_table();
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$table} ORDER BY hits DESC, last_seen DESC LIMIT %d", $limit ),
            ARRAY_A
        ) ?: array();
    }

    public static function record_404( string $path, string $referrer, string $agent ): void {
        global $wpdb;
        $table = self::logs_table();
        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$table} (path, referrer, user_agent, hits, last_seen)
                 VALUES (%s, %s, %s, 1, CURRENT_TIMESTAMP)
                 ON DUPLICATE KEY UPDATE hits = hits + 1, referrer = VALUES(referrer), last_seen = CURRENT_TIMESTAMP",
                substr( $path, 0, 512 ),
                substr( $referrer, 0, 512 ),
                substr( $agent, 0, 255 )
            )
        );
    }

    public static function clear_404s(): void {
        global $wpdb;
        $table = self::logs_table();
        $wpdb->query( "TRUNCATE TABLE {$table}" );
    }

    public static function list_suggestions(): array {
        global $wpdb;
        $table = self::suggestions_table();
        return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC, id DESC", ARRAY_A ) ?: array();
    }

    public static function add_suggestion(
        string $source_path,
        string $suggested_target,
        string $object_type,
        string $object_title,
        string $reason
    ): void {
        global $wpdb;
        $table = self::suggestions_table();
        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$table} (source_path, suggested_target, object_type, object_title, reason, created_at)
                 VALUES (%s, %s, %s, %s, %s, CURRENT_TIMESTAMP)
                 ON DUPLICATE KEY UPDATE suggested_target = VALUES(suggested_target), object_title = VALUES(object_title), reason = VALUES(reason), created_at = CURRENT_TIMESTAMP",
                substr( sanitize_text_field( $source_path ), 0, 512 ),
                substr( esc_url_raw( $suggested_target ), 0, 1024 ),
                substr( sanitize_key( $object_type ), 0, 32 ),
                substr( sanitize_text_field( $object_title ), 0, 255 ),
                substr( sanitize_key( $reason ), 0, 32 )
            )
        );
    }

    public static function get_suggestion( int $id ): ?array {
        global $wpdb;
        $table = self::suggestions_table();
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
        return is_array( $row ) ? $row : null;
    }

    public static function delete_suggestion( int $id ): bool {
        global $wpdb;
        return (bool) $wpdb->delete( self::suggestions_table(), array( 'id' => $id ), array( '%d' ) );
    }

    private static function normalize_path( string $path, array $settings ): string {
        $out = $path === '' ? '/' : $path;
        if ( ! empty( $settings['case_insensitive'] ) ) {
            $out = strtolower( $out );
        }
        if ( ! empty( $settings['normalize_trailing_slash'] ) && strlen( $out ) > 1 ) {
            $out = rtrim( $out, '/' );
        }
        return $out;
    }
}
