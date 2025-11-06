<?php
/**
 * Cron jobs for syncing concerts, Google Sheets and editorial content.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Cron {

    const BATCH_HOOK  = 'qconciertos_agenda_batch_sync';
    const DAILY_HOOK  = 'qconciertos_agenda_daily_content';
    const SHEETS_HOOK = 'qconciertos_agenda_sheets_sync';
    const CLEANUP_HOOK = 'qconciertos_agenda_cleanup';
    const LOCK_PREFIX = 'qconciertos_agenda_lock_';

    /**
     * Gemini client.
     *
     * @var Qconciertos_Agenda_Gemini_Client
     */
    protected $gemini;

    /**
     * Logger instance.
     *
     * @var Qconciertos_Agenda_Logger
     */
    protected $logger;

    /**
     * Sheets synchroniser.
     *
     * @var Qconciertos_Agenda_Sheets
     */
    protected $sheets;

    /**
     * Constructor.
     */
    public function __construct( Qconciertos_Agenda_Gemini_Client $gemini, Qconciertos_Agenda_Logger $logger, Qconciertos_Agenda_Sheets $sheets ) {
        $this->gemini = $gemini;
        $this->logger = $logger;
        $this->sheets = $sheets;
    }

    /**
     * Hook into WordPress events.
     */
    public function init() {
        add_filter( 'cron_schedules', array( $this, 'register_schedules' ) );
        add_action( 'init', array( $this, 'schedule_events' ) );

        add_action( self::BATCH_HOOK, array( $this, 'run_batch_sync' ) );
        add_action( self::DAILY_HOOK, array( $this, 'generate_editorial_posts' ) );
        add_action( self::SHEETS_HOOK, array( $this, 'sync_google_sheets' ) );
        add_action( self::CLEANUP_HOOK, array( $this, 'cleanup_past_concerts' ) );
    }

    /**
     * Register custom schedules for fine grained control.
     *
     * @param array $schedules Existing schedules.
     * @return array
     */
    public function register_schedules( $schedules ) {
        if ( ! isset( $schedules['qconciertos_15min'] ) ) {
            $schedules['qconciertos_15min'] = array(
                'interval' => 15 * MINUTE_IN_SECONDS,
                'display'  => __( 'Cada 15 minutos', 'qconciertos-agenda' ),
            );
        }

        if ( ! isset( $schedules['weekly'] ) ) {
            $schedules['weekly'] = array(
                'interval' => WEEK_IN_SECONDS,
                'display'  => __( 'Semanal', 'qconciertos-agenda' ),
            );
        }

        return $schedules;
    }

    /**
     * Ensure cron events are scheduled with the desired cadence.
     */
    public function schedule_events() {
        $batch_interval = qconciertos_agenda_get_option( 'ia_batch_interval', 'qconciertos_15min' );
        if ( ! in_array( $batch_interval, array_keys( wp_get_schedules() ), true ) ) {
            $batch_interval = 'qconciertos_15min';
        }

        $this->maybe_reschedule( self::BATCH_HOOK, $batch_interval );
        $this->maybe_reschedule( self::DAILY_HOOK, 'daily' );
        $this->maybe_reschedule( self::SHEETS_HOOK, 'daily' );
        $this->maybe_reschedule( self::CLEANUP_HOOK, 'daily' );
    }

    /**
     * Helper to reschedule hooks when configuration changes.
     *
     * @param string $hook Hook name.
     * @param string $interval Interval identifier.
     */
    protected function maybe_reschedule( $hook, $interval ) {
        $timestamp = wp_next_scheduled( $hook );
        if ( ! $timestamp ) {
            wp_schedule_event( time() + MINUTE_IN_SECONDS, $interval, $hook );
            return;
        }

        $schedule = wp_get_schedule( $hook );
        if ( $schedule !== $interval ) {
            wp_unschedule_event( $timestamp, $hook );
            wp_schedule_event( time() + MINUTE_IN_SECONDS, $interval, $hook );
        }
    }

    /**
     * Process a batch of salas and request concerts from Gemini.
     */
    public function run_batch_sync() {
        if ( ! $this->acquire_lock( 'batch', 10 * MINUTE_IN_SECONDS ) ) {
            return;
        }

        $batch_size = max( 1, absint( qconciertos_agenda_get_option( 'ia_batch_size', 10 ) ) );
        $offset     = absint( get_option( 'qconciertos_agenda_batch_offset', 0 ) );

        $query_args = array(
            'post_type'      => 'q_sala',
            'post_status'    => 'publish',
            'posts_per_page' => $batch_size,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => false,
            'fields'         => 'ids',
            'meta_query'     => array(
                'relation' => 'AND',
                array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_q_sala_estado',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_q_sala_estado',
                        'value'   => 'inactivo',
                        'compare' => '!=',
                    ),
                ),
                array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_q_sala_ia_enabled',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_q_sala_ia_enabled',
                        'value'   => '0',
                        'compare' => '!=',
                    ),
                ),
            ),
        );

        $venues_query = new WP_Query( $query_args );
        $total        = (int) $venues_query->found_posts;

        if ( 0 === $total ) {
            $this->release_lock( 'batch' );
            return;
        }

        if ( empty( $venues_query->posts ) ) {
            // Restart cycle from the beginning.
            $offset = 0;
            update_option( 'qconciertos_agenda_batch_offset', 0 );
            $query_args['offset'] = 0;
            $venues_query         = new WP_Query( $query_args );
        }

        $summary = array(
            'venues'  => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
        );

        foreach ( $venues_query->posts as $venue_id ) {
            $venue = get_post( $venue_id );
            if ( ! $venue || 'q_sala' !== $venue->post_type ) {
                continue;
            }

            $result = $this->sync_venue_concerts( $venue );
            $summary['venues']++;
            $summary['created'] += $result['created'];
            $summary['updated'] += $result['updated'];
            $summary['skipped'] += $result['skipped'];
        }

        $next_offset = $offset + count( $venues_query->posts );
        if ( $next_offset >= $total ) {
            $next_offset = 0;
            update_option( 'qconciertos_agenda_last_cycle', current_time( 'mysql' ) );
        }

        update_option( 'qconciertos_agenda_batch_offset', $next_offset );

        $this->logger->log( 'sync', __( 'Sincronización IA en lote ejecutada.', 'qconciertos-agenda' ), $summary );

        $this->release_lock( 'batch' );
    }

    /**
     * Allow manual sync of a single sala.
     *
     * @param int $venue_id Sala ID.
     * @return array
     */
    public function sync_single_venue( $venue_id ) {
        $venue = get_post( $venue_id );
        if ( ! $venue || 'q_sala' !== $venue->post_type ) {
            return array(
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
            );
        }

        $result = $this->sync_venue_concerts( $venue );

        $this->logger->log(
            'sync_manual',
            sprintf( __( 'Sincronización manual de la sala: %s', 'qconciertos-agenda' ), get_the_title( $venue ) ),
            array_merge( $result, array( 'venue_id' => $venue_id ) )
        );

        return $result;
    }

    /**
     * Request concerts for a sala and create/update CPT entries.
     *
     * @param WP_Post $venue Sala post.
     * @return array
     */
    protected function sync_venue_concerts( WP_Post $venue ) {
        $ia_enabled = get_post_meta( $venue->ID, '_q_sala_ia_enabled', true );
        $status     = get_post_meta( $venue->ID, '_q_sala_estado', true );

        if ( '0' === $ia_enabled || 'inactivo' === $status ) {
            return array(
                'created' => 0,
                'updated' => 0,
                'skipped' => 1,
            );
        }

        $venue_meta = array(
            'name'      => get_the_title( $venue ),
            'content'   => $venue->post_content,
            'localidad' => get_post_meta( $venue->ID, '_q_sala_localidad', true ),
            'provincia' => get_post_meta( $venue->ID, '_q_sala_provincia', true ),
            'pais'      => get_post_meta( $venue->ID, '_q_sala_pais', true ),
            'lat'       => get_post_meta( $venue->ID, '_q_sala_lat', true ),
            'lng'       => get_post_meta( $venue->ID, '_q_sala_lng', true ),
            'telefono'  => get_post_meta( $venue->ID, '_q_sala_telefono', true ),
            'web'       => get_post_meta( $venue->ID, '_q_sala_web', true ),
            'socials'   => array(
                'facebook'  => get_post_meta( $venue->ID, '_q_sala_facebook_url', true ),
                'instagram' => get_post_meta( $venue->ID, '_q_sala_instagram_url', true ),
                'tiktok'    => get_post_meta( $venue->ID, '_q_sala_tiktok_url', true ),
            ),
        );

        $window_days = absint( qconciertos_agenda_get_option( 'sync_window_days', 30 ) );
        $response    = $this->gemini->fetch_concerts_for_venue( $venue_meta, $window_days );

        $result = array(
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
        );

        if ( empty( $response['concerts'] ) || ! is_array( $response['concerts'] ) ) {
            update_post_meta( $venue->ID, '_q_sala_ia_last_sync', current_time( 'mysql' ) );
            update_post_meta( $venue->ID, '_q_sala_ia_last_concerts_count', 0 );
            return $result;
        }

        $max_concerts = absint( qconciertos_agenda_get_option( 'max_concerts_per_venue', 10 ) );
        $processed     = 0;
        $created_total = 0;

        foreach ( $response['concerts'] as $concert_data ) {
            $outcome = $this->maybe_create_concert( $concert_data, $venue );
            if ( isset( $result[ $outcome ] ) ) {
                $result[ $outcome ]++;
            }

            if ( 'created' === $outcome ) {
                $created_total++;
            }

            $processed++;
            if ( $max_concerts && $processed >= $max_concerts ) {
                break;
            }
        }

        update_post_meta( $venue->ID, '_q_sala_ia_last_sync', current_time( 'mysql' ) );
        update_post_meta( $venue->ID, '_q_sala_ia_last_concerts_count', $created_total );

        return $result;
    }

    /**
     * Create or update a concert if it is not a duplicate.
     *
     * @param array   $concert_data Data from Gemini.
     * @param WP_Post $venue        Sala post.
     * @return string created|updated|skipped
     */
    protected function maybe_create_concert( $concert_data, WP_Post $venue ) {
        $defaults = array(
            'title'             => '',
            'start'             => '',
            'end'               => '',
            'description'       => '',
            'artists'           => '',
            'genres'            => array(),
            'status'            => 'pendiente',
            'origin'            => 'ia',
            'price_min'         => '',
            'price_max'         => '',
            'banner_price'      => qconciertos_agenda_get_option( 'banner_base_price', '' ),
            'banner_status'     => 'available',
            'affiliate'         => '',
            'affiliate_links'   => array(),
            'uber'              => '',
            'ticket_url'        => '',
            'poster_image_url'  => '',
            'descripcion_corta' => '',
            'descripcion_larga' => '',
        );

        $concert_data = wp_parse_args( qconciertos_agenda_recursive_sanitize_text( (array) $concert_data ), $defaults );

        if ( empty( $concert_data['title'] ) || empty( $concert_data['start'] ) ) {
            return 'skipped';
        }

        $start_timestamp = strtotime( $concert_data['start'] );
        if ( ! $start_timestamp ) {
            return 'skipped';
        }

        $unique_key = md5( $venue->ID . '|' . strtolower( sanitize_title( $concert_data['title'] ) ) . '|' . gmdate( 'c', $start_timestamp ) );
        $existing   = get_posts(
            array(
                'post_type'   => 'q_concierto',
                'post_status' => array( 'publish', 'draft' ),
                'meta_key'    => '_q_concierto_unique',
                'meta_value'  => $unique_key,
                'fields'      => 'ids',
                'numberposts' => 1,
            )
        );

        if ( empty( $existing ) ) {
            $dup = $this->detect_duplicate_concert( $venue->ID, $start_timestamp, $concert_data['title'] );
            if ( $dup ) {
                $existing = array( $dup );
            }
        }

        $uber_enabled    = qconciertos_agenda_get_option( 'uber_default_enabled', '1' ) ? '1' : '0';
        $booking_enabled = qconciertos_agenda_get_option( 'booking_default_enabled', '1' ) ? '1' : '0';

        $uber_link = $concert_data['uber'];
        if ( $uber_enabled && empty( $uber_link ) ) {
            $uber_link = qconciertos_agenda_build_uber_link( $venue->ID, $concert_data['start'] );
        }

        $booking_link = '';
        if ( $booking_enabled ) {
            $booking_link = qconciertos_agenda_build_booking_link( $venue->ID, gmdate( 'Y-m-d', $start_timestamp ) );
        }

        $affiliate_items = array();
        foreach ( (array) $concert_data['affiliate_links'] as $item ) {
            if ( empty( $item ) ) {
                continue;
            }

            if ( is_array( $item ) ) {
                $label = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
                $url   = isset( $item['url'] ) ? esc_url_raw( $item['url'] ) : '';
            } else {
                $label = sanitize_text_field( $item );
                $url   = '';
            }

            if ( ! $label && ! $url ) {
                continue;
            }

            $affiliate_items[] = array(
                'label' => $label,
                'url'   => $url,
            );
        }

        if ( empty( $affiliate_items ) && ! empty( $concert_data['affiliate'] ) ) {
            $affiliate_items[] = array(
                'label' => __( 'Entradas oficiales', 'qconciertos-agenda' ),
                'url'   => esc_url_raw( $concert_data['affiliate'] ),
            );
        }

        if ( empty( $affiliate_items ) ) {
            $global_affiliate = qconciertos_agenda_get_option( 'affiliate_link' );
            if ( $global_affiliate ) {
                $affiliate_items[] = array(
                    'label' => __( 'Compra tus entradas', 'qconciertos-agenda' ),
                    'url'   => esc_url_raw( $global_affiliate ),
                );
            }
        }

        $fecha_inicio = gmdate( 'Y-m-d', $start_timestamp );
        $hora_inicio  = gmdate( 'H:i', $start_timestamp );
        $fecha_fin    = '';
        $hora_fin     = '';

        if ( ! empty( $concert_data['end'] ) && strtotime( $concert_data['end'] ) ) {
            $end_timestamp = strtotime( $concert_data['end'] );
            $fecha_fin     = gmdate( 'Y-m-d', $end_timestamp );
            $hora_fin      = gmdate( 'H:i', $end_timestamp );
        }

        $venue_city      = get_post_meta( $venue->ID, '_q_sala_localidad', true );
        $venue_province  = get_post_meta( $venue->ID, '_q_sala_provincia', true );

        $meta_input = array(
            '_q_concierto_venue'             => $venue->ID,
            '_q_concierto_start'             => gmdate( 'Y-m-d H:i:s', $start_timestamp ),
            '_q_concierto_end'               => $fecha_fin && $hora_fin ? gmdate( 'Y-m-d H:i:s', strtotime( $fecha_fin . ' ' . $hora_fin ) ) : '',
            '_q_concierto_fecha_inicio'      => $fecha_inicio,
            '_q_concierto_hora_inicio'       => $hora_inicio,
            '_q_concierto_fecha_fin'         => $fecha_fin,
            '_q_concierto_hora_fin'          => $hora_fin,
            '_q_concierto_banner_price'      => $concert_data['banner_price'],
            '_q_concierto_banner_status'     => $concert_data['banner_status'],
            '_q_concierto_affiliate'         => esc_url_raw( $concert_data['affiliate'] ),
            '_q_concierto_affiliates'        => $affiliate_items,
            '_q_concierto_uber_link'         => $uber_link,
            '_q_concierto_uber_enabled'      => $uber_enabled,
            '_q_concierto_booking_link'      => $booking_link,
            '_q_concierto_booking_enabled'   => $booking_enabled,
            '_q_concierto_unique'            => $unique_key,
            '_q_concierto_artists'           => $concert_data['artists'],
            '_q_concierto_price_min'         => $concert_data['price_min'],
            '_q_concierto_price_max'         => $concert_data['price_max'],
            '_q_concierto_status'            => $concert_data['status'],
            '_q_concierto_estado_evento'     => $concert_data['status'],
            '_q_concierto_origin'            => $concert_data['origin'],
            '_q_concierto_ticket_url'        => esc_url_raw( $concert_data['ticket_url'] ),
            '_q_concierto_ia_source'         => 'gemini',
            '_q_concierto_ia_last_update'    => current_time( 'mysql' ),
            '_q_concierto_ciudad'            => $venue_city,
            '_q_concierto_provincia'         => $venue_province,
            '_q_concierto_descripcion_corta' => $concert_data['descripcion_corta'],
            '_q_concierto_descripcion_larga' => $concert_data['descripcion_larga'],
        );

        if ( ! empty( $existing ) ) {
            $post_id = $existing[0];
            wp_update_post(
                array(
                    'ID'           => $post_id,
                    'post_content' => wp_kses_post( $concert_data['description'] ? $concert_data['description'] : $concert_data['descripcion_larga'] ),
                    'post_excerpt' => wp_strip_all_tags( $concert_data['descripcion_corta'] ),
                    'post_title'   => sanitize_text_field( $concert_data['title'] ),
                )
            );

            foreach ( $meta_input as $key => $value ) {
                update_post_meta( $post_id, $key, $value );
            }

            $this->assign_taxonomies( $post_id, $venue->ID, $concert_data['genres'] );
            $this->logger->log( 'sync_update', sprintf( __( 'Concierto actualizado: %s', 'qconciertos-agenda' ), $concert_data['title'] ), array( 'concert_id' => $post_id ) );

            return 'updated';
        }

        $post_id = wp_insert_post(
            array(
                'post_type'    => 'q_concierto',
                'post_title'   => sanitize_text_field( $concert_data['title'] ),
                'post_content' => wp_kses_post( $concert_data['description'] ? $concert_data['description'] : $concert_data['descripcion_larga'] ),
                'post_excerpt' => wp_strip_all_tags( $concert_data['descripcion_corta'] ),
                'post_status'  => 'publish',
                'meta_input'   => $meta_input,
            )
        );

        if ( is_wp_error( $post_id ) ) {
            return 'skipped';
        }

        $this->assign_taxonomies( $post_id, $venue->ID, $concert_data['genres'] );

        if ( ! empty( $concert_data['poster_image_url'] ) ) {
            if ( ! function_exists( 'media_sideload_image' ) ) {
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
            }

            media_sideload_image( esc_url_raw( $concert_data['poster_image_url'] ), $post_id, null, 'id' );
        }

        $this->logger->log( 'sync_create', sprintf( __( 'Concierto creado: %s', 'qconciertos-agenda' ), $concert_data['title'] ), array( 'concert_id' => $post_id ) );

        return 'created';
    }

    /**
     * Detect duplicates by checking similar concerts within a one hour window.
     *
     * @param int    $venue_id Sala ID.
     * @param int    $timestamp Start timestamp.
     * @param string $title Concert title.
     * @return int Duplicate post ID or 0.
     */
    protected function detect_duplicate_concert( $venue_id, $timestamp, $title ) {
        $window_start = gmdate( 'Y-m-d H:i:s', $timestamp - HOUR_IN_SECONDS );
        $window_end   = gmdate( 'Y-m-d H:i:s', $timestamp + HOUR_IN_SECONDS );

        $existing = get_posts(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => array( 'publish', 'draft' ),
                'numberposts'    => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'   => '_q_concierto_venue',
                        'value' => $venue_id,
                    ),
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => array( $window_start, $window_end ),
                        'compare' => 'BETWEEN',
                        'type'    => 'DATETIME',
                    ),
                ),
            )
        );

        if ( empty( $existing ) ) {
            return 0;
        }

        $needle = sanitize_title( $title );
        foreach ( $existing as $post_id ) {
            $current_title = sanitize_title( get_the_title( $post_id ) );
            similar_text( $needle, $current_title, $percent );
            if ( $needle === $current_title || $percent > 80 ) {
                return (int) $post_id;
            }
        }

        return 0;
    }

    /**
     * Assign taxonomy terms to the concert.
     */
    protected function assign_taxonomies( $post_id, $venue_id, $genres ) {
        $city_terms = wp_get_post_terms( $venue_id, 'q_ciudad', array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $city_terms ) && ! empty( $city_terms ) ) {
            wp_set_post_terms( $post_id, $city_terms, 'q_ciudad', false );
        }

        if ( ! empty( $genres ) ) {
            if ( is_string( $genres ) ) {
                $genres = array_map( 'trim', explode( ',', $genres ) );
            }

            $genres = array_filter( array_map( 'sanitize_text_field', (array) $genres ) );
            if ( $genres ) {
                wp_set_post_terms( $post_id, $genres, 'q_genero_musical', false );
            }
        }
    }

    /**
     * Generate two editorial posts per day based on recent concerts.
     */
    public function generate_editorial_posts() {
        $articles_per_day = absint( qconciertos_agenda_get_option( 'articles_per_day', 2 ) );
        if ( $articles_per_day <= 0 ) {
            return;
        }

        $recent_concerts = get_posts(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => 'publish',
                'posts_per_page' => 20,
                'orderby'        => 'meta_value',
                'meta_key'       => '_q_concierto_start',
                'order'          => 'ASC',
                'meta_query'     => array(
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => gmdate( 'Y-m-d H:i:s', strtotime( '+30 days' ) ),
                        'compare' => '<=',
                        'type'    => 'DATETIME',
                    ),
                    array(
                        'key'     => '_q_concierto_ia_last_update',
                        'value'   => gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) ),
                        'compare' => '>=',
                        'type'    => 'DATETIME',
                    ),
                ),
            )
        );

        if ( empty( $recent_concerts ) ) {
            return;
        }

        $existing_today = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_key'       => '_qconciertos_generated',
                'meta_value'     => gmdate( 'Y-m-d' ),
                'date_query'     => array(
                    array(
                        'after'     => 'today',
                        'inclusive' => true,
                    ),
                ),
            )
        );

        $articles_to_create = max( 0, $articles_per_day - count( $existing_today ) );
        if ( $articles_to_create <= 0 ) {
            return;
        }

        $summaries = array();
        foreach ( $recent_concerts as $concert ) {
            $venue_id    = get_post_meta( $concert->ID, '_q_concierto_venue', true );
            $city_terms  = wp_get_post_terms( $concert->ID, 'q_ciudad', array( 'fields' => 'names' ) );
            $genre_terms = wp_get_post_terms( $concert->ID, 'q_genero_musical', array( 'fields' => 'names' ) );

            $summaries[] = array(
                'title'     => get_the_title( $concert ),
                'start'     => get_post_meta( $concert->ID, '_q_concierto_start', true ),
                'venue'     => $venue_id ? get_the_title( $venue_id ) : '',
                'city'      => ! empty( $city_terms ) ? $city_terms[0] : '',
                'genres'    => $genre_terms,
                'artists'   => get_post_meta( $concert->ID, '_q_concierto_artists', true ),
                'permalink' => get_permalink( $concert ),
            );
        }

        $category_id = qconciertos_agenda_ensure_article_category();

        for ( $i = 0; $i < $articles_to_create; $i++ ) {
            $article = $this->gemini->generate_editorial_article( $summaries );
            if ( empty( $article['title'] ) || empty( $article['content'] ) ) {
                continue;
            }

            $post_id = wp_insert_post(
                array(
                    'post_type'    => 'post',
                    'post_status'  => 'publish',
                    'post_title'   => sanitize_text_field( $article['title'] ),
                    'post_content' => wp_kses_post( $article['content'] ),
                    'post_excerpt' => ! empty( $article['excerpt'] ) ? wp_strip_all_tags( $article['excerpt'] ) : wp_trim_words( wp_strip_all_tags( $article['content'] ), 40 ),
                )
            );

            if ( is_wp_error( $post_id ) ) {
                continue;
            }

            if ( $category_id ) {
                wp_set_post_terms( $post_id, array( $category_id ), 'category', false );
            }

            if ( ! empty( $article['tags'] ) && is_array( $article['tags'] ) ) {
                wp_set_post_terms( $post_id, array_map( 'sanitize_text_field', $article['tags'] ), 'post_tag', false );
            }

            update_post_meta( $post_id, '_qconciertos_generated', gmdate( 'Y-m-d' ) );

            if ( qconciertos_agenda_get_option( 'rankmath_enable' ) ) {
                $this->apply_rank_math_meta( $post_id, $article );
            }

            $this->logger->log( 'editorial', __( 'Artículo generado automáticamente.', 'qconciertos-agenda' ), array( 'post_id' => $post_id ) );
        }
    }

    /**
     * Apply Rank Math metadata to generated posts.
     *
     * @param int   $post_id Post ID.
     * @param array $article Article payload.
     */
    protected function apply_rank_math_meta( $post_id, $article ) {
        $title_template = qconciertos_agenda_get_option( 'rankmath_title_template', '%title% | Qconciertos' );
        $description    = qconciertos_agenda_get_option( 'rankmath_description_template', '%excerpt%' );

        update_post_meta( $post_id, 'rank_math_title', str_replace( '%title%', sanitize_text_field( $article['title'] ), $title_template ) );
        update_post_meta( $post_id, 'rank_math_description', str_replace( '%excerpt%', wp_trim_words( wp_strip_all_tags( $article['content'] ), 30 ), $description ) );

        if ( ! empty( $article['focus_keyword'] ) ) {
            update_post_meta( $post_id, 'rank_math_focus_keyword', sanitize_text_field( $article['focus_keyword'] ) );
        }
    }

    /**
     * Pull the latest Google Sheets data.
     */
    public function sync_google_sheets() {
        if ( ! $this->acquire_lock( 'sheets', 10 * MINUTE_IN_SECONDS ) ) {
            return;
        }

        $summary = $this->sheets->sync();
        $this->logger->log( 'sheets_summary', __( 'Resumen diario de Google Sheets.', 'qconciertos-agenda' ), $summary );

        $this->release_lock( 'sheets' );
    }

    /**
     * Cleanup old concerts older than two months.
     */
    public function cleanup_past_concerts() {
        if ( ! $this->acquire_lock( 'cleanup', 10 * MINUTE_IN_SECONDS ) ) {
            return;
        }

        $threshold = gmdate( 'Y-m-d H:i:s', strtotime( '-2 months' ) );
        $mode      = qconciertos_agenda_get_option( 'cleanup_mode', 'archive' );

        $concerts = get_posts(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => array( 'publish', 'draft' ),
                'numberposts'    => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => $threshold,
                        'compare' => '<',
                        'type'    => 'DATETIME',
                    ),
                ),
            )
        );

        $archived = 0;
        $deleted  = 0;

        foreach ( $concerts as $post_id ) {
            if ( 'delete' === $mode ) {
                wp_trash_post( $post_id );
                $deleted++;
            } else {
                update_post_meta( $post_id, '_q_concierto_status', 'archivado' );
                update_post_meta( $post_id, '_q_concierto_estado_evento', 'archivado' );
                wp_update_post(
                    array(
                        'ID'          => $post_id,
                        'post_status' => 'draft',
                    )
                );
                $archived++;
            }
        }

        $this->logger->log( 'cleanup', __( 'Limpieza automática de conciertos antiguos.', 'qconciertos-agenda' ), array(
            'archived' => $archived,
            'deleted'  => $deleted,
        ) );

        $this->release_lock( 'cleanup' );
    }

    /**
     * Acquire a transient lock.
     *
     * @param string $key Lock identifier.
     * @param int    $ttl Lifetime.
     * @return bool
     */
    protected function acquire_lock( $key, $ttl = 300 ) {
        $lock_key = self::LOCK_PREFIX . $key;
        if ( get_transient( $lock_key ) ) {
            return false;
        }

        set_transient( $lock_key, 1, $ttl );
        return true;
    }

    /**
     * Release a transient lock.
     *
     * @param string $key Lock identifier.
     */
    protected function release_lock( $key ) {
        delete_transient( self::LOCK_PREFIX . $key );
    }
}

