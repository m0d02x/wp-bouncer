<?php

namespace Bouncer\WooCommerce\WhatsApp\Service\CartBounty;

class CartBountyCartRepository {
    private const DEFAULT_WAITING_TIME_MINUTES = 60;
    private const MIN_WAITING_TIME_MINUTES     = 20;

    /** How long a step may still be sent after it falls due. Older carts are never messaged. */
    private const DUE_WINDOW_SECONDS = 86400;

    /** How long after CartBounty's own email the matching WhatsApp may still be sent. */
    private const EMAILED_WINDOW_SECONDS = 86400;

    private const DEFAULT_STEP_INTERVALS_MS = [
        1 => 300000,
        2 => 86400000,
        3 => 172800000,
    ];

    private $db;

    private ?bool $table_exists = null;

    public function __construct( $db = null ) {
        if ( null === $db ) {
            global $wpdb;
            $db = $wpdb;
        }

        $this->db = $db;
    }

    public function table_exists(): bool {
        if ( null !== $this->table_exists ) {
            return $this->table_exists;
        }

        $table = $this->get_table_name();

        $found = $this->db->get_var(
            $this->db->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s',
                $table
            )
        );

        $this->table_exists = ( (int) $found > 0 );

        return $this->table_exists;
    }

    public function is_available(): bool {
        return $this->table_exists();
    }

    /** @return array{plugin_active:bool, table_exists:bool, table:string} */
    public function get_status(): array {
        $table_exists = $this->table_exists();

        return [
            'plugin_active' => $table_exists,
            'table_exists'  => $table_exists,
            'table'         => $this->get_table_name(),
        ];
    }

    /**
     * Carts due for a step: either its interval has passed, or CartBounty has
     * just sent the matching email (which advances wp_steps_completed and, on
     * the last active email, sets wp_complete). Newest first; carts whose step
     * fell due more than DUE_WINDOW_SECONDS ago are left out.
     *
     * @param int[] $sent_cart_ids Carts already messaged for this step; left out so they can't fill the batch.
     *
     * @return array<int, array<string,mixed>>
     */
    public function find_due_carts_for_step( int $admin_step, int $limit = 10, array $sent_cart_ids = [] ): array {
        $admin_step = $this->normalize_admin_step( $admin_step );
        $limit      = max( 1, min( 200, $limit ) );

        if ( ! $this->table_exists() ) {
            return [];
        }

        $steps_completed = $admin_step - 1;
        $cutoff          = $this->get_due_cutoff_mysql( $admin_step );
        $due_since       = $this->get_due_cutoff_mysql( $admin_step, self::DUE_WINDOW_SECONDS );
        $emailed_since   = $this->get_emailed_since_mysql( $admin_step );
        $sent_ids_sql    = implode( ',', array_map( 'intval', $sent_cart_ids ?: [ 0 ] ) );
        $date_column     = ( 1 === $admin_step ) ? 'time' : 'wp_last_sent';
        $table           = $this->get_table_name();

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM `{$table}`
                WHERE type = 0
                  AND phone != ''
                  AND cart_contents != ''
                  AND wp_unsubscribed != 1
                  AND id NOT IN ({$sent_ids_sql})
                  AND `{$date_column}` >= %s
                  AND (
                    ( wp_complete != 1 AND wp_steps_completed = %d AND `{$date_column}` < %s )
                    OR ( wp_steps_completed = %d AND wp_last_sent >= %s )
                  )
                ORDER BY time DESC
                LIMIT %d",
                $due_since,
                $steps_completed,
                $cutoff,
                $admin_step,
                $emailed_since,
                $limit
            ),
            'ARRAY_A'
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        return $rows;
    }

    /**
     * Live view of abandoned carts, newest first — for the admin pipeline display.
     *
     * @return array<int, array<string,mixed>>
     */
    public function get_recent_abandoned_carts( int $limit = 50 ): array {
        $limit = max( 1, min( 200, $limit ) );

        if ( ! $this->table_exists() ) {
            return [];
        }

        $table = $this->get_table_name();

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM `{$table}`
                WHERE type = 0
                  AND phone != ''
                  AND cart_contents != ''
                  AND wp_unsubscribed != 1
                ORDER BY time DESC
                LIMIT %d",
                $limit
            ),
            'ARRAY_A'
        );

        return is_array( $rows ) ? $rows : [];
    }

    /**
     * Whether a cart row is due for the given step, by the same rules as
     * find_due_carts_for_step(). Step 1 measures from the abandonment time;
     * later steps from wp_last_sent.
     */
    public function is_cart_due_for_step( array $cart, int $admin_step ): bool {
        if ( ! $this->table_exists() ) {
            return false;
        }

        $admin_step      = $this->normalize_admin_step( $admin_step );
        $steps_completed = (int) ( $cart['wp_steps_completed'] ?? 0 );
        $date_column     = ( 1 === $admin_step ) ? 'time' : 'wp_last_sent';
        $cart_time       = trim( (string) ( $cart[ $date_column ] ?? '' ) );

        if ( $cart_time < $this->get_due_cutoff_mysql( $admin_step, self::DUE_WINDOW_SECONDS ) ) {
            return false;
        }

        if ( $steps_completed === $admin_step ) {
            return (string) ( $cart['wp_last_sent'] ?? '' ) >= $this->get_emailed_since_mysql( $admin_step );
        }

        if ( $steps_completed !== $admin_step - 1 || 1 === (int) ( $cart['wp_complete'] ?? 0 ) ) {
            return false;
        }

        return $cart_time < $this->get_due_cutoff_mysql( $admin_step );
    }

    /** @return array<string,mixed>|null */
    public function get_cart( int $cart_id ): ?array {
        if ( $cart_id <= 0 || ! $this->table_exists() ) {
            return null;
        }

        $table = $this->get_table_name();

        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT * FROM `{$table}` WHERE id = %d LIMIT 1",
                $cart_id
            ),
            'ARRAY_A'
        );

        if ( ! is_array( $row ) ) {
            return null;
        }

        return $row;
    }

    public function get_step_interval_seconds( int $admin_step ): int {
        $admin_step  = $this->normalize_admin_step( $admin_step );
        $interval_ms = self::DEFAULT_STEP_INTERVALS_MS[ $admin_step ];
        $steps       = $this->get_option_value( 'cartbounty_automation_steps', [] );
        $step_index  = $admin_step - 1; // CartBounty stores its steps zero-based.

        if ( is_array( $steps ) && isset( $steps[ $step_index ] ) && is_array( $steps[ $step_index ] ) ) {
            $configured_interval = $steps[ $step_index ]['interval'] ?? null;

            if ( is_numeric( $configured_interval ) && (int) $configured_interval > 0 ) {
                $interval_ms = (int) $configured_interval;
            }
        }

        return max( 1, (int) floor( $interval_ms / 1000 ) );
    }

    public function get_waiting_time_minutes(): int {
        $waiting_time = $this->get_option_value( 'cartbounty_waiting_time', self::DEFAULT_WAITING_TIME_MINUTES );
        $waiting_time = is_numeric( $waiting_time ) ? (int) $waiting_time : self::DEFAULT_WAITING_TIME_MINUTES;
        $waiting_time = max( self::MIN_WAITING_TIME_MINUTES, $waiting_time );

        $waiting_time = $this->apply_filter_value( 'cartbounty_waiting_time', $waiting_time );
        $waiting_time = is_numeric( $waiting_time ) ? (int) $waiting_time : self::DEFAULT_WAITING_TIME_MINUTES;

        return max( self::MIN_WAITING_TIME_MINUTES, $waiting_time );
    }

    private function get_table_name(): string {
        return $this->db->prefix . 'cartbounty';
    }

    private function normalize_admin_step( int $admin_step ): int {
        if ( $admin_step < 1 ) {
            return 1;
        }

        if ( $admin_step > 3 ) {
            return 3;
        }

        return $admin_step;
    }

    /**
     * Oldest wp_last_sent that still qualifies for a just-emailed step. Ends
     * when the next step falls due, so one cart never gets two steps at once.
     */
    private function get_emailed_since_mysql( int $admin_step ): string {
        $window = self::EMAILED_WINDOW_SECONDS;

        if ( $admin_step < 3 ) {
            $window = min( $window, $this->get_step_interval_seconds( $admin_step + 1 ) );
        }

        return gmdate( 'Y-m-d H:i:s', $this->get_current_utc_timestamp() - $window );
    }

    private function get_current_utc_timestamp(): int {
        $now_timestamp = strtotime( $this->get_current_utc_mysql_time() . ' UTC' );

        return false === $now_timestamp ? time() : $now_timestamp;
    }

    /** Latest cart date at which the step has been due for at least $overdue_seconds. */
    private function get_due_cutoff_mysql( int $admin_step, int $overdue_seconds = 0 ): string {
        $now_timestamp    = $this->get_current_utc_timestamp();
        $interval_seconds = $this->get_step_interval_seconds( $admin_step ) + $overdue_seconds;

        if ( 1 === $admin_step ) {
            $interval_seconds += $this->get_waiting_time_minutes() * 60;
        }

        return gmdate( 'Y-m-d H:i:s', $now_timestamp - $interval_seconds );
    }

    private function get_option_value( string $option_name, $default ) {
        if ( ! function_exists( 'get_option' ) ) {
            return $default;
        }

        return \get_option( $option_name, $default );
    }

    private function apply_filter_value( string $filter_name, $value ) {
        if ( ! function_exists( 'apply_filters' ) ) {
            return $value;
        }

        return \apply_filters( $filter_name, $value );
    }

    private function get_current_utc_mysql_time(): string {
        if ( function_exists( 'current_time' ) ) {
            return \current_time( 'mysql', true );
        }

        return gmdate( 'Y-m-d H:i:s' );
    }
}
