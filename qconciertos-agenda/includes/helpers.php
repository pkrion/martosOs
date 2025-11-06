<?php
/**
 * Helper functions for QConciertos Agenda plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Build a unique meta key for concerts using venue and date.
 *
 * @param string $venue_id Venue post ID.
 * @param string $datetime Datetime string.
 * @return string
 */
function qconciertos_agenda_build_concert_key( $venue_id, $datetime ) {
    return md5( $venue_id . '|' . gmdate( 'c', strtotime( $datetime ) ) );
}

/**
 * Normalise a phone number for storage.
 *
 * @param string $phone Raw phone number.
 * @return string
 */
function qconciertos_agenda_normalise_phone( $phone ) {
    $digits = preg_replace( '/[^0-9+]/', '', (string) $phone );
    return $digits ?: '';
}

/**
 * Sanitize array recursively.
 *
 * @param array $data Data to sanitize.
 * @return array
 */
function qconciertos_agenda_recursive_sanitize_text( $data ) {
    foreach ( $data as $key => $value ) {
        if ( is_array( $value ) ) {
            $data[ $key ] = qconciertos_agenda_recursive_sanitize_text( $value );
        } else {
            $data[ $key ] = sanitize_text_field( $value );
        }
    }

    return $data;
}

/**
 * Get plugin option with default.
 *
 * @param string $key Option key.
 * @param mixed  $default Default value.
 * @return mixed
 */
function qconciertos_agenda_get_option( $key, $default = '' ) {
    $options = get_option( 'qconciertos_agenda_settings', array() );
    return isset( $options[ $key ] ) ? $options[ $key ] : $default;
}

/**
 * Update plugin option.
 *
 * @param string $key Option key.
 * @param mixed  $value Value to store.
 * @return void
 */
function qconciertos_agenda_set_option( $key, $value ) {
    $options = get_option( 'qconciertos_agenda_settings', array() );
    $options[ $key ] = $value;
    update_option( 'qconciertos_agenda_settings', $options );
}
