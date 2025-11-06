<?php
/**
 * Admin functionality for QConciertos Agenda.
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
     * Logger helper.
     *
     * @var Qconciertos_Agenda_Logger
     */
    protected $logger;

    /**
     * Sheets helper.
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
     * Register hooks.
     */
    public function init() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_post_qconciertos_manual_sync', array( $this, 'handle_manual_sync' ) );
        add_action( 'admin_post_qconciertos_clear_logs', array( $this, 'handle_clear_logs' ) );
        add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
        add_action( 'save_post_q_sala', array( $this, 'save_venue_meta' ), 10, 2 );
        add_action( 'save_post_q_concierto', array( $this, 'save_concert_meta' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'manage_q_sala_posts_columns', array( $this, 'add_venue_columns' ) );
        add_action( 'manage_q_sala_posts_custom_column', array( $this, 'render_venue_column' ), 10, 2 );
        add_filter( 'manage_q_concierto_posts_columns', array( $this, 'add_concert_columns' ) );
        add_action( 'manage_q_concierto_posts_custom_column', array( $this, 'render_concert_column' ), 10, 2 );
        add_filter( 'post_row_actions', array( $this, 'add_venue_row_actions' ), 10, 2 );
    }
    /**
     * Load admin assets.
     */
    public function enqueue_assets( $hook ) {
        $is_plugin_screen = strpos( $hook, 'qconciertos-agenda' ) !== false;
        $is_post_screen   = in_array( $hook, array( 'post.php', 'post-new.php' ), true );

        if ( ! $is_plugin_screen && ! $is_post_screen ) {
            return;
        }

        wp_enqueue_style( 'qconciertos-admin', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/css/admin.css', array(), QCONCIERTOS_AGENDA_VERSION );
        wp_enqueue_script( 'qconciertos-admin', QCONCIERTOS_AGENDA_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), QCONCIERTOS_AGENDA_VERSION, true );
    }

    /**
     * Register main admin menu and submenus.
     */
    public function register_menu() {
        add_menu_page(
            __( 'QConciertos AI', 'qconciertos-agenda' ),
            __( 'QConciertos AI', 'qconciertos-agenda' ),
            'manage_options',
            'qconciertos-agenda-dashboard',
            array( $this, 'render_dashboard_page' ),
            'dashicons-playlist-audio'
        );

        add_submenu_page(
            'qconciertos-agenda-dashboard',
            __( 'Dashboard', 'qconciertos-agenda' ),
            __( 'Dashboard', 'qconciertos-agenda' ),
            'manage_options',
            'qconciertos-agenda-dashboard',
            array( $this, 'render_dashboard_page' )
        );

        add_submenu_page(
            'qconciertos-agenda-dashboard',
            __( 'Salas', 'qconciertos-agenda' ),
            __( 'Salas', 'qconciertos-agenda' ),
            'edit_posts',
            'edit.php?post_type=q_sala'
        );

        add_submenu_page(
            'qconciertos-agenda-dashboard',
            __( 'Conciertos', 'qconciertos-agenda' ),
            __( 'Conciertos', 'qconciertos-agenda' ),
            'edit_posts',
            'edit.php?post_type=q_concierto'
        );

        add_submenu_page(
            'qconciertos-agenda-dashboard',
            __( 'IA & Automatización', 'qconciertos-agenda' ),
            __( 'IA & Automatización', 'qconciertos-agenda' ),
            'manage_options',
            'qconciertos-agenda-automation',
            array( $this, 'render_automation_page' )
        );

        add_submenu_page(
            'qconciertos-agenda-dashboard',
            __( 'Ajustes', 'qconciertos-agenda' ),
            __( 'Ajustes', 'qconciertos-agenda' ),
            'manage_options',
            'qconciertos-agenda-settings',
            array( $this, 'render_settings_page' )
        );

        add_submenu_page(
            'qconciertos-agenda-dashboard',
            __( 'Logs', 'qconciertos-agenda' ),
            __( 'Logs', 'qconciertos-agenda' ),
            'manage_options',
            'qconciertos-agenda-logs',
            array( $this, 'render_logs_page' )
        );
    }
    /**
     * Register settings for the plugin.
     */
    public function register_settings() {
        register_setting( 'qconciertos_agenda_settings', 'qconciertos_agenda_settings', array( $this, 'sanitize_settings' ) );

        add_settings_section(
            'qconciertos_agenda_gemini',
            __( 'Automatización con Gemini', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-automation'
        );

        $this->add_settings_field( 'gemini_api_key', __( 'API Key de Gemini', 'qconciertos-agenda' ), 'password', 'qconciertos-agenda-automation', array(
            'description' => __( 'Clave privada para acceder a Gemini. Se almacena cifrada en la base de datos.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_gemini',
        ) );
        $this->add_settings_field( 'sync_frequency', __( 'Frecuencia de sincronización', 'qconciertos-agenda' ), 'select', 'qconciertos-agenda-automation', array(
            'options'     => array(
                'daily'  => __( 'Diaria', 'qconciertos-agenda' ),
                'weekly' => __( 'Semanal', 'qconciertos-agenda' ),
            ),
            'section'     => 'qconciertos_agenda_gemini',
        ) );
        $this->add_settings_field( 'sync_window_days', __( 'Ventana de búsqueda (días)', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-automation', array(
            'min'         => 7,
            'description' => __( 'Rango de días futuros que se solicitará a Gemini para cada sala.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_gemini',
        ) );
        $this->add_settings_field( 'max_concerts_per_venue', __( 'Máximo de conciertos por sala', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-automation', array(
            'min'         => 1,
            'description' => __( 'Límite superior para controlar costes de IA por ejecución.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_gemini',
        ) );
        $this->add_settings_field( 'ia_batch_size', __( 'Salas por lote', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-automation', array(
            'min'         => 1,
            'description' => __( 'Número de salas que se procesarán en cada ejecución del cron.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_gemini',
        ) );
        $this->add_settings_field( 'ia_batch_interval', __( 'Intervalo de lotes', 'qconciertos-agenda' ), 'select', 'qconciertos-agenda-automation', array(
            'options' => array(
                'qconciertos_15min' => __( 'Cada 15 minutos', 'qconciertos-agenda' ),
                'hourly'            => __( 'Cada hora', 'qconciertos-agenda' ),
                'twicedaily'        => __( 'Dos veces al día', 'qconciertos-agenda' ),
                'daily'             => __( 'Una vez al día', 'qconciertos-agenda' ),
            ),
            'section' => 'qconciertos_agenda_gemini',
        ) );

        add_settings_section(
            'qconciertos_agenda_sheets',
            __( 'Sincronización con Google Sheets', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-automation'
        );

        $this->add_settings_field( 'sheets_enabled', __( 'Activar importación diaria', 'qconciertos-agenda' ), 'checkbox', 'qconciertos-agenda-automation', array(
            'section'     => 'qconciertos_agenda_sheets',
            'description' => __( 'Si se activa, el cron diario revisará la hoja para crear o actualizar salas.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'sheets_sheet_id', __( 'ID del documento', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'section'     => 'qconciertos_agenda_sheets',
            'description' => __( 'Identificador del documento en Google Sheets.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'sheets_range', __( 'Rango (A:Z)', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'section'     => 'qconciertos_agenda_sheets',
            'description' => __( 'Rango a solicitar usando la API de Google Sheets. Ej: Salas!A:N', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'sheets_gid', __( 'GID de la pestaña', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'section'     => 'qconciertos_agenda_sheets',
            'description' => __( 'Necesario si se usa la exportación CSV pública.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'sheets_api_key', __( 'API Key de Google', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'section'     => 'qconciertos_agenda_sheets',
            'description' => __( 'Clave de acceso a la API de Google Sheets. Opcional si usas un CSV publicado.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'sheets_feed_url', __( 'URL CSV publicada', 'qconciertos-agenda' ), 'url', 'qconciertos-agenda-automation', array(
            'section'     => 'qconciertos_agenda_sheets',
            'description' => __( 'Enlace alternativo al CSV compartido públicamente. Se usará si no se configura la API.', 'qconciertos-agenda' ),
        ) );

        add_settings_section(
            'qconciertos_agenda_articles',
            __( 'Generación de artículos', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-automation'
        );

        $this->add_settings_field( 'articles_per_day', __( 'Artículos diarios', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-automation', array(
            'min'     => 0,
            'section' => 'qconciertos_agenda_articles',
        ) );
        $this->add_settings_field( 'article_length', __( 'Longitud objetivo (palabras)', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-automation', array(
            'min'     => 100,
            'section' => 'qconciertos_agenda_articles',
        ) );
        $this->add_settings_field( 'article_language', __( 'Idioma', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'section' => 'qconciertos_agenda_articles',
        ) );
        $this->add_settings_field( 'article_tone', __( 'Tono editorial', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'description' => __( 'Ejemplo: cercano, entusiasta, experto...', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_articles',
        ) );
        $this->add_settings_field( 'article_structure', __( 'Plantilla de estructura', 'qconciertos-agenda' ), 'textarea', 'qconciertos-agenda-automation', array(
            'description' => __( 'Describe la estructura H1/H2/CTA que debe seguir la IA.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_articles',
        ) );
        $this->add_settings_field( 'article_call_to_action', __( 'Llamada a la acción', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-automation', array(
            'section' => 'qconciertos_agenda_articles',
        ) );

        add_settings_section(
            'qconciertos_agenda_map',
            __( 'Configuración del mapa', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-settings'
        );

        $this->add_settings_field( 'map_center_lat', __( 'Latitud centro', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'section' => 'qconciertos_agenda_map',
        ) );
        $this->add_settings_field( 'map_center_lng', __( 'Longitud centro', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'section' => 'qconciertos_agenda_map',
        ) );
        $this->add_settings_field( 'map_zoom', __( 'Zoom inicial', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-settings', array(
            'min'     => 3,
            'max'     => 18,
            'section' => 'qconciertos_agenda_map',
        ) );
        $this->add_settings_field( 'tiles_provider', __( 'Proveedor de tiles', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'description' => __( 'URL del proveedor de mapas compatible con Leaflet.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_map',
        ) );

        add_settings_section(
            'qconciertos_agenda_monetization',
            __( 'Monetización', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-settings'
        );

        $this->add_settings_field( 'banner_base_product', __( 'ID de producto base de banners', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-settings', array(
            'description' => __( 'Producto oculto de WooCommerce que se duplicará para cada concierto.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_monetization',
        ) );
        $this->add_settings_field( 'banner_base_price', __( 'Precio base de banner', 'qconciertos-agenda' ), 'number', 'qconciertos-agenda-settings', array(
            'min'         => 0,
            'step'        => '0.01',
            'description' => __( 'Precio sugerido si la IA no devuelve uno.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_monetization',
        ) );
        $this->add_settings_field( 'currency', __( 'Moneda por defecto', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'description' => __( 'Código de moneda ISO (por ejemplo EUR, USD) usado para ofertas y banners.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_monetization',
        ) );
        $this->add_settings_field( 'affiliate_link', __( 'Enlace global de afiliado', 'qconciertos-agenda' ), 'url', 'qconciertos-agenda-settings', array(
            'section' => 'qconciertos_agenda_monetization',
        ) );
        $this->add_settings_field( 'uber_referral', __( 'Código de referido Uber', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'section' => 'qconciertos_agenda_monetization',
        ) );
        $this->add_settings_field( 'uber_default_enabled', __( 'Mostrar Uber por defecto', 'qconciertos-agenda' ), 'checkbox', 'qconciertos-agenda-settings', array(
            'section'     => 'qconciertos_agenda_monetization',
            'description' => __( 'Genera los enlaces de Uber automáticamente para cada concierto.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'booking_affiliate_id', __( 'ID afiliado Booking', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'section'     => 'qconciertos_agenda_monetization',
            'description' => __( 'Identificador de afiliado proporcionado por Booking.com.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'booking_default_enabled', __( 'Mostrar Booking por defecto', 'qconciertos-agenda' ), 'checkbox', 'qconciertos-agenda-settings', array(
            'section'     => 'qconciertos_agenda_monetization',
            'description' => __( 'Activa el enlace de Booking automáticamente al crear conciertos.', 'qconciertos-agenda' ),
        ) );
        $this->add_settings_field( 'checkout_page', __( 'Página de checkout personalizada', 'qconciertos-agenda' ), 'page', 'qconciertos-agenda-settings', array(
            'section' => 'qconciertos_agenda_monetization',
        ) );

        add_settings_section(
            'qconciertos_agenda_rankmath',
            __( 'SEO con Rank Math', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-settings'
        );

        $this->add_settings_field( 'rankmath_enable', __( 'Activar optimización automática', 'qconciertos-agenda' ), 'checkbox', 'qconciertos-agenda-settings', array(
            'section' => 'qconciertos_agenda_rankmath',
        ) );
        $this->add_settings_field( 'rankmath_title_template', __( 'Plantilla de título', 'qconciertos-agenda' ), 'text', 'qconciertos-agenda-settings', array(
            'description' => __( 'Puedes usar etiquetas: {title}, {artists}, {venue}, {city}, {date}', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_rankmath',
        ) );
        $this->add_settings_field( 'rankmath_description_template', __( 'Plantilla de descripción', 'qconciertos-agenda' ), 'textarea', 'qconciertos-agenda-settings', array(
            'description' => __( 'Plantilla para la meta descripción de los conciertos.', 'qconciertos-agenda' ),
            'section'     => 'qconciertos_agenda_rankmath',
        ) );

        add_settings_section(
            'qconciertos_agenda_cleanup',
            __( 'Mantenimiento de la agenda', 'qconciertos-agenda' ),
            '__return_false',
            'qconciertos-agenda-settings'
        );

        $this->add_settings_field( 'cleanup_mode', __( 'Limpieza de conciertos pasados', 'qconciertos-agenda' ), 'select', 'qconciertos-agenda-settings', array(
            'options'     => array(
                'archive' => __( 'Archivar (mantener como borrador)', 'qconciertos-agenda' ),
                'delete'  => __( 'Borrar definitivamente', 'qconciertos-agenda' ),
            ),
            'section'     => 'qconciertos_agenda_cleanup',
            'description' => __( 'Define el comportamiento para conciertos con más de dos meses de antigüedad.', 'qconciertos-agenda' ),
        ) );
    }
    /**
     * Helper to register a settings field with a generic renderer.
     */
    protected function add_settings_field( $id, $label, $type, $page, $args = array() ) {
        $args['type']      = $type;
        $args['label']     = $label;
        $section           = isset( $args['section'] ) ? $args['section'] : 'qconciertos_agenda_gemini';
        add_settings_field(
            $id,
            $label,
            array( $this, 'render_setting_field' ),
            $page,
            $section,
            array_merge(
                $args,
                array(
                    'label_for' => $id,
                )
            )
        );
    }

    /**
     * Render a generic settings field.
     */
    public function render_setting_field( $args ) {
        $value = qconciertos_agenda_get_option( $args['label_for'] );
        $type  = isset( $args['type'] ) ? $args['type'] : 'text';

        switch ( $type ) {
            case 'checkbox':
                $checkbox_label = isset( $args['checkbox_label'] ) ? $args['checkbox_label'] : $args['label'];
                printf(
                    '<label><input type="checkbox" id="%1$s" name="qconciertos_agenda_settings[%1$s]" value="1" %2$s /> %3$s</label>',
                    esc_attr( $args['label_for'] ),
                    checked( $value, '1', false ),
                    esc_html( $checkbox_label )
                );
                break;
            case 'select':
                echo '<select id="' . esc_attr( $args['label_for'] ) . '" name="qconciertos_agenda_settings[' . esc_attr( $args['label_for'] ) . ']">';
                foreach ( (array) $args['options'] as $option_value => $label ) {
                    printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $option_value ), selected( $value, $option_value, false ), esc_html( $label ) );
                }
                echo '</select>';
                break;
            case 'textarea':
                printf(
                    '<textarea id="%1$s" name="qconciertos_agenda_settings[%1$s]" rows="4" class="large-text">%2$s</textarea>',
                    esc_attr( $args['label_for'] ),
                    esc_textarea( $value )
                );
                break;
            case 'number':
                $step = isset( $args['step'] ) ? $args['step'] : '1';
                printf(
                    '<input type="number" id="%1$s" name="qconciertos_agenda_settings[%1$s]" value="%2$s" min="%3$s" max="%4$s" step="%5$s" class="small-text" />',
                    esc_attr( $args['label_for'] ),
                    esc_attr( $value ),
                    isset( $args['min'] ) ? esc_attr( $args['min'] ) : '',
                    isset( $args['max'] ) ? esc_attr( $args['max'] ) : '',
                    esc_attr( $step )
                );
                break;
            case 'password':
            case 'url':
            case 'text':
                $class = 'regular-text';
                if ( 'password' === $type ) {
                    $class .= ' code';
                }
                printf(
                    '<input type="%1$s" id="%2$s" name="qconciertos_agenda_settings[%2$s]" value="%3$s" class="%4$s" />',
                    esc_attr( $type ),
                    esc_attr( $args['label_for'] ),
                    esc_attr( $value ),
                    esc_attr( $class )
                );
                break;
            case 'page':
                echo wp_dropdown_pages(
                    array(
                        'name'             => 'qconciertos_agenda_settings[' . $args['label_for'] . ']',
                        'id'               => $args['label_for'],
                        'show_option_none' => __( 'Usar el checkout por defecto', 'qconciertos-agenda' ),
                        'option_none_value'=> '',
                        'selected'         => $value,
                        'echo'             => 0,
                    )
                );
                break;
            default:
                printf(
                    '<input type="text" id="%1$s" name="qconciertos_agenda_settings[%1$s]" value="%2$s" class="regular-text" />',
                    esc_attr( $args['label_for'] ),
                    esc_attr( $value )
                );
        }

        if ( ! empty( $args['description'] ) ) {
            echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
        }
    }
    /**
     * Sanitize settings before saving.
     */
    public function sanitize_settings( $settings ) {
        $schema = array(
            'gemini_api_key'                => 'text',
            'sync_frequency'                => array( 'enum' => array( 'daily', 'weekly' ) ),
            'sync_window_days'              => 'int',
            'max_concerts_per_venue'        => 'int',
            'ia_batch_size'                 => 'int',
            'ia_batch_interval'             => array( 'enum' => array( 'qconciertos_15min', 'hourly', 'twicedaily', 'daily' ) ),
            'sheets_enabled'                => 'bool',
            'sheets_sheet_id'               => 'text',
            'sheets_range'                  => 'text',
            'sheets_gid'                    => 'text',
            'sheets_api_key'                => 'text',
            'sheets_feed_url'               => 'url',
            'articles_per_day'              => 'int',
            'article_length'                => 'int',
            'article_language'              => 'text',
            'article_tone'                  => 'text',
            'article_structure'             => 'textarea',
            'article_call_to_action'        => 'text',
            'map_center_lat'                => 'float',
            'map_center_lng'                => 'float',
            'map_zoom'                      => 'int',
            'tiles_provider'                => 'text',
            'banner_base_product'           => 'int',
            'banner_base_price'             => 'float',
            'currency'                      => 'text',
            'affiliate_link'                => 'url',
            'uber_referral'                 => 'text',
            'uber_default_enabled'          => 'bool',
            'booking_affiliate_id'          => 'text',
            'booking_default_enabled'       => 'bool',
            'checkout_page'                 => 'int',
            'rankmath_enable'               => 'bool',
            'rankmath_title_template'       => 'text',
            'rankmath_description_template' => 'textarea',
            'cleanup_mode'                  => array( 'enum' => array( 'archive', 'delete' ) ),
        );

        $clean = array();
        foreach ( $schema as $key => $rule ) {
            if ( ! isset( $settings[ $key ] ) ) {
                if ( 'bool' === $rule ) {
                    $clean[ $key ] = '0';
                }
                continue;
            }

            $value = $settings[ $key ];

            if ( is_array( $rule ) && isset( $rule['enum'] ) ) {
                $allowed       = $rule['enum'];
                $clean[ $key ] = in_array( $value, $allowed, true ) ? $value : reset( $allowed );
                continue;
            }

            switch ( $rule ) {
                case 'int':
                    $clean[ $key ] = absint( $value );
                    break;
                case 'float':
                    $clean[ $key ] = is_numeric( $value ) ? (string) (float) $value : '';
                    break;
                case 'url':
                    $clean[ $key ] = esc_url_raw( $value );
                    break;
                case 'textarea':
                    $clean[ $key ] = wp_kses_post( $value );
                    break;
                case 'bool':
                    $clean[ $key ] = isset( $settings[ $key ] ) ? '1' : '0';
                    break;
                case 'text':
                default:
                    $clean[ $key ] = sanitize_text_field( $value );
                    break;
            }

            if ( 'currency' === $key && ! empty( $clean[ $key ] ) ) {
                $clean[ $key ] = strtoupper( substr( $clean[ $key ], 0, 3 ) );
            }
        }

        if ( isset( $clean['map_zoom'] ) && $clean['map_zoom'] > 18 ) {
            $clean['map_zoom'] = 18;
        }

        return $clean;
    }
    /**
     * Render dashboard page.
     */
    public function render_dashboard_page() {
        $this->maybe_render_notice();

        $active_venues = new WP_Query(
            array(
                'post_type'      => 'q_sala',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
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
            )
        );

        $future_concerts = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => current_time( 'mysql' ),
                        'compare' => '>=',
                        'type'    => 'DATETIME',
                    ),
                ),
            )
        );

        $ia_week = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'date_query'     => array(
                    array(
                        'after' => '1 week ago',
                    ),
                ),
                'meta_query'     => array(
                    array(
                        'key'   => '_q_concierto_origin',
                        'value' => 'ia',
                    ),
                ),
            )
        );

        $banners_sold = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'   => '_q_concierto_banner_status',
                        'value' => 'sold',
                    ),
                ),
            )
        );

        $next_sync     = wp_next_scheduled( Qconciertos_Agenda_Cron::WEEKLY_HOOK );
        $next_articles = wp_next_scheduled( Qconciertos_Agenda_Cron::DAILY_HOOK );
        $logs          = $this->logger->get_logs( 5 );
        $venues        = get_posts(
            array(
                'post_type'      => 'q_sala',
                'post_status'    => 'publish',
                'numberposts'    => 5,
                'meta_key'       => '_q_sala_last_sync',
                'orderby'        => 'meta_value',
                'order'          => 'DESC',
            )
        );
        ?>
        <div class="wrap qconciertos-dashboard">
            <h1><?php esc_html_e( 'Panel de control QConciertos', 'qconciertos-agenda' ); ?></h1>
            <div class="qconciertos-stats">
                <div class="qconciertos-stat">
                    <span class="qconciertos-stat__label"><?php esc_html_e( 'Salas activas', 'qconciertos-agenda' ); ?></span>
                    <span class="qconciertos-stat__value"><?php echo esc_html( $active_venues->found_posts ); ?></span>
                </div>
                <div class="qconciertos-stat">
                    <span class="qconciertos-stat__label"><?php esc_html_e( 'Conciertos futuros', 'qconciertos-agenda' ); ?></span>
                    <span class="qconciertos-stat__value"><?php echo esc_html( $future_concerts->found_posts ); ?></span>
                </div>
                <div class="qconciertos-stat">
                    <span class="qconciertos-stat__label"><?php esc_html_e( 'Nuevos (última semana)', 'qconciertos-agenda' ); ?></span>
                    <span class="qconciertos-stat__value"><?php echo esc_html( $ia_week->found_posts ); ?></span>
                </div>
                <div class="qconciertos-stat">
                    <span class="qconciertos-stat__label"><?php esc_html_e( 'Banners vendidos', 'qconciertos-agenda' ); ?></span>
                    <span class="qconciertos-stat__value"><?php echo esc_html( $banners_sold->found_posts ); ?></span>
                </div>
            </div>
            <div class="qconciertos-panels">
                <div class="qconciertos-panel">
                    <h2><?php esc_html_e( 'Automatizaciones', 'qconciertos-agenda' ); ?></h2>
                    <p><?php esc_html_e( 'Lanza la sincronización bajo demanda o revisa las próximas tareas programadas.', 'qconciertos-agenda' ); ?></p>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'qconciertos_manual_sync' ); ?>
                        <input type="hidden" name="action" value="qconciertos_manual_sync" />
                        <input type="hidden" name="target" value="all" />
                        <?php submit_button( __( 'Sincronizar todas las salas ahora', 'qconciertos-agenda' ), 'primary', 'submit', false ); ?>
                    </form>
                    <ul class="qconciertos-cron">
                        <li><?php esc_html_e( 'Próxima sincronización de salas:', 'qconciertos-agenda' ); ?> <strong><?php echo $next_sync ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_sync ) ) : esc_html__( 'No programada', 'qconciertos-agenda' ); ?></strong></li>
                        <li><?php esc_html_e( 'Próxima generación de artículos:', 'qconciertos-agenda' ); ?> <strong><?php echo $next_articles ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_articles ) ) : esc_html__( 'No programada', 'qconciertos-agenda' ); ?></strong></li>
                    </ul>
                </div>
                <div class="qconciertos-panel">
                    <h2><?php esc_html_e( 'Logs recientes', 'qconciertos-agenda' ); ?></h2>
                    <ul class="qconciertos-logs">
                        <?php if ( empty( $logs ) ) : ?>
                            <li><?php esc_html_e( 'No hay registros todavía.', 'qconciertos-agenda' ); ?></li>
                        <?php else : ?>
                            <?php foreach ( $logs as $log ) : ?>
                                <li>
                                    <span class="qconciertos-log__time"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $log['time'] ) ) ); ?></span>
                                    <span class="qconciertos-log__type"><?php echo esc_html( strtoupper( $log['type'] ) ); ?></span>
                                    <span class="qconciertos-log__message"><?php echo esc_html( $log['message'] ); ?></span>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                    <p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=qconciertos-agenda-logs' ) ); ?>"><?php esc_html_e( 'Ver todos los logs', 'qconciertos-agenda' ); ?></a></p>
                </div>
            </div>
            <div class="qconciertos-panel">
                <h2><?php esc_html_e( 'Salas destacadas', 'qconciertos-agenda' ); ?></h2>
                <table class="widefat">
                    <thead>
                    <tr>
                        <th><?php esc_html_e( 'Sala', 'qconciertos-agenda' ); ?></th>
                        <th><?php esc_html_e( 'Ciudad', 'qconciertos-agenda' ); ?></th>
                        <th><?php esc_html_e( 'Conciertos futuros', 'qconciertos-agenda' ); ?></th>
                        <th><?php esc_html_e( 'Última IA', 'qconciertos-agenda' ); ?></th>
                        <th><?php esc_html_e( 'Acciones', 'qconciertos-agenda' ); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ( empty( $venues ) ) : ?>
                        <tr><td colspan="5"><?php esc_html_e( 'Aún no hay salas configuradas.', 'qconciertos-agenda' ); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ( $venues as $venue ) :
                            $city    = wp_get_post_terms( $venue->ID, 'q_ciudad', array( 'fields' => 'names' ) );
                            $future  = $this->count_future_concerts( $venue->ID );
                            $last    = get_post_meta( $venue->ID, '_q_sala_last_sync', true );
                            $sync_url = wp_nonce_url( add_query_arg(
                                array(
                                    'action'   => 'qconciertos_manual_sync',
                                    'target'   => 'venue',
                                    'venue_id' => $venue->ID,
                                ),
                                admin_url( 'admin-post.php' )
                            ), 'qconciertos_manual_sync' );
                            ?>
                            <tr>
                                <td><a href="<?php echo esc_url( get_edit_post_link( $venue ) ); ?>"><?php echo esc_html( get_the_title( $venue ) ); ?></a></td>
                                <td><?php echo esc_html( implode( ', ', $city ) ); ?></td>
                                <td><?php echo esc_html( $future ); ?></td>
                                <td><?php echo $last ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $last ) ) ) : '&#8212;'; ?></td>
                                <td><a class="button button-small" href="<?php echo esc_url( $sync_url ); ?>"><?php esc_html_e( 'Sincronizar ahora', 'qconciertos-agenda' ); ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
    /**
     * Render automation settings page.
     */
    public function render_automation_page() {
        $this->maybe_render_notice();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'IA & Automatización', 'qconciertos-agenda' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'qconciertos_agenda_settings' );
                do_settings_sections( 'qconciertos-agenda-automation' );
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render general settings.
     */
    public function render_settings_page() {
        $this->maybe_render_notice();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Ajustes del ecosistema', 'qconciertos-agenda' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'qconciertos_agenda_settings' );
                do_settings_sections( 'qconciertos-agenda-settings' );
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render logs screen.
     */
    public function render_logs_page() {
        $this->maybe_render_notice();
        $logs = $this->logger->get_logs( 50 );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Logs de automatización', 'qconciertos-agenda' ); ?></h1>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em;">
                <?php wp_nonce_field( 'qconciertos_clear_logs' ); ?>
                <input type="hidden" name="action" value="qconciertos_clear_logs" />
                <?php submit_button( __( 'Vaciar registros', 'qconciertos-agenda' ), 'delete', 'submit', false ); ?>
            </form>
            <table class="widefat fixed striped">
                <thead>
                <tr>
                    <th><?php esc_html_e( 'Fecha', 'qconciertos-agenda' ); ?></th>
                    <th><?php esc_html_e( 'Tipo', 'qconciertos-agenda' ); ?></th>
                    <th><?php esc_html_e( 'Mensaje', 'qconciertos-agenda' ); ?></th>
                    <th><?php esc_html_e( 'Contexto', 'qconciertos-agenda' ); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ( empty( $logs ) ) : ?>
                    <tr><td colspan="4"><?php esc_html_e( 'Sin registros disponibles.', 'qconciertos-agenda' ); ?></td></tr>
                <?php else : ?>
                    <?php foreach ( $logs as $log ) : ?>
                        <tr>
                            <td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $log['time'] ) ) ); ?></td>
                            <td><?php echo esc_html( strtoupper( $log['type'] ) ); ?></td>
                            <td><?php echo esc_html( $log['message'] ); ?></td>
                            <td><code><?php echo esc_html( wp_json_encode( $log['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    /**
     * Handle manual sync actions.
     */
    public function handle_manual_sync() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos suficientes.', 'qconciertos-agenda' ) );
        }

        check_admin_referer( 'qconciertos_manual_sync' );

        $target   = isset( $_REQUEST['target'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['target'] ) ) : 'all';
        $venue_id = isset( $_REQUEST['venue_id'] ) ? absint( $_REQUEST['venue_id'] ) : 0;

        $cron   = new Qconciertos_Agenda_Cron( $this->gemini, $this->logger, $this->sheets );
        $result = array();

        if ( 'venue' === $target && $venue_id ) {
            $result = $cron->sync_single_venue( $venue_id );
        } else {
            $cron->run_batch_sync();
        }

        set_transient(
            'qconciertos_agenda_notice',
            array(
                'message' => __( 'Sincronización completada correctamente.', 'qconciertos-agenda' ),
                'type'    => 'updated',
                'data'    => $result,
            ),
            30
        );

        $redirect = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=qconciertos-agenda-dashboard' );
        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Handle clear logs action.
     */
    public function handle_clear_logs() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos suficientes.', 'qconciertos-agenda' ) );
        }

        check_admin_referer( 'qconciertos_clear_logs' );
        $this->logger->clear();

        set_transient(
            'qconciertos_agenda_notice',
            array(
                'message' => __( 'Los logs se han vaciado.', 'qconciertos-agenda' ),
                'type'    => 'updated',
            ),
            30
        );

        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=qconciertos-agenda-logs' ) );
        exit;
    }
    /**
     * Register meta boxes for venue and concerts.
     */
    public function register_meta_boxes() {
        add_meta_box( 'q_sala_details', __( 'Detalles de la sala', 'qconciertos-agenda' ), array( $this, 'render_venue_meta_box' ), 'q_sala', 'normal', 'high' );
        add_meta_box( 'q_concierto_details', __( 'Detalles del concierto', 'qconciertos-agenda' ), array( $this, 'render_concert_meta_box' ), 'q_concierto', 'normal', 'high' );
    }

    /**
     * Render venue meta box.
     */
    public function render_venue_meta_box( $post ) {
        wp_nonce_field( 'qconciertos_save_venue', 'q_sala_nonce' );

        $fields = array(
            'localidad'             => array( 'label' => __( 'Localidad', 'qconciertos-agenda' ), 'type' => 'text' ),
            'provincia'             => array( 'label' => __( 'Provincia', 'qconciertos-agenda' ), 'type' => 'text' ),
            'codigo_postal'         => array( 'label' => __( 'Código postal', 'qconciertos-agenda' ), 'type' => 'text' ),
            'pais'                  => array( 'label' => __( 'País', 'qconciertos-agenda' ), 'type' => 'text', 'placeholder' => 'España' ),
            'lat'                   => array( 'label' => __( 'Latitud', 'qconciertos-agenda' ), 'type' => 'text' ),
            'lng'                   => array( 'label' => __( 'Longitud', 'qconciertos-agenda' ), 'type' => 'text' ),
            'telefono'              => array( 'label' => __( 'Teléfono', 'qconciertos-agenda' ), 'type' => 'text' ),
            'web'                   => array( 'label' => __( 'Web', 'qconciertos-agenda' ), 'type' => 'url' ),
            'correo'                => array( 'label' => __( 'Correo electrónico', 'qconciertos-agenda' ), 'type' => 'email' ),
            'facebook_url'          => array( 'label' => __( 'Facebook', 'qconciertos-agenda' ), 'type' => 'url' ),
            'instagram_url'         => array( 'label' => __( 'Instagram', 'qconciertos-agenda' ), 'type' => 'url' ),
            'tiktok_url'            => array( 'label' => __( 'TikTok', 'qconciertos-agenda' ), 'type' => 'url' ),
            'external_id'           => array( 'label' => __( 'ID externo', 'qconciertos-agenda' ), 'type' => 'text' ),
            'fuente'                => array( 'label' => __( 'Fuente de datos', 'qconciertos-agenda' ), 'type' => 'text', 'placeholder' => 'Google Sheets' ),
            'estado'                => array( 'label' => __( 'Estado', 'qconciertos-agenda' ), 'type' => 'select', 'options' => array(
                'activo'   => __( 'Activo', 'qconciertos-agenda' ),
                'inactivo' => __( 'Inactivo', 'qconciertos-agenda' ),
            ) ),
            'ia_enabled'            => array( 'label' => __( 'Participa en automatización IA', 'qconciertos-agenda' ), 'type' => 'checkbox' ),
            'sheet_row_id'          => array( 'label' => __( 'Fila de Google Sheets', 'qconciertos-agenda' ), 'type' => 'display', 'format' => 'text' ),
            'last_sheet_sync'       => array( 'label' => __( 'Última sincronización desde Sheets', 'qconciertos-agenda' ), 'type' => 'display', 'format' => 'datetime' ),
            'ia_last_sync'          => array( 'label' => __( 'Última sincronización IA', 'qconciertos-agenda' ), 'type' => 'display', 'format' => 'datetime' ),
            'ia_last_concerts_count'=> array( 'label' => __( 'Conciertos actualizados en la última IA', 'qconciertos-agenda' ), 'type' => 'display', 'format' => 'number' ),
        );
        ?>
        <table class="form-table qconciertos-meta">
            <tbody>
            <?php foreach ( $fields as $key => $config ) :
                $value = get_post_meta( $post->ID, '_q_sala_' . $key, true );
                if ( 'estado' === $key && '' === $value ) {
                    $value = 'activo';
                }
                if ( 'ia_enabled' === $key && '' === $value ) {
                    $value = '1';
                }
                ?>
                <tr>
                    <th scope="row"><label for="q_sala_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $config['label'] ); ?></label></th>
                    <td>
                        <?php
                        switch ( $config['type'] ) {
                            case 'checkbox':
                                printf( '<input type="checkbox" id="q_sala_%1$s" name="q_sala[%1$s]" value="1" %2$s />', esc_attr( $key ), checked( $value, '1', false ) );
                                break;
                            case 'select':
                                echo '<select id="q_sala_' . esc_attr( $key ) . '" name="q_sala[' . esc_attr( $key ) . ']">';
                                foreach ( $config['options'] as $option_value => $label ) {
                                    printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $option_value ), selected( $value, $option_value, false ), esc_html( $label ) );
                                }
                                echo '</select>';
                                break;
                            case 'display':
                                if ( ! $value ) {
                                    echo '&#8212;';
                                    break;
                                }

                                $format = isset( $config['format'] ) ? $config['format'] : 'text';
                                if ( 'datetime' === $format ) {
                                    echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $value ) ) );
                                } else {
                                    echo esc_html( $value );
                                }
                                break;
                            default:
                                $placeholder = isset( $config['placeholder'] ) ? ' placeholder="' . esc_attr( $config['placeholder'] ) . '"' : '';
                                printf( '<input type="%1$s" class="regular-text" id="q_sala_%2$s" name="q_sala[%2$s]" value="%3$s"%4$s />', esc_attr( $config['type'] ), esc_attr( $key ), esc_attr( $value ), $placeholder );
                                break;
                        }
                        ?>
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
        wp_nonce_field( 'qconciertos_save_concert', 'q_concierto_nonce' );

        $meta = array(
            'sala_id'               => get_post_meta( $post->ID, '_q_concierto_venue', true ),
            'fecha_inicio'          => get_post_meta( $post->ID, '_q_concierto_fecha_inicio', true ),
            'hora_inicio'           => get_post_meta( $post->ID, '_q_concierto_hora_inicio', true ),
            'fecha_fin'             => get_post_meta( $post->ID, '_q_concierto_fecha_fin', true ),
            'hora_fin'              => get_post_meta( $post->ID, '_q_concierto_hora_fin', true ),
            'artistas'              => get_post_meta( $post->ID, '_q_concierto_artists', true ),
            'generos'               => implode( ', ', wp_get_post_terms( $post->ID, 'q_genero_musical', array( 'fields' => 'names' ) ) ),
            'estado_evento'         => get_post_meta( $post->ID, '_q_concierto_estado_evento', true ),
            'origen'                => get_post_meta( $post->ID, '_q_concierto_origin', true ),
            'precio_min'            => get_post_meta( $post->ID, '_q_concierto_price_min', true ),
            'precio_max'            => get_post_meta( $post->ID, '_q_concierto_price_max', true ),
            'ticket_url'            => get_post_meta( $post->ID, '_q_concierto_ticket_url', true ),
            'enlace_evento_facebook'=> get_post_meta( $post->ID, '_q_concierto_enlace_evento_facebook', true ),
            'enlace_evento_instagram'=> get_post_meta( $post->ID, '_q_concierto_enlace_evento_instagram', true ),
            'banner_price'          => get_post_meta( $post->ID, '_q_concierto_banner_price', true ),
            'banner_status'         => get_post_meta( $post->ID, '_q_concierto_banner_status', true ),
            'banner_order_id'       => get_post_meta( $post->ID, '_q_concierto_banner_order_id', true ),
            'banner_published'      => get_post_meta( $post->ID, '_q_concierto_banner_published', true ),
            'uber_enabled'          => get_post_meta( $post->ID, '_q_concierto_uber_enabled', true ),
            'uber_link'             => get_post_meta( $post->ID, '_q_concierto_uber_link', true ),
            'booking_enabled'       => get_post_meta( $post->ID, '_q_concierto_booking_enabled', true ),
            'booking_link'          => get_post_meta( $post->ID, '_q_concierto_booking_link', true ),
            'descripcion_corta'     => get_post_meta( $post->ID, '_q_concierto_descripcion_corta', true ),
            'descripcion_larga'     => get_post_meta( $post->ID, '_q_concierto_descripcion_larga', true ),
            'afiliados'             => get_post_meta( $post->ID, '_q_concierto_affiliates', true ),
            'delete_after'          => get_post_meta( $post->ID, '_q_concierto_delete_after', true ),
        );

        if ( empty( $meta['estado_evento'] ) ) {
            $meta['estado_evento'] = 'pendiente';
        }

        if ( empty( $meta['banner_status'] ) ) {
            $meta['banner_status'] = 'available';
        }

        if ( '' === $meta['uber_enabled'] ) {
            $meta['uber_enabled'] = qconciertos_agenda_get_option( 'uber_default_enabled', '1' ) ? '1' : '0';
        }

        if ( '' === $meta['booking_enabled'] ) {
            $meta['booking_enabled'] = qconciertos_agenda_get_option( 'booking_default_enabled', '1' ) ? '1' : '0';
        }

        $affiliates_text = '';
        foreach ( (array) $meta['afiliados'] as $affiliate ) {
            $label = isset( $affiliate['label'] ) ? $affiliate['label'] : '';
            $url   = isset( $affiliate['url'] ) ? $affiliate['url'] : '';
            if ( ! $label && ! $url ) {
                continue;
            }
            $affiliates_text .= $label . '|' . $url . "\n";
        }

        $venues = get_posts(
            array(
                'post_type'      => 'q_sala',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
            )
        );
        ?>
        <table class="form-table qconciertos-meta">
            <tbody>
            <tr>
                <th scope="row"><label for="q_concierto_sala"><?php esc_html_e( 'Sala', 'qconciertos-agenda' ); ?></label></th>
                <td>
                    <select name="q_concierto[sala_id]" id="q_concierto_sala" class="regular-text">
                        <option value=""><?php esc_html_e( 'Selecciona una sala', 'qconciertos-agenda' ); ?></option>
                        <?php foreach ( $venues as $venue_post ) : ?>
                            <option value="<?php echo esc_attr( $venue_post->ID ); ?>" <?php selected( $meta['sala_id'], $venue_post->ID ); ?>><?php echo esc_html( get_the_title( $venue_post ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Inicio', 'qconciertos-agenda' ); ?></th>
                <td>
                    <input type="date" name="q_concierto[fecha_inicio]" value="<?php echo esc_attr( $meta['fecha_inicio'] ); ?>" />
                    <input type="time" name="q_concierto[hora_inicio]" value="<?php echo esc_attr( $meta['hora_inicio'] ); ?>" />
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Fin', 'qconciertos-agenda' ); ?></th>
                <td>
                    <input type="date" name="q_concierto[fecha_fin]" value="<?php echo esc_attr( $meta['fecha_fin'] ); ?>" />
                    <input type="time" name="q_concierto[hora_fin]" value="<?php echo esc_attr( $meta['hora_fin'] ); ?>" />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_artistas"><?php esc_html_e( 'Artistas', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="text" class="regular-text" name="q_concierto[artistas]" id="q_concierto_artistas" value="<?php echo esc_attr( $meta['artistas'] ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_generos"><?php esc_html_e( 'Géneros (coma)', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="text" class="regular-text" name="q_concierto[generos]" id="q_concierto_generos" value="<?php echo esc_attr( $meta['generos'] ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_estado"><?php esc_html_e( 'Estado del concierto', 'qconciertos-agenda' ); ?></label></th>
                <td>
                    <select name="q_concierto[estado_evento]" id="q_concierto_estado">
                        <?php
                        $statuses = array(
                            'pendiente'  => __( 'Pendiente', 'qconciertos-agenda' ),
                            'confirmado' => __( 'Confirmado', 'qconciertos-agenda' ),
                            'cancelado'  => __( 'Cancelado', 'qconciertos-agenda' ),
                            'finalizado' => __( 'Finalizado', 'qconciertos-agenda' ),
                            'archivado'  => __( 'Archivado', 'qconciertos-agenda' ),
                        );
                        foreach ( $statuses as $value => $label ) {
                            printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $meta['estado_evento'], $value, false ), esc_html( $label ) );
                        }
                        ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_origen"><?php esc_html_e( 'Origen de datos', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="text" class="regular-text" name="q_concierto[origen]" id="q_concierto_origen" value="<?php echo esc_attr( $meta['origen'] ); ?>" placeholder="ia" /></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Precios', 'qconciertos-agenda' ); ?></th>
                <td>
                    <input type="number" class="small-text" step="0.01" name="q_concierto[precio_min]" value="<?php echo esc_attr( $meta['precio_min'] ); ?>" placeholder="<?php esc_attr_e( 'Mínimo', 'qconciertos-agenda' ); ?>" />
                    <input type="number" class="small-text" step="0.01" name="q_concierto[precio_max]" value="<?php echo esc_attr( $meta['precio_max'] ); ?>" placeholder="<?php esc_attr_e( 'Máximo', 'qconciertos-agenda' ); ?>" />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_ticket_url"><?php esc_html_e( 'Enlace de entradas', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="url" class="regular-text" name="q_concierto[ticket_url]" id="q_concierto_ticket_url" value="<?php echo esc_attr( $meta['ticket_url'] ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_event_fb"><?php esc_html_e( 'Evento Facebook', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="url" class="regular-text" name="q_concierto[enlace_evento_facebook]" id="q_concierto_event_fb" value="<?php echo esc_attr( $meta['enlace_evento_facebook'] ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_event_ig"><?php esc_html_e( 'Evento Instagram', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="url" class="regular-text" name="q_concierto[enlace_evento_instagram]" id="q_concierto_event_ig" value="<?php echo esc_attr( $meta['enlace_evento_instagram'] ); ?>" /></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_afiliados"><?php esc_html_e( 'Afiliados (Nombre|URL por línea)', 'qconciertos-agenda' ); ?></label></th>
                <td><textarea class="large-text" rows="4" id="q_concierto_afiliados" name="q_concierto[afiliados]" placeholder="Ticketmaster|https://..."><?php echo esc_textarea( trim( $affiliates_text ) ); ?></textarea></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_banner_price"><?php esc_html_e( 'Precio del banner', 'qconciertos-agenda' ); ?></label></th>
                <td>
                    <input type="number" class="small-text" step="0.01" name="q_concierto[banner_price]" id="q_concierto_banner_price" value="<?php echo esc_attr( $meta['banner_price'] ); ?>" />
                    <select name="q_concierto[banner_status]" id="q_concierto_banner_status">
                        <?php
                        $banner_statuses = array(
                            'available' => __( 'Disponible', 'qconciertos-agenda' ),
                            'reserved'  => __( 'Reservado', 'qconciertos-agenda' ),
                            'sold'      => __( 'Vendido', 'qconciertos-agenda' ),
                        );
                        foreach ( $banner_statuses as $value => $label ) {
                            printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $meta['banner_status'], $value, false ), esc_html( $label ) );
                        }
                        ?>
                    </select>
                    <?php if ( $meta['banner_order_id'] ) : ?>
                        <p class="description"><?php esc_html_e( 'Pedido WooCommerce asociado:', 'qconciertos-agenda' ); ?> <strong>#<?php echo esc_html( $meta['banner_order_id'] ); ?></strong></p>
                    <?php endif; ?>
                    <label>
                        <input type="checkbox" name="q_concierto[banner_published]" value="1" <?php checked( $meta['banner_published'], '1' ); ?> />
                        <?php esc_html_e( 'Banner publicado', 'qconciertos-agenda' ); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Transporte (Uber)', 'qconciertos-agenda' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="q_concierto[uber_enabled]" value="1" <?php checked( $meta['uber_enabled'], '1' ); ?> />
                        <?php esc_html_e( 'Mostrar enlace Uber', 'qconciertos-agenda' ); ?>
                    </label>
                    <input type="url" class="regular-text" name="q_concierto[uber_link]" value="<?php echo esc_attr( $meta['uber_link'] ); ?>" placeholder="https://m.uber.com/..." />
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Alojamiento (Booking)', 'qconciertos-agenda' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="q_concierto[booking_enabled]" value="1" <?php checked( $meta['booking_enabled'], '1' ); ?> />
                        <?php esc_html_e( 'Mostrar enlace Booking', 'qconciertos-agenda' ); ?>
                    </label>
                    <input type="url" class="regular-text" name="q_concierto[booking_link]" value="<?php echo esc_attr( $meta['booking_link'] ); ?>" placeholder="https://www.booking.com/..." />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_descripcion_corta"><?php esc_html_e( 'Descripción corta', 'qconciertos-agenda' ); ?></label></th>
                <td><textarea class="large-text" rows="3" id="q_concierto_descripcion_corta" name="q_concierto[descripcion_corta]"><?php echo esc_textarea( $meta['descripcion_corta'] ); ?></textarea></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_descripcion_larga"><?php esc_html_e( 'Descripción extendida', 'qconciertos-agenda' ); ?></label></th>
                <td><textarea class="large-text" rows="5" id="q_concierto_descripcion_larga" name="q_concierto[descripcion_larga]"><?php echo esc_textarea( $meta['descripcion_larga'] ); ?></textarea></td>
            </tr>
            <tr>
                <th scope="row"><label for="q_concierto_delete_after"><?php esc_html_e( 'Eliminar automáticamente después del', 'qconciertos-agenda' ); ?></label></th>
                <td><input type="date" name="q_concierto[delete_after]" id="q_concierto_delete_after" value="<?php echo esc_attr( $meta['delete_after'] ); ?>" /></td>
            </tr>
            </tbody>
        </table>
        <?php
    }
    /**
     * Save venue metadata.
     */
    public function save_venue_meta( $post_id, $post ) {
        if ( ! isset( $_POST['q_sala_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['q_sala_nonce'] ) ), 'qconciertos_save_venue' ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $data = isset( $_POST['q_sala'] ) ? (array) wp_unslash( $_POST['q_sala'] ) : array();

        $fields = array(
            'localidad'     => 'text',
            'provincia'     => 'text',
            'codigo_postal' => 'text',
            'pais'          => 'text',
            'lat'           => 'text',
            'lng'           => 'text',
            'telefono'      => 'phone',
            'web'           => 'url',
            'correo'        => 'email',
            'facebook_url'  => 'url',
            'instagram_url' => 'url',
            'tiktok_url'    => 'url',
            'external_id'   => 'text',
            'fuente'        => 'text',
            'estado'        => array( 'enum' => array( 'activo', 'inactivo' ) ),
            'ia_enabled'    => 'checkbox',
        );

        foreach ( $fields as $key => $rule ) {
            $value = isset( $data[ $key ] ) ? $data[ $key ] : '';

            if ( 'text' === $rule ) {
                $value = sanitize_text_field( $value );
            } elseif ( 'email' === $rule ) {
                $value = sanitize_email( $value );
            } elseif ( 'url' === $rule ) {
                $value = esc_url_raw( $value );
            } elseif ( 'phone' === $rule ) {
                $value = qconciertos_agenda_normalise_phone( $value );
            } elseif ( 'checkbox' === $rule ) {
                $value = ! empty( $value ) ? '1' : '0';
            } elseif ( is_array( $rule ) && isset( $rule['enum'] ) ) {
                $allowed = $rule['enum'];
                $value   = in_array( $value, $allowed, true ) ? $value : reset( $allowed );
            }

            if ( 'pais' === $key && '' === $value ) {
                $value = 'España';
            }

            update_post_meta( $post_id, '_q_sala_' . $key, $value );
        }
    }
    /**
     * Save concert metadata.
     */
    public function save_concert_meta( $post_id, $post ) {
        if ( ! isset( $_POST['q_concierto_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['q_concierto_nonce'] ) ), 'qconciertos_save_concert' ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $data = isset( $_POST['q_concierto'] ) ? (array) wp_unslash( $_POST['q_concierto'] ) : array();

        $sala_id       = isset( $data['sala_id'] ) ? absint( $data['sala_id'] ) : 0;
        $fecha_inicio  = isset( $data['fecha_inicio'] ) ? sanitize_text_field( $data['fecha_inicio'] ) : '';
        $hora_inicio   = isset( $data['hora_inicio'] ) ? sanitize_text_field( $data['hora_inicio'] ) : '';
        $fecha_fin     = isset( $data['fecha_fin'] ) ? sanitize_text_field( $data['fecha_fin'] ) : '';
        $hora_fin      = isset( $data['hora_fin'] ) ? sanitize_text_field( $data['hora_fin'] ) : '';
        $artistas      = isset( $data['artistas'] ) ? sanitize_text_field( $data['artistas'] ) : '';
        $generos_input = isset( $data['generos'] ) ? sanitize_text_field( $data['generos'] ) : '';
        $estado_evento = isset( $data['estado_evento'] ) && in_array( $data['estado_evento'], array( 'pendiente', 'confirmado', 'cancelado', 'finalizado', 'archivado' ), true ) ? $data['estado_evento'] : 'pendiente';
        $origen        = isset( $data['origen'] ) ? sanitize_text_field( $data['origen'] ) : 'manual';
        $precio_min    = isset( $data['precio_min'] ) ? sanitize_text_field( $data['precio_min'] ) : '';
        $precio_max    = isset( $data['precio_max'] ) ? sanitize_text_field( $data['precio_max'] ) : '';
        $ticket_url    = isset( $data['ticket_url'] ) ? esc_url_raw( $data['ticket_url'] ) : '';
        $event_fb      = isset( $data['enlace_evento_facebook'] ) ? esc_url_raw( $data['enlace_evento_facebook'] ) : '';
        $event_ig      = isset( $data['enlace_evento_instagram'] ) ? esc_url_raw( $data['enlace_evento_instagram'] ) : '';
        $banner_price  = isset( $data['banner_price'] ) ? sanitize_text_field( $data['banner_price'] ) : '';
        $banner_status = isset( $data['banner_status'] ) && in_array( $data['banner_status'], array( 'available', 'reserved', 'sold' ), true ) ? $data['banner_status'] : 'available';
        $banner_published = ! empty( $data['banner_published'] ) ? '1' : '0';
        $uber_enabled  = ! empty( $data['uber_enabled'] ) ? '1' : '0';
        $uber_link     = isset( $data['uber_link'] ) ? esc_url_raw( $data['uber_link'] ) : '';
        $booking_enabled = ! empty( $data['booking_enabled'] ) ? '1' : '0';
        $booking_link  = isset( $data['booking_link'] ) ? esc_url_raw( $data['booking_link'] ) : '';
        $descripcion_corta = isset( $data['descripcion_corta'] ) ? sanitize_textarea_field( $data['descripcion_corta'] ) : '';
        $descripcion_larga = isset( $data['descripcion_larga'] ) ? sanitize_textarea_field( $data['descripcion_larga'] ) : '';
        $delete_after      = isset( $data['delete_after'] ) ? sanitize_text_field( $data['delete_after'] ) : '';

        $start_timestamp = $fecha_inicio ? strtotime( trim( $fecha_inicio . ' ' . ( $hora_inicio ? $hora_inicio : '00:00' ) ) ) : false;
        $end_timestamp   = $fecha_fin ? strtotime( trim( $fecha_fin . ' ' . ( $hora_fin ? $hora_fin : '00:00' ) ) ) : false;

        $start_mysql = $start_timestamp ? gmdate( 'Y-m-d H:i:s', $start_timestamp ) : '';
        $end_mysql   = $end_timestamp ? gmdate( 'Y-m-d H:i:s', $end_timestamp ) : '';

        if ( $sala_id ) {
            update_post_meta( $post_id, '_q_concierto_venue', $sala_id );
        }

        update_post_meta( $post_id, '_q_concierto_start', $start_mysql );
        update_post_meta( $post_id, '_q_concierto_end', $end_mysql );
        update_post_meta( $post_id, '_q_concierto_fecha_inicio', $fecha_inicio );
        update_post_meta( $post_id, '_q_concierto_hora_inicio', $hora_inicio );
        update_post_meta( $post_id, '_q_concierto_fecha_fin', $fecha_fin );
        update_post_meta( $post_id, '_q_concierto_hora_fin', $hora_fin );
        update_post_meta( $post_id, '_q_concierto_artists', $artistas );
        update_post_meta( $post_id, '_q_concierto_estado_evento', $estado_evento );
        update_post_meta( $post_id, '_q_concierto_status', $estado_evento );
        update_post_meta( $post_id, '_q_concierto_origin', $origen );
        update_post_meta( $post_id, '_q_concierto_price_min', $precio_min );
        update_post_meta( $post_id, '_q_concierto_price_max', $precio_max );
        update_post_meta( $post_id, '_q_concierto_ticket_url', $ticket_url );
        update_post_meta( $post_id, '_q_concierto_enlace_evento_facebook', $event_fb );
        update_post_meta( $post_id, '_q_concierto_enlace_evento_instagram', $event_ig );
        update_post_meta( $post_id, '_q_concierto_banner_price', $banner_price );
        update_post_meta( $post_id, '_q_concierto_banner_status', $banner_status );
        update_post_meta( $post_id, '_q_concierto_banner_published', $banner_published );
        update_post_meta( $post_id, '_q_concierto_uber_enabled', $uber_enabled );
        update_post_meta( $post_id, '_q_concierto_uber_link', $uber_link );
        update_post_meta( $post_id, '_q_concierto_booking_enabled', $booking_enabled );
        update_post_meta( $post_id, '_q_concierto_booking_link', $booking_link );
        update_post_meta( $post_id, '_q_concierto_descripcion_corta', $descripcion_corta );
        update_post_meta( $post_id, '_q_concierto_descripcion_larga', $descripcion_larga );
        update_post_meta( $post_id, '_q_concierto_delete_after', $delete_after );

        $affiliates = isset( $data['afiliados'] ) ? qconciertos_agenda_parse_affiliates( $data['afiliados'] ) : array();
        update_post_meta( $post_id, '_q_concierto_affiliates', $affiliates );
        $primary_affiliate = '';
        if ( ! empty( $affiliates ) ) {
            $first = reset( $affiliates );
            $primary_affiliate = isset( $first['url'] ) ? esc_url_raw( $first['url'] ) : '';
        }
        update_post_meta( $post_id, '_q_concierto_affiliate', $primary_affiliate );

        $genres = array_filter( array_map( 'trim', explode( ',', $generos_input ) ) );
        if ( $genres ) {
            wp_set_post_terms( $post_id, $genres, 'q_genero_musical', false );
        } else {
            wp_set_post_terms( $post_id, array(), 'q_genero_musical', false );
        }

        if ( $sala_id ) {
            $city_terms = wp_get_post_terms( $sala_id, 'q_ciudad', array( 'fields' => 'ids' ) );
            if ( ! is_wp_error( $city_terms ) && ! empty( $city_terms ) ) {
                wp_set_post_terms( $post_id, $city_terms, 'q_ciudad', false );
            }

            if ( '1' === $uber_enabled && ! $uber_link && $start_mysql ) {
                $generated = qconciertos_agenda_build_uber_link( $sala_id, $start_mysql );
                update_post_meta( $post_id, '_q_concierto_uber_link', $generated );
            }

            if ( '1' === $booking_enabled && ! $booking_link && $fecha_inicio ) {
                $generated = qconciertos_agenda_build_booking_link( $sala_id, $fecha_inicio );
                update_post_meta( $post_id, '_q_concierto_booking_link', $generated );
            }
        }

        if ( $sala_id && $start_mysql ) {
            update_post_meta( $post_id, '_q_concierto_unique', qconciertos_agenda_build_concert_key( $sala_id, $start_mysql ) );
        }

        if ( $start_mysql ) {
            update_post_meta( $post_id, '_q_concierto_ia_last_update', current_time( 'mysql' ) );
        }

        $this->update_rank_math_seo( $post_id );
    }
    /**
     * Update Rank Math SEO metadata when saving concerts.
     */
    protected function update_rank_math_seo( $post_id ) {
        if ( '1' !== qconciertos_agenda_get_option( 'rankmath_enable' ) ) {
            return;
        }

        $title_template = qconciertos_agenda_get_option( 'rankmath_title_template', 'Concierto de {artists} en {venue}, {city} – {date} | QConciertos' );
        $description_template = qconciertos_agenda_get_option( 'rankmath_description_template', 'Descubre horarios, cómo llegar y oportunidades de banner para {title} en {city}. Reserva tu espacio y planifica tu visita con QConciertos.' );

        $venue_id = get_post_meta( $post_id, '_q_concierto_venue', true );
        $artists  = get_post_meta( $post_id, '_q_concierto_artists', true );
        $start    = get_post_meta( $post_id, '_q_concierto_start', true );
        $venue    = $venue_id ? get_the_title( $venue_id ) : '';
        $city     = wp_get_post_terms( $post_id, 'q_ciudad', array( 'fields' => 'names' ) );
        $city     = ! empty( $city ) ? $city[0] : '';
        $title    = get_the_title( $post_id );
        $date     = $start ? date_i18n( get_option( 'date_format' ), strtotime( $start ) ) : '';

        $replacements = array(
            '{title}'   => $title,
            '{artists}' => $artists,
            '{venue}'   => $venue,
            '{city}'    => $city,
            '{date}'    => $date,
        );

        $seo_title       = strtr( $title_template, $replacements );
        $seo_description = strtr( $description_template, $replacements );
        $focus_keyword   = trim( sprintf( __( 'concierto %1$s %2$s', 'qconciertos-agenda' ), $artists ? $artists : $title, $city ) );

        update_post_meta( $post_id, 'rank_math_title', sanitize_text_field( $seo_title ) );
        update_post_meta( $post_id, 'rank_math_description', sanitize_textarea_field( $seo_description ) );
        update_post_meta( $post_id, 'rank_math_focus_keyword', sanitize_text_field( $focus_keyword ) );
    }
    /**
     * Output transient admin notices for plugin pages.
     */
    protected function maybe_render_notice() {
        $notice = get_transient( 'qconciertos_agenda_notice' );
        if ( ! $notice ) {
            return;
        }

        delete_transient( 'qconciertos_agenda_notice' );

        $class = isset( $notice['type'] ) && 'error' === $notice['type'] ? 'notice notice-error' : 'notice notice-success';
        printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $notice['message'] ) );
    }
    /**
     * Count future concerts for a given venue.
     */
    protected function count_future_concerts( $venue_id ) {
        $query = new WP_Query(
            array(
                'post_type'      => 'q_concierto',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'     => '_q_concierto_venue',
                        'value'   => $venue_id,
                    ),
                    array(
                        'key'     => '_q_concierto_start',
                        'value'   => current_time( 'mysql' ),
                        'compare' => '>=',
                        'type'    => 'DATETIME',
                    ),
                ),
            )
        );

        return $query->found_posts;
    }
    /**
     * Custom columns for venues.
     */
    public function add_venue_columns( $columns ) {
        $columns['q_ciudad']      = __( 'Ciudad', 'qconciertos-agenda' );
        $columns['qconciertos_province']  = __( 'Provincia', 'qconciertos-agenda' );
        $columns['qconciertos_future']    = __( 'Próximos conciertos', 'qconciertos-agenda' );
        $columns['qconciertos_last_sync'] = __( 'Última IA', 'qconciertos-agenda' );
        $columns['qconciertos_estado']    = __( 'Estado', 'qconciertos-agenda' );
        return $columns;
    }

    /**
     * Render venue columns.
     */
    public function render_venue_column( $column, $post_id ) {
        switch ( $column ) {
            case 'q_ciudad':
                $terms = wp_get_post_terms( $post_id, 'q_ciudad', array( 'fields' => 'names' ) );
                echo esc_html( implode( ', ', $terms ) );
                break;
            case 'qconciertos_province':
                echo esc_html( get_post_meta( $post_id, '_q_sala_provincia', true ) );
                break;
            case 'qconciertos_future':
                echo esc_html( $this->count_future_concerts( $post_id ) );
                break;
            case 'qconciertos_last_sync':
                $last = get_post_meta( $post_id, '_q_sala_last_sync', true );
                echo $last ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $last ) ) ) : '&#8212;';
                break;
            case 'qconciertos_estado':
                $state = get_post_meta( $post_id, '_q_sala_estado', true );
                echo esc_html( $state ? ucfirst( $state ) : __( 'Activo', 'qconciertos-agenda' ) );
                break;
        }
    }

    /**
     * Add columns for concerts.
     */
    public function add_concert_columns( $columns ) {
        $columns['q_sala']   = __( 'Sala', 'qconciertos-agenda' );
        $columns['q_ciudad']    = __( 'Ciudad', 'qconciertos-agenda' );
        $columns['qconciertos_start']   = __( 'Fecha', 'qconciertos-agenda' );
        $columns['qconciertos_banner']  = __( 'Banner', 'qconciertos-agenda' );
        $columns['qconciertos_status']  = __( 'Estado', 'qconciertos-agenda' );
        $columns['qconciertos_origin']  = __( 'Origen', 'qconciertos-agenda' );
        return $columns;
    }

    /**
     * Render concert columns.
     */
    public function render_concert_column( $column, $post_id ) {
        switch ( $column ) {
            case 'q_sala':
                $venue_id = get_post_meta( $post_id, '_q_concierto_venue', true );
                echo $venue_id ? '<a href="' . esc_url( get_edit_post_link( $venue_id ) ) . '">' . esc_html( get_the_title( $venue_id ) ) . '</a>' : '&#8212;';
                break;
            case 'q_ciudad':
                $terms = wp_get_post_terms( $post_id, 'q_ciudad', array( 'fields' => 'names' ) );
                echo esc_html( implode( ', ', $terms ) );
                break;
            case 'qconciertos_start':
                $start = get_post_meta( $post_id, '_q_concierto_start', true );
                echo $start ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) ) ) : '&#8212;';
                break;
            case 'qconciertos_banner':
                $status = get_post_meta( $post_id, '_q_concierto_banner_status', true );
                echo esc_html( $status ? ucfirst( $status ) : __( 'Disponible', 'qconciertos-agenda' ) );
                break;
            case 'qconciertos_status':
                $state = get_post_meta( $post_id, '_q_concierto_status', true );
                echo esc_html( $state ? ucfirst( $state ) : __( 'Pendiente', 'qconciertos-agenda' ) );
                break;
            case 'qconciertos_origin':
                $origin = get_post_meta( $post_id, '_q_concierto_origin', true );
                echo esc_html( $origin ? strtoupper( $origin ) : __( 'Manual', 'qconciertos-agenda' ) );
                break;
        }
    }

    /**
     * Add quick row actions for venues.
     */
    public function add_venue_row_actions( $actions, $post ) {
        if ( 'q_sala' !== $post->post_type ) {
            return $actions;
        }

        $url = wp_nonce_url( add_query_arg(
            array(
                'action'   => 'qconciertos_manual_sync',
                'target'   => 'venue',
                'venue_id' => $post->ID,
            ),
            admin_url( 'admin-post.php' )
        ), 'qconciertos_manual_sync' );

        $actions['qconciertos_sync'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Sincronizar con IA', 'qconciertos-agenda' ) . '</a>';
        return $actions;
    }
}
