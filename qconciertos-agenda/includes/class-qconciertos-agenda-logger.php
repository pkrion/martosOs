<?php
/**
 * Lightweight logger for QConciertos Agenda automation.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Logger {

    const OPTION_KEY = 'qconciertos_agenda_logs';

    /**
     * Maximum amount of log entries to keep.
     *
     * @var int
     */
    protected $max_entries;

    /**
     * Constructor.
     *
     * @param int $max_entries Max entries to keep.
     */
    public function __construct( $max_entries = 200 ) {
        $this->max_entries = absint( $max_entries );
        if ( $this->max_entries <= 0 ) {
            $this->max_entries = 200;
        }
    }

    /**
     * Store a log entry.
     *
     * @param string $type    Type of event.
     * @param string $message Log message.
     * @param array  $context Extra data.
     */
    public function log( $type, $message, array $context = array() ) {
        $entry = array(
            'time'    => current_time( 'mysql' ),
            'type'    => sanitize_key( $type ),
            'message' => sanitize_text_field( $message ),
            'context' => qconciertos_agenda_recursive_sanitize_text( $context ),
        );

        $logs = get_option( self::OPTION_KEY, array() );
        array_unshift( $logs, $entry );
        if ( count( $logs ) > $this->max_entries ) {
            $logs = array_slice( $logs, 0, $this->max_entries );
        }

        update_option( self::OPTION_KEY, $logs );
    }

    /**
     * Get recent logs.
     *
     * @param int    $limit Max number of entries.
     * @param string $type  Filter by type.
     * @return array
     */
    public function get_logs( $limit = 50, $type = '' ) {
        $logs = get_option( self::OPTION_KEY, array() );
        if ( $type ) {
            $logs = array_filter(
                $logs,
                static function ( $log ) use ( $type ) {
                    return isset( $log['type'] ) && $log['type'] === sanitize_key( $type );
                }
            );
        }

        return array_slice( $logs, 0, absint( $limit ) );
    }

    /**
     * Remove all logs.
     */
    public function clear() {
        delete_option( self::OPTION_KEY );
    }
}
