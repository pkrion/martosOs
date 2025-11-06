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
        add_filter( 'rank_math/frontend/description', array( $this, 'inject_dynamic_description' ), 10, 2 );
    }

    /**
     * Register scripts and styles.
     */
    public function register_assets() {
        wp_register_style( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
        wp_register_script( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
        wp_register_style( 'qconciertos-map', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/css/map.css', array( 'leaflet' ), QCONCIERTOS_AGENDA_VERSION );
        wp_register_script( 'qconciertos-map', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/js/frontend-map.js', array( 'leaflet', 'wp-i18n' ), QCONCIERTOS_AGENDA_VERSION, true );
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

        wp_localize_script(
            'qconciertos-map',
            'qconciertosAgendaData',
            array(
                'endpoint' => esc_url( rest_url( 'qconciertos/v1/concerts' ) ),
                'city'     => sanitize_text_field( $atts['city'] ),
                'strings'  => array(
                    'noResults' => __( 'No hay conciertos próximos para esta búsqueda.', 'qconciertos-agenda' ),
                    'loadError' => __( 'No se ha podido cargar la agenda.', 'qconciertos-agenda' ),
                ),
            )
        );

        ob_start();
        ?>
        <div class="qconciertos-mapa" data-city="<?php echo esc_attr( $atts['city'] ); ?>">
            <div class="qconciertos-mapa__filters">
                <label>
                    <?php esc_html_e( 'Ciudad', 'qconciertos-agenda' ); ?>
                    <input type="text" class="qconciertos-mapa__city" placeholder="<?php esc_attr_e( 'Introduce una ciudad', 'qconciertos-agenda' ); ?>" value="<?php echo esc_attr( $atts['city'] ); ?>" />
                </label>
                <label>
                    <?php esc_html_e( 'Fecha desde', 'qconciertos-agenda' ); ?>
                    <input type="date" class="qconciertos-mapa__date" />
                </label>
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
        if ( ! is_singular( 'qconciertos_concert' ) ) {
            return $description;
        }

        $start = get_post_meta( get_the_ID(), '_qconciertos_concert_start', true );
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
}
