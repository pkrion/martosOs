<?php
/**
 * Custom REST endpoints.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_REST {

    /**
     * Initialise hooks.
     */
    public function init() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Register plugin routes.
     */
    public function register_routes() {
        register_rest_route(
            'qconciertos/v1',
            '/concerts',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_concerts' ),
                'permission_callback' => '__return_true',
                'args'                => array(
                    'city' => array(
                        'description' => __( 'Filtrar por ciudad', 'qconciertos-agenda' ),
                        'type'        => 'string',
                    ),
                    'from' => array(
                        'description' => __( 'Fecha mínima ISO8601', 'qconciertos-agenda' ),
                        'type'        => 'string',
                    ),
                    'to' => array(
                        'description' => __( 'Fecha máxima ISO8601', 'qconciertos-agenda' ),
                        'type'        => 'string',
                    ),
                    'genre' => array(
                        'description' => __( 'Filtrar por género musical', 'qconciertos-agenda' ),
                        'type'        => 'string',
                    ),
                    'status' => array(
                        'description' => __( 'Filtrar por estado del concierto', 'qconciertos-agenda' ),
                        'type'        => 'string',
                    ),
                    'banner' => array(
                        'description' => __( 'Filtrar por disponibilidad de banner', 'qconciertos-agenda' ),
                        'type'        => 'string',
                    ),
                ),
            )
        );
    }

    /**
     * Return list of concerts for the map.
     */
    public function get_concerts( WP_REST_Request $request ) {
        $meta_query = array();
        $tax_query  = array();

        if ( $request->get_param( 'from' ) ) {
            $meta_query[] = array(
                'key'     => '_q_concierto_start',
                'value'   => sanitize_text_field( $request->get_param( 'from' ) ),
                'compare' => '>=',
                'type'    => 'DATETIME',
            );
        } else {
            $meta_query[] = array(
                'key'     => '_q_concierto_start',
                'value'   => current_time( 'mysql' ),
                'compare' => '>=',
                'type'    => 'DATETIME',
            );
        }

        if ( $request->get_param( 'to' ) ) {
            $meta_query[] = array(
                'key'     => '_q_concierto_start',
                'value'   => sanitize_text_field( $request->get_param( 'to' ) ),
                'compare' => '<=',
                'type'    => 'DATETIME',
            );
        }

        if ( $request->get_param( 'city' ) ) {
            $tax_query[] = array(
                'taxonomy' => 'q_ciudad',
                'field'    => 'name',
                'terms'    => sanitize_text_field( $request->get_param( 'city' ) ),
            );
        }

        if ( $request->get_param( 'genre' ) ) {
            $tax_query[] = array(
                'taxonomy' => 'q_genero_musical',
                'field'    => 'name',
                'terms'    => array_map( 'trim', explode( ',', sanitize_text_field( $request->get_param( 'genre' ) ) ) ),
            );
        }

        if ( $request->get_param( 'status' ) ) {
            $meta_query[] = array(
                'key'   => '_q_concierto_status',
                'value' => sanitize_text_field( $request->get_param( 'status' ) ),
            );
        }

        if ( $request->get_param( 'banner' ) ) {
            $meta_query[] = array(
                'key'   => '_q_concierto_banner_status',
                'value' => sanitize_text_field( $request->get_param( 'banner' ) ),
            );
        }

        $query = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'meta_query'     => $meta_query,
                'tax_query'      => $tax_query,
                'orderby'        => 'meta_value',
                'meta_key'       => '_q_concierto_start',
                'order'          => 'ASC',
            )
        );

        $items = array();
        global $post;
        foreach ( $query->posts as $post ) {
            setup_postdata( $post );
            $venue_id = get_post_meta( $post->ID, '_q_concierto_venue', true );
            $affiliates = get_post_meta( $post->ID, '_q_concierto_affiliates', true );
            if ( ! is_array( $affiliates ) ) {
                $affiliates = array();
            }
            $uber_enabled    = '1' === get_post_meta( $post->ID, '_q_concierto_uber_enabled', true );
            $uber_link       = get_post_meta( $post->ID, '_q_concierto_uber_link', true );
            $booking_enabled = '1' === get_post_meta( $post->ID, '_q_concierto_booking_enabled', true );
            $booking_link    = get_post_meta( $post->ID, '_q_concierto_booking_link', true );
            $banner_published = '1' === get_post_meta( $post->ID, '_q_concierto_banner_published', true );
            $banner_order_id  = get_post_meta( $post->ID, '_q_concierto_banner_order_id', true );
            $items[] = array(
                'id'          => $post->ID,
                'title'       => get_the_title( $post ),
                'permalink'   => get_permalink( $post ),
                'start'       => get_post_meta( $post->ID, '_q_concierto_start', true ),
                'end'         => get_post_meta( $post->ID, '_q_concierto_end', true ),
                'artists'     => get_post_meta( $post->ID, '_q_concierto_artists', true ),
                'status'      => get_post_meta( $post->ID, '_q_concierto_status', true ),
                'origin'      => get_post_meta( $post->ID, '_q_concierto_origin', true ),
                'bannerPrice' => get_post_meta( $post->ID, '_q_concierto_banner_price', true ),
                'bannerStatus'=> get_post_meta( $post->ID, '_q_concierto_banner_status', true ),
                'bannerOrderId' => $banner_order_id,
                'bannerPublished' => $banner_published,
                'affiliate'   => get_post_meta( $post->ID, '_q_concierto_affiliate', true ),
                'affiliateLinks' => $affiliates,
                'ticketUrl'   => get_post_meta( $post->ID, '_q_concierto_ticket_url', true ),
                'uberEnabled' => $uber_enabled,
                'uberLink'    => ( $uber_enabled && $uber_link ) ? esc_url_raw( $uber_link ) : '',
                'uber'        => ( $uber_enabled && $uber_link ) ? esc_url_raw( $uber_link ) : '',
                'bookingEnabled' => $booking_enabled,
                'bookingLink' => ( $booking_enabled && $booking_link ) ? esc_url_raw( $booking_link ) : '',
                'price'       => array(
                    'min' => get_post_meta( $post->ID, '_q_concierto_price_min', true ),
                    'max' => get_post_meta( $post->ID, '_q_concierto_price_max', true ),
                ),
                'venue'       => array(
                    'id'        => $venue_id,
                    'name'      => get_the_title( $venue_id ),
                    'address'   => array(
                        'localidad' => get_post_meta( $venue_id, '_q_sala_localidad', true ),
                        'provincia' => get_post_meta( $venue_id, '_q_sala_provincia', true ),
                        'postal'    => get_post_meta( $venue_id, '_q_sala_codigo_postal', true ),
                    ),
                    'coordinates' => array(
                        'lat' => get_post_meta( $venue_id, '_q_sala_lat', true ),
                        'lng' => get_post_meta( $venue_id, '_q_sala_lng', true ),
                    ),
                    'web'       => get_post_meta( $venue_id, '_q_sala_web', true ),
                    'phone'     => get_post_meta( $venue_id, '_q_sala_telefono', true ),
                ),
                'excerpt'     => get_the_excerpt( $post ),
                'genres'      => wp_get_post_terms( $post->ID, 'q_genero_musical', array( 'fields' => 'names' ) ),
                'iaUpdated'   => get_post_meta( $post->ID, '_q_concierto_ia_last_update', true ),
            );
        }

        wp_reset_postdata();

        return rest_ensure_response( $items );
    }
}
