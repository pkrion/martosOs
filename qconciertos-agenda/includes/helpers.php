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

/**
 * Build an Uber deeplink from venue coordinates.
 *
 * @param int    $venue_id Venue post ID.
 * @param string $datetime Optional ISO datetime.
 * @return string
 */
function qconciertos_agenda_build_uber_link( $venue_id, $datetime = '' ) {
    $lat = get_post_meta( $venue_id, '_q_sala_lat', true );
    $lng = get_post_meta( $venue_id, '_q_sala_lng', true );

    if ( empty( $lat ) || empty( $lng ) ) {
        return '';
    }

    $params = array(
        'action'            => 'setPickup',
        'dropoff[latitude]' => $lat,
        'dropoff[longitude]'=> $lng,
    );

    if ( $datetime ) {
        $params['pickup[time]'] = gmdate( 'c', strtotime( $datetime ) );
    }

    $referral = qconciertos_agenda_get_option( 'uber_referral' );
    if ( $referral ) {
        $params['client_id'] = $referral;
    }

    return add_query_arg( $params, 'https://m.uber.com/ul/' );
}

/**
 * Build a Booking.com affiliate link based on venue and concert date.
 *
 * @param int    $venue_id Venue post ID.
 * @param string $date     ISO8601 date string.
 * @return string
 */
function qconciertos_agenda_build_booking_link( $venue_id, $date ) {
    $affiliate = qconciertos_agenda_get_option( 'booking_affiliate_id' );
    if ( ! $affiliate ) {
        return '';
    }

    $city     = get_post_meta( $venue_id, '_q_sala_localidad', true );
    $province = get_post_meta( $venue_id, '_q_sala_provincia', true );
    $country  = get_post_meta( $venue_id, '_q_sala_pais', true );

    if ( ! $city ) {
        return '';
    }

    $start = $date ? strtotime( $date ) : false;
    if ( ! $start ) {
        $start = current_time( 'timestamp' );
    }

    $checkin  = gmdate( 'Y-m-d', $start );
    $checkout = gmdate( 'Y-m-d', strtotime( '+1 day', $start ) );

    $search_string = trim( implode( ', ', array_filter( array( $city, $province, $country ) ) ) );

    $params = array(
        'aid'        => $affiliate,
        'ss'         => $search_string,
        'checkin'    => $checkin,
        'checkout'   => $checkout,
        'group_adults' => 2,
        'no_rooms'   => 1,
        'dest_type'  => 'city',
    );

    return add_query_arg( $params, 'https://www.booking.com/searchresults.html' );
}

/**
 * Parse affiliate links from textarea input.
 *
 * @param string $input Raw textarea content.
 * @return array
 */
function qconciertos_agenda_parse_affiliates( $input ) {
    if ( empty( $input ) ) {
        return array();
    }

    $lines = preg_split( '/\r?\n/', $input );
    $items = array();

    foreach ( $lines as $line ) {
        $parts = array_map( 'trim', explode( '|', $line ) );
        if ( empty( $parts[0] ) ) {
            continue;
        }

        $items[] = array(
            'label' => sanitize_text_field( $parts[0] ),
            'url'   => isset( $parts[1] ) ? esc_url_raw( $parts[1] ) : '',
        );
    }

    return $items;
}

/**
 * Ensure the editorial articles category exists and return its ID.
 *
 * @return int
 */
function qconciertos_agenda_ensure_article_category() {
    $category_id = (int) get_option( 'qconciertos_agenda_article_category', 0 );

    if ( $category_id ) {
        $term = get_term( $category_id, 'category' );
        if ( $term && ! is_wp_error( $term ) ) {
            return (int) $term->term_id;
        }
    }

    $existing = get_category_by_slug( 'agenda-de-conciertos' );
    if ( $existing ) {
        update_option( 'qconciertos_agenda_article_category', (int) $existing->term_id );
        return (int) $existing->term_id;
    }

    if ( ! function_exists( 'wp_insert_category' ) ) {
        require_once ABSPATH . 'wp-admin/includes/taxonomy.php';
    }

    $new_term_id = wp_insert_category(
        array(
            'cat_name'             => __( 'Agenda de conciertos', 'qconciertos-agenda' ),
            'category_nicename'    => 'agenda-de-conciertos',
            'category_description' => __( 'Cobertura editorial generada automáticamente con los mejores conciertos de la semana.', 'qconciertos-agenda' ),
        )
    );

    if ( is_wp_error( $new_term_id ) ) {
        return 0;
    }

    update_option( 'qconciertos_agenda_article_category', (int) $new_term_id );

    return (int) $new_term_id;
}
