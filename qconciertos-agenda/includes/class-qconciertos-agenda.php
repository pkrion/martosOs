<?php
/**
 * Main plugin bootstrap.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda {

    /**
     * Single instance of the plugin.
     *
     * @var Qconciertos_Agenda
     */
    protected static $instance = null;

    /**
     * Admin manager.
     *
     * @var Qconciertos_Agenda_Admin
     */
    protected $admin;

    /**
     * Frontend manager.
     *
     * @var Qconciertos_Agenda_Frontend
     */
    protected $frontend;

    /**
     * Cron manager.
     *
     * @var Qconciertos_Agenda_Cron
     */
    protected $cron;

    /**
     * Sheets helper.
     *
     * @var Qconciertos_Agenda_Sheets
     */
    protected $sheets;

    /**
     * Gemini client.
     *
     * @var Qconciertos_Agenda_Gemini_Client
     */
    protected $gemini;

    /**
     * REST handler.
     *
     * @var Qconciertos_Agenda_REST
     */
    protected $rest;

    /**
     * WooCommerce integration.
     *
     * @var Qconciertos_Agenda_WooCommerce
     */
    protected $woocommerce;

    /**
     * Logger instance.
     *
     * @var Qconciertos_Agenda_Logger
     */
    protected $logger;

    /**
     * Return the single instance of the class.
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Construct.
     */
    protected function __construct() {
        $this->autoload();
        $this->define_hooks();
    }

    /**
     * Load all required files.
     */
    protected function autoload() {
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/helpers.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-post-types.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-admin.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-frontend.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-gemini-client.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-sheets.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-cron.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-rest.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-woocommerce.php';
        require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda-logger.php';
    }

    /**
     * Define hooks for activation, init, etc.
     */
    protected function define_hooks() {
        register_activation_hook( QCONCIERTOS_AGENDA_PLUGIN_FILE, array( 'Qconciertos_Agenda_Post_Types', 'activate' ) );
        register_deactivation_hook( QCONCIERTOS_AGENDA_PLUGIN_FILE, array( 'Qconciertos_Agenda_Post_Types', 'deactivate' ) );

        add_action( 'init', array( $this, 'load_textdomain' ) );
        add_action( 'init', array( 'Qconciertos_Agenda_Post_Types', 'register' ) );
        add_action( 'plugins_loaded', array( $this, 'init_components' ) );
    }

    /**
     * Load translations.
     */
    public function load_textdomain() {
        load_plugin_textdomain( 'qconciertos-agenda', false, dirname( plugin_basename( QCONCIERTOS_AGENDA_PLUGIN_FILE ) ) . '/languages' );
    }

    /**
     * Initialise plugin components after all plugins loaded.
     */
    public function init_components() {
        $this->gemini      = new Qconciertos_Agenda_Gemini_Client();
        $this->logger      = new Qconciertos_Agenda_Logger();
        $this->sheets      = new Qconciertos_Agenda_Sheets( $this->logger );
        $this->admin       = new Qconciertos_Agenda_Admin( $this->gemini, $this->logger, $this->sheets );
        $this->frontend    = new Qconciertos_Agenda_Frontend();
        $this->cron        = new Qconciertos_Agenda_Cron( $this->gemini, $this->logger, $this->sheets );
        $this->rest        = new Qconciertos_Agenda_REST();
        $this->woocommerce = new Qconciertos_Agenda_WooCommerce();

        $this->admin->init();
        $this->frontend->init();
        $this->cron->init();
        $this->rest->init();
        $this->woocommerce->init();
    }
}
