<?php
/**
 * Registers post types and taxonomies for the plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Post_Types {

    /**
     * Register post types and taxonomies.
     */
    public static function register() {
        self::register_taxonomies();
        self::register_concert_post_type();
        self::register_venue_post_type();
    }

    /**
     * Activation hook.
     */
    public static function activate() {
        self::register();
        flush_rewrite_rules();
    }

    /**
     * Deactivation hook.
     */
    public static function deactivate() {
        flush_rewrite_rules();
    }

    protected static function register_taxonomies() {
        $labels = array(
            'name'              => __( 'Ciudades', 'qconciertos-agenda' ),
            'singular_name'     => __( 'Ciudad', 'qconciertos-agenda' ),
            'search_items'      => __( 'Buscar ciudades', 'qconciertos-agenda' ),
            'all_items'         => __( 'Todas las ciudades', 'qconciertos-agenda' ),
            'parent_item'       => __( 'Ciudad padre', 'qconciertos-agenda' ),
            'parent_item_colon' => __( 'Ciudad padre:', 'qconciertos-agenda' ),
            'edit_item'         => __( 'Editar ciudad', 'qconciertos-agenda' ),
            'update_item'       => __( 'Actualizar ciudad', 'qconciertos-agenda' ),
            'add_new_item'      => __( 'Añadir nueva ciudad', 'qconciertos-agenda' ),
            'new_item_name'     => __( 'Nombre de la nueva ciudad', 'qconciertos-agenda' ),
            'menu_name'         => __( 'Ciudades', 'qconciertos-agenda' ),
        );

        register_taxonomy(
            'qconciertos_city',
            array( 'qconciertos_concert', 'qconciertos_venue' ),
            array(
                'hierarchical'      => true,
                'labels'            => $labels,
                'show_ui'           => true,
                'show_admin_column' => true,
                'query_var'         => true,
                'rewrite'           => array( 'slug' => 'ciudad' ),
            )
        );
    }

    protected static function register_concert_post_type() {
        $labels = array(
            'name'               => __( 'Conciertos', 'qconciertos-agenda' ),
            'singular_name'      => __( 'Concierto', 'qconciertos-agenda' ),
            'add_new'            => __( 'Añadir concierto', 'qconciertos-agenda' ),
            'add_new_item'       => __( 'Añadir nuevo concierto', 'qconciertos-agenda' ),
            'edit_item'          => __( 'Editar concierto', 'qconciertos-agenda' ),
            'new_item'           => __( 'Nuevo concierto', 'qconciertos-agenda' ),
            'all_items'          => __( 'Todos los conciertos', 'qconciertos-agenda' ),
            'view_item'          => __( 'Ver concierto', 'qconciertos-agenda' ),
            'search_items'       => __( 'Buscar conciertos', 'qconciertos-agenda' ),
            'not_found'          => __( 'No se han encontrado conciertos', 'qconciertos-agenda' ),
            'not_found_in_trash' => __( 'No hay conciertos en la papelera', 'qconciertos-agenda' ),
            'menu_name'          => __( 'Conciertos', 'qconciertos-agenda' ),
        );

        register_post_type(
            'qconciertos_concert',
            array(
                'labels'       => $labels,
                'public'       => true,
                'has_archive'  => true,
                'show_in_rest' => true,
                'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
                'taxonomies'   => array( 'qconciertos_city' ),
                'menu_icon'    => 'dashicons-tickets-alt',
            )
        );
    }

    protected static function register_venue_post_type() {
        $labels = array(
            'name'               => __( 'Salas', 'qconciertos-agenda' ),
            'singular_name'      => __( 'Sala', 'qconciertos-agenda' ),
            'add_new'            => __( 'Añadir sala', 'qconciertos-agenda' ),
            'add_new_item'       => __( 'Añadir nueva sala', 'qconciertos-agenda' ),
            'edit_item'          => __( 'Editar sala', 'qconciertos-agenda' ),
            'new_item'           => __( 'Nueva sala', 'qconciertos-agenda' ),
            'all_items'          => __( 'Todas las salas', 'qconciertos-agenda' ),
            'view_item'          => __( 'Ver sala', 'qconciertos-agenda' ),
            'search_items'       => __( 'Buscar salas', 'qconciertos-agenda' ),
            'not_found'          => __( 'No se han encontrado salas', 'qconciertos-agenda' ),
            'not_found_in_trash' => __( 'No hay salas en la papelera', 'qconciertos-agenda' ),
            'menu_name'          => __( 'Salas', 'qconciertos-agenda' ),
        );

        register_post_type(
            'qconciertos_venue',
            array(
                'labels'       => $labels,
                'public'       => false,
                'show_ui'      => true,
                'show_in_menu' => true,
                'supports'     => array( 'title', 'editor', 'thumbnail' ),
                'taxonomies'   => array( 'qconciertos_city' ),
                'menu_icon'    => 'dashicons-building',
            )
        );
    }
}
