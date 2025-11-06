<?php
/**
 * Plugin Name: QConciertos Agenda Inteligente
 * Plugin URI: https://qconciertos.example.com
 * Description: Automatiza la gestión de salas, conciertos y contenidos editoriales para QConciertos usando Gemini y ofrece un mapa interactivo en el front-end.
 * Version: 0.1.0
 * Author: Equipo QConciertos
 * Author URI: https://qconciertos.example.com
 * Text Domain: qconciertos-agenda
 * Domain Path: /languages
 */

define( 'QCONCIERTOS_AGENDA_VERSION', '0.1.0' );

define( 'QCONCIERTOS_AGENDA_PLUGIN_FILE', __FILE__ );
define( 'QCONCIERTOS_AGENDA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QCONCIERTOS_AGENDA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once QCONCIERTOS_AGENDA_PLUGIN_DIR . 'includes/class-qconciertos-agenda.php';

function qconciertos_agenda() {
    return Qconciertos_Agenda::instance();
}

qconciertos_agenda();
