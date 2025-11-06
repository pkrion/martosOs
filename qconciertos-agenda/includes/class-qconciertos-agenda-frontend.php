<?php
/**
 * Front-end functionality for QConciertos Agenda.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Frontend {

    /**
     * Init hooks.
     */
    public function init() {
        add_shortcode( 'qconciertos_mapa', array( $this, 'render_map_shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_single_assets' ) );
        add_filter( 'rank_math/frontend/description', array( $this, 'inject_dynamic_description' ), 10, 2 );
        add_filter( 'the_content', array( $this, 'append_venue_concerts' ) );
        add_action( 'wp_head', array( $this, 'output_concert_schema' ) );
        add_action( 'wp_head', array( $this, 'output_venue_schema' ) );
    }

    /**
     * Register scripts and styles.
     */
    public function register_assets() {
        wp_register_style( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
        wp_register_script( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
        wp_register_style( 'qconciertos-map', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/css/map.css', array( 'leaflet' ), QCONCIERTOS_AGENDA_VERSION );
        wp_register_style( 'qconciertos-frontend', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/css/frontend.css', array(), QCONCIERTOS_AGENDA_VERSION );
        wp_register_script( 'qconciertos-map', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/js/frontend-map.js', array( 'leaflet', 'wp-i18n' ), QCONCIERTOS_AGENDA_VERSION, true );
    }

    /**
     * Enqueue styles for single concert and venue pages.
     */
    public function enqueue_single_assets() {
        if ( is_singular( array( 'q_concierto', 'q_sala' ) ) ) {
            wp_enqueue_style( 'qconciertos-frontend' );
        }
    }

    /**
     * Render the shortcode output.
     */
    public function render_map_shortcode( $atts ) {
        $atts = shortcode_atts(
            array(
                'city' => '',
            ),
            $atts,
            'qconciertos_mapa'
        );

        wp_enqueue_style( 'qconciertos-map' );
        wp_enqueue_script( 'qconciertos-map' );

        $map_center = array(
            'lat' => qconciertos_agenda_get_option( 'map_center_lat', '40.4168' ),
            'lng' => qconciertos_agenda_get_option( 'map_center_lng', '-3.7038' ),
        );
        $map_zoom   = absint( qconciertos_agenda_get_option( 'map_zoom', 6 ) );
        $tiles      = qconciertos_agenda_get_option( 'tiles_provider', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png' );

        wp_localize_script(
            'qconciertos-map',
            'qconciertosAgendaData',
            array(
                'endpoint' => esc_url( rest_url( 'qconciertos/v1/concerts' ) ),
                'city'     => sanitize_text_field( $atts['city'] ),
                'strings'  => array(
                    'noResults' => __( 'No hay conciertos próximos para esta búsqueda.', 'qconciertos-agenda' ),
                    'loadError' => __( 'No se ha podido cargar la agenda.', 'qconciertos-agenda' ),
                    'tickets'   => __( 'Entradas', 'qconciertos-agenda' ),
                    'uber'      => __( 'Ir con Uber', 'qconciertos-agenda' ),
                    'booking'   => __( 'Dónde dormir', 'qconciertos-agenda' ),
                    'details'   => __( 'Ver detalles', 'qconciertos-agenda' ),
                    'price'     => __( 'Precio', 'qconciertos-agenda' ),
                ),
                'map'      => array(
                    'center' => $map_center,
                    'zoom'   => $map_zoom ? $map_zoom : 6,
                    'tiles'  => $tiles,
                ),
                'filters'  => array(
                    'status' => array(
                        ''            => __( 'Todos', 'qconciertos-agenda' ),
                        'pendiente'   => __( 'Pendiente', 'qconciertos-agenda' ),
                        'confirmado'  => __( 'Confirmado', 'qconciertos-agenda' ),
                        'cancelado'   => __( 'Cancelado', 'qconciertos-agenda' ),
                        'finalizado'  => __( 'Finalizado', 'qconciertos-agenda' ),
                    ),
                    'banner' => array(
                        ''          => __( 'Todos', 'qconciertos-agenda' ),
                        'available' => __( 'Disponible', 'qconciertos-agenda' ),
                        'reserved'  => __( 'Reservado', 'qconciertos-agenda' ),
                        'sold'      => __( 'Vendido', 'qconciertos-agenda' ),
                    ),
                ),
            )
        );

        ob_start();
        ?>
        <div class="qconciertos-mapa" data-city="<?php echo esc_attr( $atts['city'] ); ?>">
            <div class="qconciertos-mapa__filters">
                <div class="qconciertos-mapa__field">
                    <label for="qconciertos-mapa-city"><?php esc_html_e( 'Ciudad', 'qconciertos-agenda' ); ?></label>
                    <input type="text" id="qconciertos-mapa-city" class="qconciertos-mapa__city" placeholder="<?php esc_attr_e( 'Introduce una ciudad', 'qconciertos-agenda' ); ?>" value="<?php echo esc_attr( $atts['city'] ); ?>" />
                </div>
                <div class="qconciertos-mapa__field">
                    <label for="qconciertos-mapa-from"><?php esc_html_e( 'Fecha desde', 'qconciertos-agenda' ); ?></label>
                    <input type="date" id="qconciertos-mapa-from" class="qconciertos-mapa__date-from" />
                </div>
                <div class="qconciertos-mapa__field">
                    <label for="qconciertos-mapa-to"><?php esc_html_e( 'Fecha hasta', 'qconciertos-agenda' ); ?></label>
                    <input type="date" id="qconciertos-mapa-to" class="qconciertos-mapa__date-to" />
                </div>
                <div class="qconciertos-mapa__field">
                    <label for="qconciertos-mapa-genre"><?php esc_html_e( 'Género', 'qconciertos-agenda' ); ?></label>
                    <input type="text" id="qconciertos-mapa-genre" class="qconciertos-mapa__genre" placeholder="<?php esc_attr_e( 'rock, indie...', 'qconciertos-agenda' ); ?>" />
                </div>
                <div class="qconciertos-mapa__field">
                    <label for="qconciertos-mapa-status"><?php esc_html_e( 'Estado', 'qconciertos-agenda' ); ?></label>
                    <select id="qconciertos-mapa-status" class="qconciertos-mapa__status"></select>
                </div>
                <div class="qconciertos-mapa__field">
                    <label for="qconciertos-mapa-banner"><?php esc_html_e( 'Banner', 'qconciertos-agenda' ); ?></label>
                    <select id="qconciertos-mapa-banner" class="qconciertos-mapa__banner"></select>
                </div>
            </div>
            <div class="qconciertos-mapa__map" id="qconciertos-mapa-leaflet"></div>
            <div class="qconciertos-mapa__list"></div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Improve SEO description dynamically with next concert in loop.
     */
    public function inject_dynamic_description( $description, $context ) {
        if ( ! is_singular( 'q_concierto' ) ) {
            return $description;
        }

        $start = get_post_meta( get_the_ID(), '_q_concierto_start', true );
        if ( $start ) {
            $description = sprintf(
                /* translators: 1: date, 2: site name */
                __( 'Descubre este concierto el %1$s en %2$s y reserva tu banner o transporte.', 'qconciertos-agenda' ),
                date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) ),
                get_bloginfo( 'name' )
            );
        }

        return $description;
    }

    /**
     * Append upcoming concerts to venue content.
     */
    public function append_venue_concerts( $content ) {
        if ( ! is_singular( 'q_sala' ) || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }

        $query = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'posts_per_page' => 6,
                'post_status'    => 'publish',
                'meta_query'     => array(
                    array(
                        'key'     => '_q_concierto_venue',
                        'value'   => get_the_ID(),
                    ),
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => current_time( 'mysql' ),
                        'compare' => '>=',
                        'type'    => 'DATETIME',
                    ),
                ),
                'orderby'        => 'meta_value',
                'meta_key'       => '_q_concierto_start',
                'order'          => 'ASC',
            )
        );

        if ( ! $query->have_posts() ) {
            return $content;
        }

        ob_start();
        ?>
        <section class="qconciertos-venue-events">
            <h2><?php esc_html_e( 'Próximos conciertos en esta sala', 'qconciertos-agenda' ); ?></h2>
            <ul class="qconciertos-venue-events__list">
                <?php
                while ( $query->have_posts() ) {
                    $query->the_post();
                    $start            = get_post_meta( get_the_ID(), '_q_concierto_start', true );
                    $banner           = get_post_meta( get_the_ID(), '_q_concierto_banner_status', true );
                    $uber_enabled     = get_post_meta( get_the_ID(), '_q_concierto_uber_enabled', true );
                    $uber_link        = get_post_meta( get_the_ID(), '_q_concierto_uber_link', true );
                    $booking_enabled  = get_post_meta( get_the_ID(), '_q_concierto_booking_enabled', true );
                    $booking_link     = get_post_meta( get_the_ID(), '_q_concierto_booking_link', true );
                    ?>
                    <li class="qconciertos-venue-events__item">
                        <a class="qconciertos-venue-events__link" href="<?php the_permalink(); ?>">
                            <span class="qconciertos-venue-events__title"><?php the_title(); ?></span>
                            <?php if ( $start ) : ?>
                                <time class="qconciertos-venue-events__date" datetime="<?php echo esc_attr( gmdate( 'c', strtotime( $start ) ) ); ?>">
                                    <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) ) ); ?>
                                </time>
                            <?php endif; ?>
                        </a>
                        <div class="qconciertos-venue-events__meta">
                            <?php if ( $banner ) : ?>
                                <span class="qconciertos-venue-events__badge qconciertos-venue-events__badge--<?php echo esc_attr( $banner ); ?>">
                                    <?php echo esc_html( ucfirst( $banner ) ); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ( '1' === $uber_enabled && $uber_link ) : ?>
                                <a class="qconciertos-venue-events__uber" href="<?php echo esc_url( $uber_link ); ?>" target="_blank" rel="nofollow sponsored">
                                    <?php esc_html_e( 'Ir con Uber', 'qconciertos-agenda' ); ?>
                                </a>
                            <?php endif; ?>
                            <?php if ( '1' === $booking_enabled && $booking_link ) : ?>
                                <a class="qconciertos-venue-events__booking" href="<?php echo esc_url( $booking_link ); ?>" target="_blank" rel="nofollow sponsored">
                                    <?php esc_html_e( 'Dónde dormir', 'qconciertos-agenda' ); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </li>
                    <?php
                }
                wp_reset_postdata();
                ?>
            </ul>
        </section>
        <?php
        $content .= ob_get_clean();

        return $content;
    }

    /**
     * Output JSON-LD schema for concert single pages.
     */
    public function output_concert_schema() {
        if ( ! is_singular( 'q_concierto' ) ) {
            return;
        }

        $post_id    = get_the_ID();
        $start      = get_post_meta( $post_id, '_q_concierto_start', true );
        $end        = get_post_meta( $post_id, '_q_concierto_end', true );
        $venue_id   = get_post_meta( $post_id, '_q_concierto_venue', true );
        $artists    = get_post_meta( $post_id, '_q_concierto_artists', true );
        $status     = get_post_meta( $post_id, '_q_concierto_status', true );
        $ticket_url = get_post_meta( $post_id, '_q_concierto_ticket_url', true );
        $price_min  = get_post_meta( $post_id, '_q_concierto_price_min', true );
        $price_max  = get_post_meta( $post_id, '_q_concierto_price_max', true );
        $affiliates = get_post_meta( $post_id, '_q_concierto_affiliates', true );
        $banner     = get_post_meta( $post_id, '_q_concierto_banner_status', true );
        $uber_enabled  = get_post_meta( $post_id, '_q_concierto_uber_enabled', true );
        $uber_link     = get_post_meta( $post_id, '_q_concierto_uber_link', true );
        $booking_enabled = get_post_meta( $post_id, '_q_concierto_booking_enabled', true );
        $booking_link    = get_post_meta( $post_id, '_q_concierto_booking_link', true );

        $status_map = array(
            'cancelado' => 'https://schema.org/EventCancelled',
            'finalizado'=> 'https://schema.org/EventCompleted',
            'confirmado'=> 'https://schema.org/EventScheduled',
            'pendiente' => 'https://schema.org/EventScheduled',
        );

        $performers = array();
        if ( $artists ) {
            foreach ( array_map( 'trim', explode( ',', $artists ) ) as $artist_name ) {
                if ( $artist_name ) {
                    $performers[] = array(
                        '@type' => 'MusicGroup',
                        'name'  => $artist_name,
                    );
                }
            }
        }

        $location = array();
        if ( $venue_id ) {
            $location = array(
                '@type'   => 'MusicVenue',
                'name'    => get_the_title( $venue_id ),
                'url'     => get_permalink( $venue_id ),
                'address' => array(
                    '@type'           => 'PostalAddress',
                    'addressLocality' => get_post_meta( $venue_id, '_q_sala_localidad', true ),
                    'addressRegion'   => get_post_meta( $venue_id, '_q_sala_provincia', true ),
                    'postalCode'      => get_post_meta( $venue_id, '_q_sala_codigo_postal', true ),
                    'streetAddress'   => get_post_meta( $venue_id, '_q_sala_direccion', true ),
                ),
            );

            $lat = get_post_meta( $venue_id, '_q_sala_lat', true );
            $lng = get_post_meta( $venue_id, '_q_sala_lng', true );

            if ( $lat && $lng ) {
                $location['geo'] = array(
                    '@type'     => 'GeoCoordinates',
                    'latitude'  => $lat,
                    'longitude' => $lng,
                );
            }

            $phone = get_post_meta( $venue_id, '_q_sala_telefono', true );
            if ( $phone ) {
                $location['telephone'] = $phone;
            }

            $web = get_post_meta( $venue_id, '_q_sala_web', true );
            if ( $web ) {
                $location['sameAs'][] = esc_url( $web );
            }

            $socials = array(
                get_post_meta( $venue_id, '_q_sala_facebook', true ),
                get_post_meta( $venue_id, '_q_sala_instagram', true ),
                get_post_meta( $venue_id, '_q_sala_tiktok', true ),
            );
            $socials = array_filter( array_map( 'esc_url', $socials ) );
            if ( $socials ) {
                $location['sameAs'] = isset( $location['sameAs'] ) ? array_merge( $location['sameAs'], $socials ) : $socials;
            }
        }

        $offers = array();
        $currency = qconciertos_agenda_get_option( 'currency', 'EUR' );

        if ( $ticket_url ) {
            $offer = array(
                '@type'         => 'Offer',
                'url'           => esc_url( $ticket_url ),
                'priceCurrency' => $currency,
                'availability'  => 'https://schema.org/InStock',
            );

            if ( $price_min || $price_max ) {
                $offer['price'] = $price_min ? $price_min : $price_max;
            }

            $offers[] = $offer;
        }

        if ( is_array( $affiliates ) ) {
            foreach ( $affiliates as $item ) {
                if ( empty( $item['url'] ) ) {
                    continue;
                }

                $offers[] = array(
                    '@type'         => 'Offer',
                    'url'           => esc_url( $item['url'] ),
                    'name'          => isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : __( 'Entradas', 'qconciertos-agenda' ),
                    'priceCurrency' => $currency,
                    'availability'  => 'https://schema.org/LimitedAvailability',
                );
            }
        }

        $potential_actions = array();
        if ( function_exists( 'wc_get_cart_url' ) ) {
            $product_id = get_post_meta( $post_id, '_qconciertos_banner_product', true );
            if ( $product_id ) {
                $potential_actions[] = array(
                    '@type' => 'ReserveAction',
                    'name'  => __( 'Comprar banner', 'qconciertos-agenda' ),
                    'target'=> array(
                        '@type'       => 'EntryPoint',
                        'urlTemplate' => esc_url( add_query_arg( 'add-to-cart', $product_id, wc_get_cart_url() ) ),
                    ),
                );
            }
        }

        if ( '1' === $uber_enabled && $uber_link ) {
            $potential_actions[] = array(
                '@type' => 'TravelAction',
                'name'  => __( 'Ir con Uber al concierto', 'qconciertos-agenda' ),
                'target'=> array(
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => esc_url( $uber_link ),
                ),
            );
        }

        if ( '1' === $booking_enabled && $booking_link ) {
            $potential_actions[] = array(
                '@type' => 'PlanAction',
                'name'  => __( 'Reserva alojamiento cercano', 'qconciertos-agenda' ),
                'target'=> array(
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => esc_url( $booking_link ),
                ),
            );
        }

        $schema = array(
            '@context'        => 'https://schema.org',
            '@type'           => 'MusicEvent',
            'name'            => get_the_title( $post_id ),
            'startDate'       => $start ? gmdate( 'c', strtotime( $start ) ) : '',
            'endDate'         => $end ? gmdate( 'c', strtotime( $end ) ) : '',
            'eventStatus'     => isset( $status_map[ $status ] ) ? $status_map[ $status ] : 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location'        => $location,
            'image'           => get_the_post_thumbnail_url( $post_id, 'large' ),
            'description'     => wp_strip_all_tags( get_the_excerpt( $post_id ) ),
            'performer'       => $performers,
            'offers'          => $offers,
            'potentialAction' => $potential_actions,
        );

        $schema = array_filter( $schema );
        if ( empty( $schema['offers'] ) ) {
            unset( $schema['offers'] );
        }
        if ( empty( $schema['performer'] ) ) {
            unset( $schema['performer'] );
        }
        if ( empty( $schema['potentialAction'] ) ) {
            unset( $schema['potentialAction'] );
        }

        echo '<script type="application/ld+json">' . wp_json_encode( $schema ) . '</script>';
    }

    /**
     * Output JSON-LD schema for venue pages.
     */
    public function output_venue_schema() {
        if ( ! is_singular( 'q_sala' ) ) {
            return;
        }

        $post_id = get_the_ID();
        $lat     = get_post_meta( $post_id, '_q_sala_lat', true );
        $lng     = get_post_meta( $post_id, '_q_sala_lng', true );

        $schema = array(
            '@context' => 'https://schema.org',
            '@type'    => 'MusicVenue',
            'name'     => get_the_title( $post_id ),
            'url'      => get_permalink( $post_id ),
            'description' => wp_strip_all_tags( get_the_excerpt( $post_id ) ),
            'address'  => array(
                '@type'           => 'PostalAddress',
                'addressLocality' => get_post_meta( $post_id, '_q_sala_localidad', true ),
                'addressRegion'   => get_post_meta( $post_id, '_q_sala_provincia', true ),
                'postalCode'      => get_post_meta( $post_id, '_q_sala_codigo_postal', true ),
                'streetAddress'   => get_post_meta( $post_id, '_q_sala_direccion', true ),
            ),
        );

        if ( $lat && $lng ) {
            $schema['geo'] = array(
                '@type'     => 'GeoCoordinates',
                'latitude'  => $lat,
                'longitude' => $lng,
            );
        }

        $phone = get_post_meta( $post_id, '_q_sala_telefono', true );
        if ( $phone ) {
            $schema['telephone'] = $phone;
        }

        $web = get_post_meta( $post_id, '_q_sala_web', true );
        if ( $web ) {
            $schema['url'] = esc_url( $web );
        }

        $same_as = array_filter(
            array_map(
                'esc_url',
                array(
                    $web,
                    get_post_meta( $post_id, '_q_sala_facebook', true ),
                    get_post_meta( $post_id, '_q_sala_instagram', true ),
                    get_post_meta( $post_id, '_q_sala_tiktok', true ),
                )
            )
        );

        if ( $same_as ) {
            $schema['sameAs'] = array_values( array_unique( $same_as ) );
        }

        $upcoming = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'posts_per_page' => 5,
                'post_status'    => 'publish',
                'meta_query'     => array(
                    array(
                        'key'   => '_q_concierto_venue',
                        'value' => $post_id,
                    ),
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => current_time( 'mysql' ),
                        'compare' => '>=',
                        'type'    => 'DATETIME',
                    ),
                ),
                'orderby'        => 'meta_value',
                'meta_key'       => '_q_concierto_start',
                'order'          => 'ASC',
            )
        );

        if ( $upcoming->have_posts() ) {
            $schema['event'] = array();
            while ( $upcoming->have_posts() ) {
                $upcoming->the_post();
                $start = get_post_meta( get_the_ID(), '_q_concierto_start', true );
                $schema['event'][] = array(
                    '@type'    => 'MusicEvent',
                    'name'     => get_the_title(),
                    'startDate'=> $start ? gmdate( 'c', strtotime( $start ) ) : '',
                    'url'      => get_permalink(),
                );
            }
        }

        wp_reset_postdata();

        echo '<script type="application/ld+json">' . wp_json_encode( array_filter( $schema ) ) . '</script>';
    }
}
