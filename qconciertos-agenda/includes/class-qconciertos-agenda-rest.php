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
                'key'     => '_qconciertos_concert_start',
                'value'   => sanitize_text_field( $request->get_param( 'from' ) ),
                'compare' => '>=',
                'type'    => 'DATETIME',
            );
        } else {
            $meta_query[] = array(
                'key'     => '_qconciertos_concert_start',
                'value'   => current_time( 'mysql' ),
                'compare' => '>=',
                'type'    => 'DATETIME',
            );
        }

        if ( $request->get_param( 'city' ) ) {
            $tax_query[] = array(
                'taxonomy' => 'qconciertos_city',
                'field'    => 'name',
                'terms'    => sanitize_text_field( $request->get_param( 'city' ) ),
            );
        }

        $query = new WP_Query(
            array(
                'post_type'      => 'qconciertos_concert',
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'meta_query'     => $meta_query,
                'tax_query'      => $tax_query,
                'orderby'        => 'meta_value',
                'meta_key'       => '_qconciertos_concert_start',
                'order'          => 'ASC',
            )
        );

        $items = array();
        global $post;
        foreach ( $query->posts as $post ) {
            setup_postdata( $post );
            $venue_id = get_post_meta( $post->ID, '_qconciertos_concert_venue', true );
            $items[] = array(
                'id'          => $post->ID,
                'title'       => get_the_title( $post ),
                'permalink'   => get_permalink( $post ),
                'start'       => get_post_meta( $post->ID, '_qconciertos_concert_start', true ),
                'end'         => get_post_meta( $post->ID, '_qconciertos_concert_end', true ),
                'bannerPrice' => get_post_meta( $post->ID, '_qconciertos_concert_banner_price', true ),
                'affiliate'   => get_post_meta( $post->ID, '_qconciertos_concert_affiliate', true ),
                'uber'        => get_post_meta( $post->ID, '_qconciertos_concert_uber', true ),
                'venue'       => array(
                    'id'        => $venue_id,
                    'name'      => get_the_title( $venue_id ),
                    'address'   => array(
                        'localidad' => get_post_meta( $venue_id, '_qconciertos_venue_localidad', true ),
                        'provincia' => get_post_meta( $venue_id, '_qconciertos_venue_provincia', true ),
                        'postal'    => get_post_meta( $venue_id, '_qconciertos_venue_codigo_postal', true ),
                    ),
                    'coordinates' => array(
                        'lat' => get_post_meta( $venue_id, '_qconciertos_venue_coordenada_1', true ),
                        'lng' => get_post_meta( $venue_id, '_qconciertos_venue_coordenada_2', true ),
                    ),
                    'web'       => get_post_meta( $venue_id, '_qconciertos_venue_web', true ),
                    'phone'     => get_post_meta( $venue_id, '_qconciertos_venue_telefono', true ),
                ),
                'excerpt'     => get_the_excerpt( $post ),
            );
        }

        wp_reset_postdata();

        return rest_ensure_response( $items );
    }
}
