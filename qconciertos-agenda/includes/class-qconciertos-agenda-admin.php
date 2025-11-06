<?php
/**
 * Admin functionality.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Admin {

    /**
     * Gemini client.
     *
     * @var Qconciertos_Agenda_Gemini_Client
     */
    protected $gemini;

    /**
     * Constructor.
     *
     * @param Qconciertos_Agenda_Gemini_Client $gemini Gemini client.
     */
    public function __construct( Qconciertos_Agenda_Gemini_Client $gemini ) {
        $this->gemini = $gemini;
    }

    /**
     * Register hooks.
     */
    public function init() {
        add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
        add_action( 'save_post_qconciertos_venue', array( $this, 'save_venue_meta' ), 10, 2 );
        add_action( 'save_post_qconciertos_concert', array( $this, 'save_concert_meta' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
    }

    /**
     * Enqueue admin scripts.
     */
    public function enqueue_assets( $hook ) {
        if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
            wp_enqueue_style( 'qconciertos-admin', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/css/admin.css', array(), QCONCIERTOS_AGENDA_VERSION );
            wp_enqueue_script( 'qconciertos-admin', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), QCONCIERTOS_AGENDA_VERSION, true );
        }
    }

    /**
     * Register the settings page.
     */
    public function register_settings_page() {
        add_menu_page(
            __( 'QConciertos IA', 'qconciertos-agenda' ),
            __( 'QConciertos IA', 'qconciertos-agenda' ),
            'manage_options',
            'qconciertos-agenda-settings',
            array( $this, 'render_settings_page' ),
            'dashicons-playlist-audio'
        );
    }

    /**
     * Register settings for the plugin.
     */
    public function register_settings() {
        register_setting( 'qconciertos_agenda_settings', 'qconciertos_agenda_settings', array( $this, 'sanitize_settings' ) );

        add_settings_section(
            'qconciertos_agenda_api_section',
            __( 'Configuración de Gemini', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-settings'
        );

        add_settings_field(
            'gemini_api_key',
            __( 'API Key de Gemini', 'qconciertos-agenda' ),
            array( $this, 'render_text_field' ),
            'qconciertos-agenda-settings',
            'qconciertos_agenda_api_section',
            array(
                'label_for' => 'gemini_api_key',
                'type'      => 'password',
            )
        );

        add_settings_field(
            'uber_referral',
            __( 'Enlace de referido Uber', 'qconciertos-agenda' ),
            array( $this, 'render_text_field' ),
            'qconciertos-agenda-settings',
            'qconciertos_agenda_api_section',
            array(
                'label_for' => 'uber_referral',
                'type'      => 'url',
            )
        );

        add_settings_field(
            'affiliate_link',
            __( 'Enlace de afiliado general', 'qconciertos-agenda' ),
            array( $this, 'render_text_field' ),
            'qconciertos-agenda-settings',
            'qconciertos_agenda_api_section',
            array(
                'label_for' => 'affiliate_link',
                'type'      => 'url',
            )
        );
    }

    /**
     * Sanitize settings.
     */
    public function sanitize_settings( $settings ) {
        $settings = qconciertos_agenda_recursive_sanitize_text( $settings );
        return $settings;
    }

    /**
     * Render settings page.
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Automatización QConciertos', 'qconciertos-agenda' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'qconciertos_agenda_settings' );
                do_settings_sections( 'qconciertos-agenda-settings' );
                submit_button();
                ?>
            </form>
            <hr />
            <h2><?php esc_html_e( 'Sincronización manual', 'qconciertos-agenda' ); ?></h2>
            <p><?php esc_html_e( 'Lanza una actualización inmediata de salas y conciertos usando Gemini.', 'qconciertos-agenda' ); ?></p>
            <form method="post">
                <?php wp_nonce_field( 'qconciertos_manual_sync', 'qconciertos_manual_sync_nonce' ); ?>
                <input type="hidden" name="qconciertos_manual_sync" value="1" />
                <?php submit_button( __( 'Ejecutar sincronización', 'qconciertos-agenda' ), 'secondary', 'qconciertos_manual_sync_button', false ); ?>
            </form>
        </div>
        <?php

        if ( isset( $_POST['qconciertos_manual_sync'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qconciertos_manual_sync_nonce'] ) ), 'qconciertos_manual_sync' ) ) {
            $this->process_manual_sync();
        }
    }

    /**
     * Render a text field for settings.
     */
    public function render_text_field( $args ) {
        $value = qconciertos_agenda_get_option( $args['label_for'] );
        printf(
            '<input type="%1$s" id="%2$s" name="qconciertos_agenda_settings[%2$s]" value="%3$s" class="regular-text" />',
            esc_attr( isset( $args['type'] ) ? $args['type'] : 'text' ),
            esc_attr( $args['label_for'] ),
            esc_attr( $value )
        );
    }

    /**
     * Process manual sync.
     */
    protected function process_manual_sync() {
        $sync = new Qconciertos_Agenda_Cron( $this->gemini );
        $sync->run_full_sync();
        add_settings_error( 'qconciertos_manual_sync', 'qconciertos_manual_sync', __( 'Sincronización completada.', 'qconciertos-agenda' ), 'updated' );
        settings_errors( 'qconciertos_manual_sync' );
    }

    /**
     * Register meta boxes for venue and concerts.
     */
    public function register_meta_boxes() {
        add_meta_box( 'qconciertos_venue_details', __( 'Detalles de la sala', 'qconciertos-agenda' ), array( $this, 'render_venue_meta_box' ), 'qconciertos_venue', 'normal', 'default' );
        add_meta_box( 'qconciertos_concert_details', __( 'Detalles del concierto', 'qconciertos-agenda' ), array( $this, 'render_concert_meta_box' ), 'qconciertos_concert', 'normal', 'default' );
    }

    /**
     * Render venue meta box.
     */
    public function render_venue_meta_box( $post ) {
        wp_nonce_field( 'qconciertos_save_venue', 'qconciertos_venue_nonce' );

        $fields = array(
            'localidad'    => __( 'Localidad', 'qconciertos-agenda' ),
            'provincia'    => __( 'Provincia', 'qconciertos-agenda' ),
            'codigo_postal'=> __( 'Código postal', 'qconciertos-agenda' ),
            'coordenada_1' => __( 'Coordenada 1 (latitud)', 'qconciertos-agenda' ),
            'coordenada_2' => __( 'Coordenada 2 (longitud)', 'qconciertos-agenda' ),
            'telefono'     => __( 'Teléfono', 'qconciertos-agenda' ),
            'web'          => __( 'Web', 'qconciertos-agenda' ),
            'correo'       => __( 'Correo electrónico', 'qconciertos-agenda' ),
            'facebook'     => __( 'Facebook', 'qconciertos-agenda' ),
            'instagram'    => __( 'Instagram', 'qconciertos-agenda' ),
            'tiktok'       => __( 'TikTok', 'qconciertos-agenda' ),
        );
        ?>
        <table class="form-table qconciertos-meta">
            <tbody>
            <?php foreach ( $fields as $key => $label ) :
                $value = get_post_meta( $post->ID, '_qconciertos_venue_' . $key, true );
                $type  = in_array( $key, array( 'correo' ), true ) ? 'email' : ( in_array( $key, array( 'web', 'facebook', 'instagram', 'tiktok' ), true ) ? 'url' : 'text' );
                ?>
                <tr>
                    <th scope="row"><label for="qconciertos_venue_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
                    <td>
                        <input type="<?php echo esc_attr( $type ); ?>" class="regular-text" name="qconciertos_venue[<?php echo esc_attr( $key ); ?>]" id="qconciertos_venue_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render concert meta box.
     */
    public function render_concert_meta_box( $post ) {
        wp_nonce_field( 'qconciertos_save_concert', 'qconciertos_concert_nonce' );

        $venue_id     = get_post_meta( $post->ID, '_qconciertos_concert_venue', true );
        $start_date   = get_post_meta( $post->ID, '_qconciertos_concert_start', true );
        $end_date     = get_post_meta( $post->ID, '_qconciertos_concert_end', true );
        $banner_price = get_post_meta( $post->ID, '_qconciertos_concert_banner_price', true );
        $affiliate    = get_post_meta( $post->ID, '_qconciertos_concert_affiliate', true );
        $uber_link    = get_post_meta( $post->ID, '_qconciertos_concert_uber', true );
        ?>
        <table class="form-table qconciertos-meta">
            <tbody>
            <tr>
                <th scope="row"><label for="qconciertos_concert_venue"><?php esc_html_e( 'Sala', 'qconciertos-agenda' ); ?></label></th>
                <td>
                    <?php
                    $venues = get_posts(
                        array(
                            'post_type'      => 'qconciertos_venue',
                            'post_status'    => 'publish',
                            'posts_per_page' => -1,
                            'orderby'        => 'title',
                            'order'          => 'ASC',
                        )
                    );
                    ?>
                    <select name="qconciertos_concert[venue]" id="qconciertos_concert_venue" class="regular-text">
                        <option value=""><?php esc_html_e( 'Selecciona una sala', 'qconciertos-agenda' ); ?></option>
                        <?php foreach ( $venues as $venue_post ) : ?>
                            <option value="<?php echo esc_attr( $venue_post->ID ); ?>" <?php selected( $venue_id, $venue_post->ID ); ?>><?php echo esc_html( get_the_title( $venue_post ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="qconciertos_concert_start"><?php esc_html_e( 'Fecha y hora de inicio', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="datetime-local" name="qconciertos_concert[start]" id="qconciertos_concert_start" value="<?php echo esc_attr( $start_date ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="qconciertos_concert_end"><?php esc_html_e( 'Fecha y hora de fin', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="datetime-local" name="qconciertos_concert[end]" id="qconciertos_concert_end" value="<?php echo esc_attr( $end_date ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="qconciertos_concert_banner_price"><?php esc_html_e( 'Precio del banner (WooCommerce)', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="number" step="0.01" name="qconciertos_concert[banner_price]" id="qconciertos_concert_banner_price" value="<?php echo esc_attr( $banner_price ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="qconciertos_concert_affiliate"><?php esc_html_e( 'Enlace de afiliado específico', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="url" name="qconciertos_concert[affiliate]" id="qconciertos_concert_affiliate" value="<?php echo esc_attr( $affiliate ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="qconciertos_concert_uber"><?php esc_html_e( 'Enlace Uber personalizado', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="url" name="qconciertos_concert[uber]" id="qconciertos_concert_uber" value="<?php echo esc_attr( $uber_link ); ?>" class="regular-text" /></td>
            </tr>
            </tbody>
        </table>
        <?php
    }

    /**
     * Save venue metadata.
     */
    public function save_venue_meta( $post_id, $post ) {
        if ( ! isset( $_POST['qconciertos_venue_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qconciertos_venue_nonce'] ) ), 'qconciertos_save_venue' ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $data = isset( $_POST['qconciertos_venue'] ) ? (array) wp_unslash( $_POST['qconciertos_venue'] ) : array();
        $data = qconciertos_agenda_recursive_sanitize_text( $data );

        foreach ( $data as $key => $value ) {
            if ( 'telefono' === $key ) {
                $value = qconciertos_agenda_normalise_phone( $value );
            }
            update_post_meta( $post_id, '_qconciertos_venue_' . $key, $value );
        }
    }

    /**
     * Save concert metadata.
     */
    public function save_concert_meta( $post_id, $post ) {
        if ( ! isset( $_POST['qconciertos_concert_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qconciertos_concert_nonce'] ) ), 'qconciertos_save_concert' ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $data = isset( $_POST['qconciertos_concert'] ) ? (array) wp_unslash( $_POST['qconciertos_concert'] ) : array();
        $data = qconciertos_agenda_recursive_sanitize_text( $data );

        $meta_keys = array(
            'venue'        => '',
            'start'        => '',
            'end'          => '',
            'banner_price' => '',
            'affiliate'    => '',
            'uber'         => '',
        );

        foreach ( $meta_keys as $key => $default ) {
            $value = isset( $data[ $key ] ) ? $data[ $key ] : $default;
            update_post_meta( $post_id, '_qconciertos_concert_' . $key, $value );
        }

        // Update the unique key used to detect duplicates.
        if ( ! empty( $data['venue'] ) && ! empty( $data['start'] ) ) {
            update_post_meta( $post_id, '_qconciertos_concert_unique', qconciertos_agenda_build_concert_key( $data['venue'], $data['start'] ) );
        }
    }
}
