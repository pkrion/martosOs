<?php
/**
 * Cron jobs for syncing concerts and generating content.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Cron {

    const WEEKLY_HOOK = 'qconciertos_agenda_weekly_sync';
    const DAILY_HOOK  = 'qconciertos_agenda_daily_content';

    /**
     * Gemini client.
     *
     * @var Qconciertos_Agenda_Gemini_Client
     */
    protected $gemini;

    /**
     * Constructor.
     */
    public function __construct( Qconciertos_Agenda_Gemini_Client $gemini ) {
        $this->gemini = $gemini;
    }

    /**
     * Hook into WP cron.
     */
    public function init() {
        add_filter( 'cron_schedules', array( $this, 'register_schedules' ) );
        add_action( 'init', array( $this, 'schedule_events' ) );
        add_action( self::WEEKLY_HOOK, array( $this, 'run_full_sync' ) );
        add_action( self::DAILY_HOOK, array( $this, 'generate_editorial_posts' ) );
    }

    /**
     * Register custom schedules.
     */
    public function register_schedules( $schedules ) {
        if ( ! isset( $schedules['weekly'] ) ) {
            $schedules['weekly'] = array(
                'interval' => WEEK_IN_SECONDS,
                'display'  => __( 'Semanal', 'qconciertos-agenda' ),
            );
        }

        return $schedules;
    }

    /**
     * Ensure events are scheduled.
     */
    public function schedule_events() {
        if ( ! wp_next_scheduled( self::WEEKLY_HOOK ) ) {
            wp_schedule_event( time(), 'weekly', self::WEEKLY_HOOK );
        }

        if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
            wp_schedule_event( time(), 'daily', self::DAILY_HOOK );
        }
    }

    /**
     * Perform the full sync of venues and concerts using Gemini.
     */
    public function run_full_sync() {
        $venues = get_posts(
            array(
                'post_type'      => 'qconciertos_venue',
                'posts_per_page' => -1,
                'post_status'    => 'publish',
            )
        );

        foreach ( $venues as $venue ) {
            $this->sync_venue_concerts( $venue );
        }
    }

    /**
     * Sync concerts for a single venue.
     */
    protected function sync_venue_concerts( WP_Post $venue ) {
        $venue_meta = array(
            'name'        => get_the_title( $venue ),
            'content'     => $venue->post_content,
            'localidad'   => get_post_meta( $venue->ID, '_qconciertos_venue_localidad', true ),
            'provincia'   => get_post_meta( $venue->ID, '_qconciertos_venue_provincia', true ),
            'codigo_postal'=> get_post_meta( $venue->ID, '_qconciertos_venue_codigo_postal', true ),
            'coordenada_1'=> get_post_meta( $venue->ID, '_qconciertos_venue_coordenada_1', true ),
            'coordenada_2'=> get_post_meta( $venue->ID, '_qconciertos_venue_coordenada_2', true ),
            'telefono'    => get_post_meta( $venue->ID, '_qconciertos_venue_telefono', true ),
            'web'         => get_post_meta( $venue->ID, '_qconciertos_venue_web', true ),
            'socials'     => array(
                'facebook'  => get_post_meta( $venue->ID, '_qconciertos_venue_facebook', true ),
                'instagram' => get_post_meta( $venue->ID, '_qconciertos_venue_instagram', true ),
                'tiktok'    => get_post_meta( $venue->ID, '_qconciertos_venue_tiktok', true ),
            ),
        );

        $response = $this->gemini->fetch_concerts_for_venue( $venue_meta );
        if ( empty( $response['concerts'] ) || ! is_array( $response['concerts'] ) ) {
            return;
        }

        foreach ( $response['concerts'] as $concert_data ) {
            $this->maybe_create_concert( $concert_data, $venue );
        }
    }

    /**
     * Create concert if not duplicated.
     */
    protected function maybe_create_concert( $concert_data, WP_Post $venue ) {
        $concert_data = qconciertos_agenda_recursive_sanitize_text( $concert_data );
        if ( empty( $concert_data['title'] ) || empty( $concert_data['start'] ) ) {
            return;
        }

        $unique_key = qconciertos_agenda_build_concert_key( $venue->ID, $concert_data['start'] );

        $existing = get_posts(
            array(
                'post_type'   => 'qconciertos_concert',
                'meta_key'    => '_qconciertos_concert_unique',
                'meta_value'  => $unique_key,
                'post_status' => array( 'publish', 'draft' ),
                'fields'      => 'ids',
                'numberposts' => 1,
            )
        );

        if ( ! empty( $existing ) ) {
            return;
        }

        $content = isset( $concert_data['description'] ) ? $concert_data['description'] : '';
        $affiliate_default = qconciertos_agenda_get_option( 'affiliate_link' );
        $uber_default      = qconciertos_agenda_get_option( 'uber_referral' );

        $post_id = wp_insert_post(
            array(
                'post_type'    => 'qconciertos_concert',
                'post_title'   => sanitize_text_field( $concert_data['title'] ),
                'post_content' => wp_kses_post( $content ),
                'post_status'  => 'publish',
                'meta_input'   => array(
                    '_qconciertos_concert_venue'     => $venue->ID,
                    '_qconciertos_concert_start'     => $concert_data['start'],
                    '_qconciertos_concert_end'       => isset( $concert_data['end'] ) ? $concert_data['end'] : '',
                    '_qconciertos_concert_banner_price' => isset( $concert_data['banner_price'] ) ? $concert_data['banner_price'] : '',
                    '_qconciertos_concert_affiliate' => isset( $concert_data['affiliate'] ) ? $concert_data['affiliate'] : $affiliate_default,
                    '_qconciertos_concert_uber'      => isset( $concert_data['uber'] ) ? $concert_data['uber'] : $uber_default,
                    '_qconciertos_concert_unique'    => $unique_key,
                ),
            )
        );

        if ( ! is_wp_error( $post_id ) ) {
            $city_terms = wp_get_post_terms( $venue->ID, 'qconciertos_city', array( 'fields' => 'ids' ) );
            if ( ! is_wp_error( $city_terms ) && ! empty( $city_terms ) ) {
                wp_set_post_terms( $post_id, $city_terms, 'qconciertos_city', false );
            }
        }
    }

    /**
     * Generate two editorial posts per day based on latest concerts.
     */
    public function generate_editorial_posts() {
        $concerts = get_posts(
            array(
                'post_type'      => 'qconciertos_concert',
                'post_status'    => 'publish',
                'posts_per_page' => 10,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'date_query'     => array(
                    array(
                        'after' => '1 week ago',
                    ),
                ),
            )
        );

        if ( empty( $concerts ) ) {
            return;
        }

        $existing_today = get_posts(
            array(
                'post_type'      => 'post',
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'date_query'     => array(
                    array(
                        'after'     => 'today',
                        'inclusive' => true,
                    ),
                ),
                'fields'         => 'ids',
                'meta_key'       => '_qconciertos_generated',
                'meta_value'     => gmdate( 'Y-m-d' ),
            )
        );

        $articles_to_create = max( 0, 2 - count( $existing_today ) );
        if ( $articles_to_create <= 0 ) {
            return;
        }

        $concert_summaries = array();
        foreach ( $concerts as $concert ) {
            $concert_summaries[] = array(
                'title' => get_the_title( $concert ),
                'start' => get_post_meta( $concert->ID, '_qconciertos_concert_start', true ),
                'venue' => get_the_title( get_post_meta( $concert->ID, '_qconciertos_concert_venue', true ) ),
                'permalink' => get_permalink( $concert ),
            );
        }

        for ( $i = 0; $i < $articles_to_create; $i++ ) {
            $article = $this->gemini->generate_editorial_article( $concert_summaries );
            if ( empty( $article['title'] ) || empty( $article['content'] ) ) {
                continue;
            }

            $post_id = wp_insert_post(
                array(
                    'post_type'    => 'post',
                    'post_status'  => 'publish',
                    'post_title'   => sanitize_text_field( $article['title'] ),
                    'post_content' => wp_kses_post( $article['content'] ),
                    'meta_input'   => array(
                        '_qconciertos_generated' => gmdate( 'Y-m-d' ),
                    ),
                )
            );

            if ( ! is_wp_error( $post_id ) && ! empty( $article['excerpt'] ) ) {
                wp_update_post(
                    array(
                        'ID'           => $post_id,
                        'post_excerpt' => sanitize_text_field( $article['excerpt'] ),
                    )
                );
            }
        }
    }
}
